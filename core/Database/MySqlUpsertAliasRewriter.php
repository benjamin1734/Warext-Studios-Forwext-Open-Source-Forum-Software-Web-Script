<?php

declare(strict_types=1);

namespace Forwext\Core\Database;

/** Rewrites deprecated VALUES(column) references without editing fingerprinted migrations. */
final class MySqlUpsertAliasRewriter
{
    private const ROW_ALIAS = '__forwext_inserted_row';

    public static function rewrite(string $sql): string
    {
        $duplicateAt = self::findKeyword($sql, 'ON DUPLICATE KEY UPDATE');
        if ($duplicateAt === null) {
            return $sql;
        }

        $insertAt = self::findKeyword($sql, 'INSERT');
        if ($insertAt !== 0) {
            return $sql;
        }

        $valuesAt = self::findKeyword($sql, 'VALUES', 6);
        if ($valuesAt === null || $valuesAt >= $duplicateAt) {
            return $sql;
        }

        $cursor = $valuesAt + 6;
        self::skipWhitespace($sql, $cursor, $duplicateAt);
        if (($sql[$cursor] ?? null) !== '(') {
            return $sql;
        }

        $rowsEnd = self::rowListEnd($sql, $cursor, $duplicateAt);
        if ($rowsEnd === null) {
            return $sql;
        }

        $between = substr($sql, $rowsEnd, $duplicateAt - $rowsEnd);
        if (preg_match('/\bAS\s+' . preg_quote(self::ROW_ALIAS, '/') . '\b/i', $between) !== 1) {
            $aliasClause = ' AS ' . self::ROW_ALIAS;
            $sql = substr($sql, 0, $rowsEnd) . $aliasClause . substr($sql, $rowsEnd);
            $duplicateAt += strlen($aliasClause);
        }

        $prefix = substr($sql, 0, $duplicateAt);
        $upsert = substr($sql, $duplicateAt);
        return $prefix . self::rewriteValueReferences($upsert);
    }

    private static function findKeyword(string $sql, string $keyword, int $offset = 0): ?int
    {
        $length = strlen($sql);
        $keywordLength = strlen($keyword);
        $quote = null;
        $lineComment = false;
        $blockComment = false;

        for ($i = $offset; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $sql[$i + 1] ?? '';
            if ($lineComment) {
                if ($char === "\n") {
                    $lineComment = false;
                }
                continue;
            }
            if ($blockComment) {
                if ($char === '*' && $next === '/') {
                    $blockComment = false;
                    $i++;
                }
                continue;
            }
            if ($quote !== null) {
                if ($char === $quote) {
                    if ($next === $quote) {
                        $i++;
                    } else {
                        $quote = null;
                    }
                } elseif ($char === '\\' && $quote !== '`' && $next !== '') {
                    $i++;
                }
                continue;
            }
            if (
                ($char === '-' && $next === '-' && ($sql[$i + 2] ?? ' ') <= ' ')
                || $char === '#'
            ) {
                $lineComment = true;
                if ($char === '-') {
                    $i++;
                }
                continue;
            }
            if ($char === '/' && $next === '*') {
                $blockComment = true;
                $i++;
                continue;
            }
            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                continue;
            }
            if (strncasecmp(substr($sql, $i, $keywordLength), $keyword, $keywordLength) !== 0) {
                continue;
            }
            $before = $i === 0 ? '' : $sql[$i - 1];
            $after = $sql[$i + $keywordLength] ?? '';
            if (
                ($before === '' || preg_match('/[A-Za-z0-9_$]/', $before) !== 1)
                && ($after === '' || preg_match('/[A-Za-z0-9_$]/', $after) !== 1)
            ) {
                return $i;
            }
        }

