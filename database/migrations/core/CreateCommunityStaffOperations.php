<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

/** Stores staff service history, moderation appeals and periodic oversight summaries. */
final readonly class CreateCommunityStaffOperations implements Migration
{
    public function id(): MigrationId { return MigrationId::fromString('20261202113000_community_staff_operations'); }
    public function owner(): MigrationOwner { return MigrationOwner::core(); }
    public function isIdempotent(): bool { return true; }
    // MySQL implicitly commits CREATE TABLE statements, so do not wrap this migration in a transaction.
    public function isTransactional(): bool { return false; }

    public function up(MigrationContext $context): void
    {
        $context->execute(new CompiledQuery(
            "CREATE TABLE IF NOT EXISTS forwext_staff_role_history ("
            . "history_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,"
            . "user_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,team_key VARCHAR(32) NOT NULL,"
            . "role_key VARCHAR(64) NOT NULL,started_at_utc DATETIME(6) NOT NULL,ended_at_utc DATETIME(6) NULL,"
            . "assigned_by_user_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,created_at_utc DATETIME(6) NOT NULL,"
            . "KEY idx_forwext_staff_history_user (user_id,started_at_utc),"
            . "KEY idx_forwext_staff_history_team (team_key,role_key,started_at_utc),"
            . "CONSTRAINT fk_forwext_staff_history_user FOREIGN KEY(user_id) REFERENCES forwext_users(user_id) ON DELETE CASCADE,"
            . "CONSTRAINT fk_forwext_staff_history_actor FOREIGN KEY(assigned_by_user_id) REFERENCES forwext_users(user_id) ON DELETE SET NULL"
            . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ));
        $context->execute(new CompiledQuery(
            "CREATE TABLE IF NOT EXISTS forwext_discipline_appeals ("
            . "appeal_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,"
            . "action_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,"
            . "user_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,"
            . "message TEXT NOT NULL,status VARCHAR(16) NOT NULL DEFAULT 'pending',"
            . "reviewer_user_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,"
            . "decision_key VARCHAR(16) NULL,decision_note TEXT NULL,submitted_at_utc DATETIME(6) NOT NULL,decided_at_utc DATETIME(6) NULL,"
            . "UNIQUE KEY uq_forwext_discipline_appeal_action(action_id),KEY idx_forwext_discipline_appeal_queue(status,submitted_at_utc),"
            . "KEY idx_forwext_discipline_appeal_user(user_id,submitted_at_utc),"
            . "CONSTRAINT fk_forwext_discipline_appeal_action FOREIGN KEY(action_id) REFERENCES forwext_discipline_actions(action_id) ON DELETE CASCADE,"
            . "CONSTRAINT fk_forwext_discipline_appeal_user FOREIGN KEY(user_id) REFERENCES forwext_users(user_id) ON DELETE CASCADE,"
            . "CONSTRAINT fk_forwext_discipline_appeal_reviewer FOREIGN KEY(reviewer_user_id) REFERENCES forwext_users(user_id) ON DELETE SET NULL"
            . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ));
        $context->execute(new CompiledQuery(
            "CREATE TABLE IF NOT EXISTS forwext_staff_audit_reports ("
            . "report_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,"
            . "period_key VARCHAR(8) NOT NULL,period_start_utc DATE NOT NULL,"
            . "period_end_utc DATE NOT NULL,payload_json JSON NOT NULL,created_at_utc DATETIME(6) NOT NULL,"
            . "UNIQUE KEY uq_forwext_staff_audit_period(period_key,period_start_utc)"
            . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ));

        $context->execute(new CompiledQuery(
            "INSERT INTO forwext_permission_global_rules(subject_type,subject_id,permission_key,effect,numeric_limit,updated_at_utc) "
            . "SELECT 'role',role_id,'moderation.discipline.revoke','allow',NULL,UTC_TIMESTAMP(6) FROM forwext_roles "
            . "WHERE role_key IN ('moderator_chief','support_chief','writer_chief','community_manager','team_manager') "
            . "ON DUPLICATE KEY UPDATE effect='allow',numeric_limit=NULL,updated_at_utc=UTC_TIMESTAMP(6)",
        ));

        foreach ([
            ['f5000000000000000000000000000002','premium_member','Premium Üyelik',210],
            ['f5000000000000000000000000000003','forwext_member','Forwext Üyelik',220],
            ['f5000000000000000000000000000004','pass_member','Pass Üyelik',230],
        ] as [$id,$key,$name,$priority]) {
            $existing = $context->fetchOne(new CompiledQuery(
                'SELECT role_id FROM forwext_roles WHERE role_key=:key LIMIT 1', ['key'=>$key],
            ));
            if ($existing !== null) {
                $context->execute(new CompiledQuery(
                    'UPDATE forwext_roles SET name=:name,kind=\'custom\',is_protected=0,priority=:priority,updated_at_utc=UTC_TIMESTAMP(6) WHERE role_key=:key',
                    ['key'=>$key,'name'=>$name,'priority'=>$priority],
                ));
                continue;
            }
            $roleId = '';
            for ($attempt=0; $attempt<16; $attempt++) {
                $candidateId = $attempt === 0
                    ? $id
                    : substr(hash('sha256', 'community-membership-role:' . $key . ':' . $attempt), 0, 32);
                $occupied = $context->fetchOne(new CompiledQuery(
                    'SELECT role_id FROM forwext_roles WHERE role_id=:id LIMIT 1', ['id'=>$candidateId],
                ));
                if ($occupied === null) {
                    $roleId = $candidateId;
                    break;
                }
            }
            if ($roleId === '') {
                throw new \RuntimeException('Could not allocate a collision-free membership role identifier.');
            }
            $context->execute(new CompiledQuery(
                'INSERT INTO forwext_roles(role_id,role_key,name,kind,is_protected,priority,created_at_utc,updated_at_utc) '
                . 'VALUES(:id,:key,:name,\'custom\',0,:priority,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))',
                ['id'=>$roleId,'key'=>$key,'name'=>$name,'priority'=>$priority],
            ));
        }

        $context->execute(new CompiledQuery(
            "INSERT IGNORE INTO forwext_staff_role_history "
            . "(history_id,user_id,team_key,role_key,started_at_utc,ended_at_utc,assigned_by_user_id,created_at_utc) "
            . "SELECT LEFT(SHA2(CONCAT(a.user_id,'|',r.role_key,'|',a.assigned_at_utc),256),32),a.user_id,CASE "
            . "WHEN r.role_key LIKE 'moderator%' OR r.role_key IN ('mod_intern','section_moderator') THEN 'moderation' "
            . "WHEN r.role_key LIKE 'support_%' OR r.role_key IN ('support_officer') THEN 'support' "
            . "WHEN r.role_key LIKE 'writer%' OR r.role_key='writer' THEN 'writing' "
            . "WHEN r.role_key IN ('developer','lead_developer') THEN 'development' "
            . "WHEN r.role_key='auditor' THEN 'oversight' ELSE 'management' END,r.role_key,"
            . "a.assigned_at_utc,NULL,NULL,UTC_TIMESTAMP(6) FROM forwext_user_role_assignments a "
            . "INNER JOIN forwext_roles r ON r.role_id=a.role_id WHERE r.kind='staff'",
        ));

    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $tables = (int)$context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() "
            . "AND TABLE_NAME IN ('forwext_staff_role_history','forwext_discipline_appeals','forwext_staff_audit_reports')",
        ));
        $foreignKeys = (int)$context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS "
            . "WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME IN ("
            . "'fk_forwext_staff_history_user','fk_forwext_staff_history_actor',"
            . "'fk_forwext_discipline_appeal_action','fk_forwext_discipline_appeal_user',"
            . "'fk_forwext_discipline_appeal_reviewer')",
        ));
        $paidMembershipRoles = (int)$context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_roles WHERE role_key IN ('premium_member','forwext_member','pass_member')",
        ));
        return $tables === 3 && $foreignKeys === 5 && $paidMembershipRoles === 3
            ? MigrationVerification::passed()
            : MigrationVerification::failed(sprintf(
                'Staff operations verification failed (tables %d/3, foreign keys %d/5, membership roles %d/3).',
                $tables, $foreignKeys, $paidMembershipRoles,
            ));
    }
}
