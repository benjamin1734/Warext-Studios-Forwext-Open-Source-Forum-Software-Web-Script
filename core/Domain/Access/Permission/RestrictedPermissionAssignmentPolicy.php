<?php

declare(strict_types=1);

namespace Forwext\Core\Domain\Access\Permission;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\QueryExecutor;
use Forwext\Core\Domain\Entity\EntityId;
use InvalidArgumentException;

/** Keeps delegated grants from becoming a path to protected staff permissions. */
final class RestrictedPermissionAssignmentPolicy
{
    /** @var list<string> */
    private const RESERVED_PREFIXES = [
        'acp.%',
        'appearance.%',
        'audit.%',
        'content_manager.%',
        'moderation.%',
        'payment.%',
        'system.%',
    ];

    /** @var list<string> */
    private const RESERVED_PERMISSIONS = [
        'analytics.export',
        'analytics.view_site',
        'bug.audit.view',
        'bug.report.assign',
        'bug.report.export',
        'bug.report.manage',
        'bug.report.reply_all',
        'bug.report.view_all',
        'forum.moderation.bulk',
        'forum.post.delete_any',
        'forum.post.edit_any',
        'forum.post.moderate',
        'forum.post.restore',
        'forum.thread.copy',
        'forum.thread.delete',
        'forum.thread.feature',
        'forum.thread.freshness.manage_policy',
        'forum.thread.freshness.renew_any',
        'forum.thread.freshness.review',
        'forum.thread.lock',
        'forum.thread.merge',
        'forum.thread.moderate',
        'forum.thread.move',
        'forum.thread.restore',
        'forum.thread.split',
        'forum.thread.sticky',
        'reward.manage',
        'support.audit.view',
        'support.canned_response.manage',
        'support.report.view',
        'support.ticket.assign',
        'support.ticket.escalate',
        'support.ticket.internal_note',
        'support.ticket.manage',
        'support.ticket.management_team',
        'support.ticket.merge',
        'support.ticket.reply_all',
        'support.ticket.split',
        'support.ticket.view_all',
        'trophy.award',
    ];

    /** @var list<string> */
    private const RESERVED_SUFFIX_PATTERNS = [
        '%.assign',
        '%.delete_any',
        '%.edit_any',
        '%.export',
        '%.feature',
        '%.lock',
        '%.manage',
        '%.manage_%',
        '%.merge',
        '%.moderate',
        '%.moderate_%',
        '%.move',
        '%.override',
        '%.refund',
        '%.reply_all',
        '%.restore',
        '%.split',
        '%.sticky',
        '%.view_all',
    ];

    public static function isRestrictedPermission(string $permission): bool
    {
        foreach (self::RESERVED_PREFIXES as $prefix) {
            if (str_starts_with($permission, substr($prefix, 0, -1))) {
                return true;
            }
        }
        if (in_array($permission, self::RESERVED_PERMISSIONS, true)) {
            return true;
        }

        return preg_match(
            '/(?:^|\\.)(?:manage(?:_[a-z0-9]+)*|moderate(?:_[a-z0-9]+)*|override|refund|export|view_all|reply_all|assign|delete_any|edit_any|restore|lock|merge|split|move|sticky|feature)$/D',
            $permission,
        ) === 1;
    }

    /** @return array<string,true> */
    public static function restrictedSubjectIds(QueryExecutor $database, string $subjectType): array
    {
        if (!in_array($subjectType, ['group', 'role'], true)) {
            throw new InvalidArgumentException('Reward access subject type is invalid.');
        }

        $reserved = [];
        foreach (self::RESERVED_PREFIXES as $prefix) {
            $reserved[] = 'permission_key LIKE ' . "'" . $prefix . "'";
        }
        foreach (self::RESERVED_SUFFIX_PATTERNS as $pattern) {
            $reserved[] = 'permission_key LIKE ' . "'" . $pattern . "'";
        }
        foreach (self::RESERVED_PERMISSIONS as $permission) {
            $reserved[] = 'permission_key=' . "'" . $permission . "'";
        }
        $predicate = '(' . implode(' OR ', $reserved) . ')';
        $rows = $database->fetchAll(new CompiledQuery(
            'SELECT subject_id,permission_key FROM forwext_permission_global_rules '
            . 'WHERE subject_type=:global_subject_type AND effect=\'allow\' AND ' . $predicate . ' '
            . 'UNION SELECT subject_id,permission_key FROM forwext_permission_node_rules '
            . 'WHERE subject_type=:node_subject_type AND effect=\'allow\' AND ' . $predicate,
            ['global_subject_type'=>$subjectType,'node_subject_type'=>$subjectType],
        ));

        $restricted = [];
        foreach ($rows as $row) {
            $id = $row['subject_id'] ?? null;
            $permission = $row['permission_key'] ?? null;
            if ((is_string($id) || is_int($id)) && is_string($permission)
                && self::isRestrictedPermission($permission)
            ) {
                $restricted[(string) $id] = true;
            }
        }

        return $restricted;
    }

    public static function isRewardable(
        QueryExecutor $database,
        string $subjectType,
        EntityId $subjectId,
    ): bool {
        return !isset(self::restrictedSubjectIds($database, $subjectType)[$subjectId->value()]);
    }
}