        return null;
    }

    private static function rowListEnd(string $sql, int $cursor, int $limit): ?int
    {
        while ($cursor < $limit) {
            self::skipWhitespace($sql, $cursor, $limit);
            if (($sql[$cursor] ?? null) !== '(') {
                return null;
            }
            $cursor = self::matchingParenthesisEnd($sql, $cursor, $limit);
            if ($cursor === null) {
                return null;
            }
            $tupleEnd = $cursor;
            self::skipWhitespace($sql, $cursor, $limit);
            if (($sql[$cursor] ?? null) !== ',') {
                return $tupleEnd;
            }
            $cursor++;
        }

        return null;
    }

    private static function matchingParenthesisEnd(string $sql, int $openAt, int $limit): ?int
    {
        $depth = 0;
        $quote = null;
        $lineComment = false;
        $blockComment = false;

        for ($i = $openAt; $i < $limit; $i++) {
            $char = $sql[$i];
            $next = $sql[$i + 1] ?? '';
            if ($lineComment) {
                if ($char === "\n") {
                    $lineComment = false;
                }
                continue;
            }
            if ($blockComment) {
                if ($char === '*' && $next === '/') {
                    $blockComment = false;
                    $i++;
                }
                continue;
            }
            if ($quote !== null) {
                if ($char === $quote) {
                    if ($next === $quote) {
                        $i++;
                    } else {
                        $quote = null;
                    }
                } elseif ($char === '\\' && $quote !== '`' && $next !== '') {
                    $i++;
                }
                continue;
            }
            if (($char === '-' && $next === '-' && ($sql[$i + 2] ?? ' ') <= ' ') || $char === '#') {
                $lineComment = true;
                if ($char === '-') {
                    $i++;
                }
                continue;
            }
            if ($char === '/' && $next === '*') {
                $blockComment = true;
                $i++;
                continue;
            }
            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                continue;
            }
            if ($char === '/' && $next === '*') {
                $blockComment = true;
                $i++;
                continue;
            }
            if ($char === '(') {
                $depth++;
            } elseif ($char === ')' && --$depth === 0) {
                return $i + 1;
            }
        }

        return null;
    }

    private static function rewriteValueReferences(string $sql): string
    {
        $length = strlen($sql);
        $result = '';
        $quote = null;
        $lineComment = false;
        $blockComment = false;

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $sql[$i + 1] ?? '';
            if ($lineComment) {
                $result .= $char;
                if ($char === "\n") {
                    $lineComment = false;
                }
                continue;
            }
            if ($blockComment) {
                $result .= $char;
                if ($char === '*' && $next === '/') {
                    $result .= $next;
                    $i++;
                    $blockComment = false;
                }
                continue;
            }
            if ($quote !== null) {
                $result .= $char;
                if ($char === $quote) {
                    if ($next === $quote) {
                        $result .= $next;
                        $i++;
                    } else {
                        $quote = null;
                    }
                } elseif ($char === '\\' && $quote !== '`' && $next !== '') {
                    $result .= $next;
                    $i++;
                }
                continue;
            }
            if (($char === '-' && $next === '-' && ($sql[$i + 2] ?? ' ') <= ' ') || $char === '#') {
                $result .= $char;
                if ($char === '-') {
                    $result .= $next;
                    $i++;
                }
                $lineComment = true;
                continue;
            }
            if ($char === '/' && $next === '*') {
                $result .= '/*';
                $i++;
                $blockComment = true;
                continue;
            }
            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                $result .= $char;
                continue;
            }
            if (
                strncasecmp(substr($sql, $i, 6), 'VALUES', 6) !== 0
                || ($i > 0 && preg_match('/[A-Za-z0-9_$]/', $sql[$i - 1]) === 1)
            ) {
                $result .= $char;
                continue;
            }

            $afterWord = $i + 6;
            if (($sql[$afterWord] ?? '') !== '' && preg_match('/[A-Za-z0-9_$]/', $sql[$afterWord]) === 1) {
                $result .= $char;
                continue;
            }
            $open = $afterWord;
            while ($open < $length && preg_match('/\s/', $sql[$open]) === 1) {
                $open++;
            }
            if (($sql[$open] ?? null) !== '(') {
                $result .= $char;
                continue;
            }
            $columnStart = $open + 1;
            while ($columnStart < $length && preg_match('/\s/', $sql[$columnStart]) === 1) {
                $columnStart++;
            }
            $columnEnd = $columnStart;
            if (($sql[$columnStart] ?? null) === '`') {
                $columnEnd++;
                while ($columnEnd < $length) {
                    if ($sql[$columnEnd] === '`') {
                        if (($sql[$columnEnd + 1] ?? '') === '`') {
                            $columnEnd += 2;
                            continue;
                        }
                        $columnEnd++;
                        break;
                    }
                    $columnEnd++;
                }
            } else {
                while ($columnEnd < $length && preg_match('/[A-Za-z0-9_$]/', $sql[$columnEnd]) === 1) {
                    $columnEnd++;
                }
            }
            $column = substr($sql, $columnStart, $columnEnd - $columnStart);
            while ($columnEnd < $length && preg_match('/\s/', $sql[$columnEnd]) === 1) {
                $columnEnd++;
            }
            if ($column === '' || ($sql[$columnEnd] ?? null) !== ')') {
                $result .= $char;
                continue;
            }
            $result .= self::ROW_ALIAS . '.' . $column;
            $i = $columnEnd;
        }

        return $result;
    }

    private static function skipWhitespace(string $sql, int &$cursor, int $limit): void
    {
        while ($cursor < $limit && preg_match('/\s/', $sql[$cursor]) === 1) {
            $cursor++;
        }
    }
}
