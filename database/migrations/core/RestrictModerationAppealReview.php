<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

/** Limits moderation appeal decisions to the Community Manager and team chiefs. */
final readonly class RestrictModerationAppealReview implements Migration
{
    private const REVIEWER_ROLES = ['community_manager','moderator_chief','support_chief','writer_chief'];

    public function id(): MigrationId
    {
        return MigrationId::fromString('20261204120000_restrict_moderation_appeal_review');
    }

    public function owner(): MigrationOwner
    {
        return MigrationOwner::core();
    }

    public function isIdempotent(): bool
    {
        return true;
    }

    public function isTransactional(): bool
    {
        return true;
    }

    public function up(MigrationContext $context): void
    {
        $context->execute(new CompiledQuery(
            'DELETE p FROM forwext_permission_global_rules p '
            . 'INNER JOIN forwext_roles r ON r.role_id=p.subject_id '
            . "WHERE p.subject_type='role' AND r.role_key IN ('team_manager','site_manager') "
            . "AND p.permission_key='moderation.appeal.review'",
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $outsideGrants = (int)$context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_permission_global_rules p '
            . 'INNER JOIN forwext_roles r ON r.role_id=p.subject_id '
            . "WHERE p.subject_type='role' AND r.role_key IN ('team_manager','site_manager') "
            . "AND p.permission_key='moderation.appeal.review'",
        ));

        $reviewerGrants = (int)$context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_permission_global_rules p '
            . 'INNER JOIN forwext_roles r ON r.role_id=p.subject_id '
            . "WHERE p.subject_type='role' AND r.role_key IN ('community_manager','moderator_chief','support_chief','writer_chief') "
            . "AND p.permission_key='moderation.appeal.review' AND p.effect='allow'",
        ));

        return $outsideGrants===0 && $reviewerGrants===count(self::REVIEWER_ROLES)
            ? MigrationVerification::passed()
            : MigrationVerification::failed(sprintf(
                'Moderation appeal reviewer scope failed (out-of-scope grants %d/0, approved grants %d/%d).',
                $outsideGrants,$reviewerGrants,count(self::REVIEWER_ROLES),
            ));
    }
}
