<?php

declare(strict_types=1);

namespace Forwext\Core\Database;

use Closure;
use PDO;
use PDOException;
use PDOStatement;
use Throwable;

final class DatabaseConnection implements TransactionalQueryExecutor
{
    private int $transactionDepth = 0;
    private ?bool $supportsInsertRowAlias = null;

    public function __construct(private readonly PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }

    public function execute(CompiledQuery $query): int
    {
        return $this->statement($query)->rowCount();
    }

    public function fetchOne(CompiledQuery $query): ?array
    {
        $row = $this->statement($query)->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        if (!is_array($row)) {
            throw new DatabaseException('Database returned an invalid row shape.');
        }

        /** @var array<string, mixed> $row */
        return $row;
    }

    public function fetchAll(CompiledQuery $query): array
    {
        $rows = $this->statement($query)->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows)) {
            throw new DatabaseException('Database returned an invalid result set.');
        }

        /** @var list<array<string, mixed>> $rows */
        return $rows;
    }

    public function fetchValue(CompiledQuery $query): mixed
    {
        return $this->statement($query)->fetchColumn();
    }

    public function inTransaction(): bool
    {
        return $this->transactionDepth > 0;
    }

    public function transaction(Closure $callback): mixed
    {
        $level = $this->transactionDepth;
        $savepoint = 'forwext_sp_' . $level;

        try {
            if ($level === 0) {
                if (!$this->pdo->beginTransaction()) {
                    throw new DatabaseException('Unable to begin database transaction.');
                }
            } elseif ($this->pdo->exec('SAVEPOINT ' . $savepoint) === false) {
                throw new DatabaseException('Unable to create database savepoint.');
            }

            ++$this->transactionDepth;
            $result = $callback($this);
            --$this->transactionDepth;

            if ($level === 0) {
                if (!$this->pdo->commit()) {
                    throw new DatabaseException('Unable to commit database transaction.');
                }
            } elseif ($this->pdo->exec('RELEASE SAVEPOINT ' . $savepoint) === false) {
                throw new DatabaseException('Unable to release database savepoint.');
            }

            return $result;
        } catch (Throwable $throwable) {
            if ($this->transactionDepth > $level) {
                --$this->transactionDepth;
            }

            $this->rollbackLevel($level, $savepoint);

            if ($throwable instanceof DatabaseException) {
                throw $throwable;
            }

            if ($throwable instanceof PDOException) {
                throw new DatabaseException('Database transaction failed.', previous: $throwable);
            }

            throw $throwable;
        }
    }

    private function statement(CompiledQuery $query): PDOStatement
    {
        if ($query->requiresTransaction && !$this->inTransaction()) {
            throw new DatabaseException('This query requires an active transaction.');
        }

        try {
            [$sql, $parameters] = $this->expandRepeatedParameters($query->sql, $query->parameters);
            if ($this->supportsInsertRowAlias()) {
                $sql = MySqlUpsertAliasRewriter::rewrite($sql);
            }
            $statement = $this->pdo->prepare($sql);
            if (!$statement instanceof PDOStatement) {
                throw new DatabaseException('Unable to prepare database statement.');
            }

            foreach ($parameters as $name => $value) {
                $parameter = ':' . $name;
                if ($value === null) {
                    $statement->bindValue($parameter, null, PDO::PARAM_NULL);
                } elseif (is_bool($value)) {
                    $statement->bindValue($parameter, $value, PDO::PARAM_BOOL);
                } elseif (is_int($value)) {
                    $statement->bindValue($parameter, $value, PDO::PARAM_INT);
                } else {
                    $statement->bindValue($parameter, (string) $value, PDO::PARAM_STR);
                }
            }

            $statement->execute();
            return $statement;
        } catch (PDOException $exception) {
            throw new DatabaseException('Database query execution failed.', previous: $exception);
        }
    }

    private function supportsInsertRowAlias(): bool
    {
        if ($this->supportsInsertRowAlias !== null) {
            return $this->supportsInsertRowAlias;
        }

        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            return $this->supportsInsertRowAlias = false;
        }

        $serverVersion = $this->pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
        if (!is_string($serverVersion)) {
            return $this->supportsInsertRowAlias = false;
        }
        if (
            stripos($serverVersion, 'mariadb') !== false
            || preg_match('/^(\d+)\.(\d+)\.(\d+)/', $serverVersion, $matches) !== 1
        ) {
            return $this->supportsInsertRowAlias = false;
        }

        $version = ((int) $matches[1] * 1_000_000) + ((int) $matches[2] * 1_000) + (int) $matches[3];
        return $this->supportsInsertRowAlias = $version >= 8_000_019;
    }

    /**
     * MySQL PDO native prepares do not permit the same named placeholder to
     * appear more than once. Expand repeated names into unique placeholders
     * while preserving the original query semantics.
     *
     * @param array<string, string|int|float|bool|null> $parameters
     * @return array{0:string,1:array<string, string|int|float|bool|null>}
     */
    private function expandRepeatedParameters(string $sql, array $parameters): array
    {
        $counts = [];
        $expanded = [];
        $length = strlen($sql);
        $out = '';
        $quote = null;

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            if ($quote !== null) {
                $out .= $char;
                if ($char === $quote) {
                    if ($i + 1 < $length && $sql[$i + 1] === $quote) {
                        $out .= $sql[++$i];
                    } else {
                        $quote = null;
                    }
                } elseif ($char === '\\' && $quote !== '`' && $i + 1 < $length) {
                    $out .= $sql[++$i];
                }
                continue;
            }
            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                $out .= $char;
                continue;
            }
            if (
                $char !== ':' || ($i > 0 && $sql[$i - 1] === ':')
                || $i + 1 >= $length || preg_match('/[A-Za-z_]/', $sql[$i + 1]) !== 1
            ) {
                $out .= $char;
                continue;
            }

            $start = $i + 1;
            $end = $start;
            while ($end < $length && preg_match('/[A-Za-z0-9_]/', $sql[$end]) === 1) {
                $end++;
            }
            $name = substr($sql, $start, $end - $start);
            if (!array_key_exists($name, $parameters)) {
                $out .= substr($sql, $i, $end - $i);
                $i = $end - 1;
                continue;
            }

            $count = ($counts[$name] ?? 0) + 1;
            $counts[$name] = $count;
            $expandedName = $count === 1 ? $name : $name . '__dup' . $count;
            while (array_key_exists($expandedName, $expanded)) {
                $expandedName .= '_';
            }
            $expanded[$expandedName] = $parameters[$name];
            $out .= ':' . $expandedName;
            $i = $end - 1;
        }

        return [$out, $expanded];
    }

    private function rollbackLevel(int $level, string $savepoint): void
    {
        try {
            if ($level === 0) {
                if ($this->pdo->inTransaction() && !$this->pdo->rollBack()) {
                    throw new DatabaseException('Unable to roll back database transaction.');
                }
                return;
            }

            if ($this->pdo->inTransaction()) {
                if ($this->pdo->exec('ROLLBACK TO SAVEPOINT ' . $savepoint) === false) {
                    throw new DatabaseException('Unable to roll back database savepoint.');
                }
                if ($this->pdo->exec('RELEASE SAVEPOINT ' . $savepoint) === false) {
                    throw new DatabaseException('Unable to release rolled-back database savepoint.');
                }
            }
        } catch (PDOException $rollbackException) {
            throw new DatabaseException('Database rollback failed.', previous: $rollbackException);
        }
    }
}
