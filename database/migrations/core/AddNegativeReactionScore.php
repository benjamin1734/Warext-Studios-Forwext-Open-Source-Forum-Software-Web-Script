<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class AddNegativeReactionScore implements Migration
{
    public function id(): MigrationId { return MigrationId::fromString('20261202090000_negative_reaction_score'); }
    public function owner(): MigrationOwner { return MigrationOwner::core(); }
    public function isIdempotent(): bool { return true; }
    public function isTransactional(): bool { return true; }

    public function up(MigrationContext $context): void
    {
        $context->execute(new CompiledQuery(
            'UPDATE `forwext_reaction_types` SET `score`=-1 WHERE `reaction_key`=\'angry\' ',
        ));
        $context->execute(new CompiledQuery(
            'INSERT INTO `forwext_reaction_types` (`reaction_key`,`label`,`score`,`enabled`,`display_order`) '
            . 'VALUES (\'dislike\',\'Dislike\',-1,1,70) ON DUPLICATE KEY UPDATE `label`=VALUES(`label`),`score`=-1,`enabled`=1,`display_order`=70',
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $rows = $context->fetchAll(new CompiledQuery(
            'SELECT `reaction_key`,`score` FROM `forwext_reaction_types` WHERE `reaction_key` IN (\'angry\',\'dislike\')',
        ));
        $scores = [];
        foreach ($rows as $row) $scores[(string) $row['reaction_key']] = (int) $row['score'];
        return ($scores['angry'] ?? null) === -1 && ($scores['dislike'] ?? null) === -1
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Negative reaction scores are not installed.');
    }
}
