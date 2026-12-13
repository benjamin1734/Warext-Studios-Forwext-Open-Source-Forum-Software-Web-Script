<?php

declare(strict_types=1);

namespace Forwext\Tests\Unit\Core\Database;

use Forwext\Core\Database\MySqlUpsertAliasRewriter;
use PHPUnit\Framework\TestCase;

final class MySqlUpsertAliasRewriterTest extends TestCase
{
    public function testRewritesSingleRowUpsertAndPreservesOtherValuesCalls(): void
    {
        $sql = "INSERT INTO settings (`key`, `value`) VALUES (:key, :value) "
            . "ON DUPLICATE KEY UPDATE `value`=VALUES(`value`), updated_at=NOW()";

        self::assertSame(
            "INSERT INTO settings (`key`, `value`) VALUES (:key, :value) AS __forwext_inserted_row "
                . "ON DUPLICATE KEY UPDATE `value`=__forwext_inserted_row.`value`, updated_at=NOW()",
            MySqlUpsertAliasRewriter::rewrite($sql),
        );
    }

    public function testRewritesMultipleRowsAndIgnoresQuotedAndCommentedText(): void
    {
        $sql = "INSERT INTO items (name, payload) VALUES ('VALUES(fake)', "
            . "CONCAT('(', :a, '-- ) VALUES(fake) #')), ('two', :b) "
            . "/* VALUES(comment) */ ON DUPLICATE KEY UPDATE payload=VALUES(payload), "
            . "name='VALUES(kept)', note=\"VALUES(also_kept)\" -- VALUES(line)\n";

        $actual = MySqlUpsertAliasRewriter::rewrite($sql);
        self::assertStringContainsString(
            ") AS __forwext_inserted_row /* VALUES(comment) */ ON DUPLICATE KEY UPDATE",
            $actual,
        );
        self::assertStringContainsString("payload=__forwext_inserted_row.payload", $actual);
        self::assertStringContainsString("name='VALUES(kept)'", $actual);
        self::assertStringContainsString('note="VALUES(also_kept)"', $actual);
        self::assertStringContainsString('-- VALUES(line)', $actual);
    }

    public function testLeavesQueriesWithoutValuesUpsertUnchanged(): void
    {
        foreach (
            [
            'SELECT VALUES(value) FROM settings',
            'INSERT INTO settings (key) VALUES (:key)',
            'INSERT INTO settings (key) SELECT key FROM old_settings ON DUPLICATE KEY UPDATE key=VALUES(key)',
            ] as $sql
        ) {
            self::assertSame($sql, MySqlUpsertAliasRewriter::rewrite($sql));
        }
    }

    public function testDoesNotDuplicateAnExistingRowAlias(): void
    {
        $sql = 'INSERT INTO items (value) VALUES (:value) AS __forwext_inserted_row '
            . 'ON DUPLICATE KEY UPDATE value=VALUES(value)';

        self::assertSame(
            'INSERT INTO items (value) VALUES (:value) AS __forwext_inserted_row '
                . 'ON DUPLICATE KEY UPDATE value=__forwext_inserted_row.value',
            MySqlUpsertAliasRewriter::rewrite($sql),
        );
    }
}
