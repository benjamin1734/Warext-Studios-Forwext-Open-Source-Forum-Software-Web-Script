<?php

declare(strict_types=1);

namespace Forwext\App\Web\Account;

use Forwext\App\Web\Auth\AuthenticationRequiredHtml;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\QueryExecutor;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\BasePath;
use RuntimeException;

final readonly class AccountDataExportHandler implements RequestHandlerInterface
{
    private const MAX_ROWS_PER_TABLE = 2000;
    private const MAX_TOTAL_ROWS = 20000;
    public function __construct(
        private ProfileViewerResolver $viewers,
        private QueryExecutor $database,
        private BasePath $basePath,
    ) {
    }

    public function handle(Request $request): Response
    {
        $actor = $this->viewers->resolve($request);
        if ($actor === null) {
            return Response::html(AuthenticationRequiredHtml::page(
                'Verilerimi indir',
                'Hesap verilerini indirmek için önce giriş yapmalısın.',
                $this->basePath,
            ), 401)->withHeader('Cache-Control', 'private, no-store')
                ->withHeader('X-Robots-Tag', 'noindex,nofollow');
        }

        $columnsByTable = [];
        foreach ($this->database->fetchAll(new CompiledQuery(
            'SELECT `TABLE_NAME`,`COLUMN_NAME`,`DATA_TYPE` FROM `information_schema`.`COLUMNS` '
            . 'WHERE `TABLE_SCHEMA`=DATABASE() AND LEFT(`TABLE_NAME`,8)=\'forwext_\' '
            . 'ORDER BY `TABLE_NAME`,`ORDINAL_POSITION`',
        )) as $column) {
            $table = $column['TABLE_NAME'] ?? null;
            $name = $column['COLUMN_NAME'] ?? null;
            $type = strtolower((string) ($column['DATA_TYPE'] ?? ''));
            if (!is_string($table) || !is_string($name)
                || preg_match('/^forwext_[a-z0-9_]+$/D', $table) !== 1
                || preg_match('/^[a-zA-Z0-9_]+$/D', $name) !== 1
                || in_array($type, ['blob','tinyblob','mediumblob','longblob','binary','varbinary'], true)
                || preg_match('/password|secret|token|(?:api|access|private|signing|encryption|recovery|backup|oauth|mfa|totp|webauthn|credential|passkey|session|cookie|hash|nonce|cipher|signature|webhook)(?:_|$)/i', $name) === 1
                || preg_match('/(?:^|_)(?:auth|security|oauth|mfa|webauthn|passkey|credential|session|api_credentials?)(?:_|$)/i', $table) === 1
            ) {
                continue;
            }
            $columnsByTable[$table]['columns'][] = '`' . $name . '`';
            if ($name === 'user_id' || str_ends_with($name, '_user_id')) {
                $columnsByTable[$table]['user_columns'][] = $name;
            }
        }

        $tables = [];
        $rowBudget = self::MAX_TOTAL_ROWS;
        $truncated = false;
        foreach ($columnsByTable as $table => $definition) {
            $identityColumns = array_values(array_unique($definition['user_columns'] ?? []));
            $selectColumns = array_values(array_unique($definition['columns'] ?? []));
            if ($identityColumns === [] || $selectColumns === [] || $rowBudget <= 0) {
                continue;
            }

            $conditions = [];
            $parameters = [];
            foreach ($identityColumns as $index => $column) {
                $parameter = 'actor_id_' . $index;
                $conditions[] = '`' . $column . '`=:' . $parameter;
                $parameters[$parameter] = $actor->value();
            }
            $limit = min(self::MAX_ROWS_PER_TABLE, $rowBudget);
            $rows = $this->database->fetchAll(new CompiledQuery(
                'SELECT ' . implode(',', $selectColumns) . ' FROM `' . $table . '` WHERE '
                . implode(' OR ', $conditions) . ' LIMIT ' . ($limit + 1),
                $parameters,
            ));
            if (count($rows) > $limit) {
                $rows = array_slice($rows, 0, $limit);
                $truncated = true;
            }
            $rowBudget -= count($rows);
            if ($rows !== []) {
                $tables[$table] = $rows;
            }
        }
        if ($rowBudget <= 0) {
            $truncated = true;
        }

        try {
            $json = json_encode([
                'format' => 'Forwext account data export v1',
                'created_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
                'user_id' => $actor->value(),
                'tables' => $tables,
                'truncated' => $truncated,
                'limits' => [
                    'per_table_rows' => self::MAX_ROWS_PER_TABLE,
                    'total_rows' => self::MAX_TOTAL_ROWS,
                ],
                'excluded_fields' => 'Authentication secrets, credentials, session tokens and binary data are excluded.',
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (\JsonException $exception) {
            throw new RuntimeException('Account data export could not be encoded.', previous: $exception);
        }

        return Response::text($json)
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="forwext-account-data-' . gmdate('Ymd') . '.json"')
            ->withHeader('Cache-Control', 'private, no-store, max-age=0')
            ->withHeader('Pragma', 'no-cache')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Robots-Tag', 'noindex,nofollow');
    }
}
