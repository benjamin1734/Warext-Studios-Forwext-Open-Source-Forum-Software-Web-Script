<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

/** Seeds the approved community/staff roles and their least-privilege defaults. */
final readonly class CreateCommunityStaffRoleMatrix implements Migration
{
    /** @var list<array{string,string,string,int}> */
    private const ROLES = [
        ['member','Üye','custom',100],
        ['new_user','Yeni Üye','custom',110],
        ['veteran','Emektar','custom',400],
        ['emekli','Emekli','custom',400],
        ['server_owner','Sunucu Sahibi','custom',300],
        ['verified_seller','Onaylı Satıcı','custom',295],
        ['approved_hosting','Onaylı Hosting','custom',290],
        ['approved_clan','Onaylı Klan','custom',280],
        ['mod_intern','Stajyer Mod','staff',700],
        ['section_moderator','Bölüm Moderatörü','staff',710],
        ['moderator','Moderatör','staff',720],
        ['moderator_experienced','Moderatör · Deneyimli','staff',730],
        ['moderator_superior','Moderatör · Üstün','staff',740],
        ['moderator_super','Moderatör · Süper','staff',750],
        ['moderator_senior','Moderatör · Kıdemli','staff',760],
        ['moderator_inspector','Moderatör · Müfettiş','staff',770],
        ['moderator_chief','Moderatör · Şef','staff',780],
        ['support_intern','Stajyer Destek Yetkilisi','staff',600],
        ['support_officer','Destek Yetkilisi','staff',610],
        ['support_experienced','Destek · Deneyimli','staff',620],
        ['support_superior','Destek · Üstün','staff',630],
        ['support_super','Destek · Süper','staff',640],
        ['support_senior','Destek · Kıdemli','staff',650],
        ['support_inspector','Destek · Müfettiş','staff',660],
        ['support_chief','Destek · Şef','staff',670],
        ['writer_intern','Stajyer Yazar','staff',500],
        ['writer','Yazar','staff',510],
        ['writer_experienced','Yazar · Deneyimli','staff',520],
        ['writer_superior','Yazar · Üstün','staff',530],
        ['writer_super','Yazar · Süper','staff',540],
        ['writer_senior','Yazar · Kıdemli','staff',550],
        ['writer_inspector','Yazar · Müfettiş','staff',560],
        ['writer_chief','Yazar · Şef','staff',570],
        ['community_manager','Topluluk Yöneticisi','staff',900],
        ['team_manager','Ekip Yöneticisi','staff',900],
        ['general_responsible','Genel Sorumlu','staff',950],
        ['site_manager','Yönetici','staff',980],
        ['developer','Geliştirici','staff',800],
        ['lead_developer','Baş Geliştirici','staff',810],
        ['auditor','Denetmen','staff',850],
    ];

    /** @var list<array{string,string}> */
    private const GROUPS = [
        ['staff_moderation','Moderatör Ekibi'],
        ['staff_support','Destek Ekibi'],
        ['staff_writing','Yazar Ekibi'],
        ['staff_development','Geliştirici Ekibi'],
        ['staff_oversight','Denetim Ekibi'],
        ['staff_management','Yönetim Ekibi'],
    ];

    /** @var array<string,list<string>> */
    private const PERMISSIONS = [
        'mod_intern' => ['report.create','bug.report.create'],
        'server_owner' => ['minecraft_server.create','minecraft_server.manage_own','minecraft_server.claim','minecraft_server.team.manage','minecraft_server.vote_integration.manage'],
        'approved_hosting' => ['marketplace.listing.create','marketplace.listing.manage_own','marketplace.external_link.use'],
        'approved_clan' => ['group.create','group.manage_own','group.view'],
        'verified_seller' => ['marketplace.listing.create','marketplace.listing.manage_own','marketplace.external_link.use','marketplace.delivery.manage_own'],

        'moderator' => ['moderation.access','forum.thread.lock','forum.thread.sticky','forum.thread.feature','forum.thread.moderate','forum.thread.move','forum.thread.merge','forum.thread.split','forum.thread.delete','forum.thread.restore','forum.post.edit_any','forum.post.delete_any','forum.post.restore','forum.post.moderate','moderation.discipline.view','moderation.warning.issue'],
        'moderator_experienced' => ['moderation.access','forum.thread.lock','forum.thread.sticky','forum.thread.feature','forum.thread.moderate','forum.thread.move','forum.thread.merge','forum.thread.split','forum.thread.delete','forum.thread.restore','forum.post.edit_any','forum.post.delete_any','forum.post.restore','forum.post.moderate','moderation.discipline.view','moderation.warning.issue','moderation.restriction.manage','moderation.ban.manage'],
        'moderator_superior' => ['moderation.access','forum.thread.lock','forum.thread.sticky','forum.thread.feature','forum.thread.moderate','forum.thread.move','forum.thread.merge','forum.thread.split','forum.thread.delete','forum.thread.restore','forum.post.edit_any','forum.post.delete_any','forum.post.restore','forum.post.moderate','moderation.discipline.view','moderation.warning.issue','moderation.restriction.manage','moderation.ban.manage'],
        'moderator_super' => ['moderation.access','forum.thread.lock','forum.thread.sticky','forum.thread.feature','forum.thread.moderate','forum.thread.move','forum.thread.merge','forum.thread.split','forum.thread.delete','forum.thread.restore','forum.post.edit_any','forum.post.delete_any','forum.post.restore','forum.post.moderate','moderation.discipline.view','moderation.warning.issue','moderation.restriction.manage','moderation.ban.manage'],
        'moderator_senior' => ['moderation.access','forum.thread.lock','forum.thread.sticky','forum.thread.feature','forum.thread.moderate','forum.thread.move','forum.thread.merge','forum.thread.split','forum.thread.delete','forum.thread.restore','forum.post.edit_any','forum.post.delete_any','forum.post.restore','forum.post.moderate','moderation.discipline.view','moderation.warning.issue','moderation.restriction.manage','moderation.ban.manage'],
        'moderator_inspector' => ['moderation.access','forum.thread.lock','forum.thread.sticky','forum.thread.feature','forum.thread.moderate','forum.thread.move','forum.thread.merge','forum.thread.split','forum.thread.delete','forum.thread.restore','forum.post.edit_any','forum.post.delete_any','forum.post.restore','forum.post.moderate','moderation.discipline.view','moderation.warning.issue','moderation.restriction.manage','moderation.ban.manage','staff.team.manage'],
        'moderator_chief' => ['moderation.access','forum.thread.lock','forum.thread.sticky','forum.thread.feature','forum.thread.moderate','forum.thread.move','forum.thread.merge','forum.thread.split','forum.thread.delete','forum.thread.restore','forum.post.edit_any','forum.post.delete_any','forum.post.restore','forum.post.moderate','moderation.discipline.view','moderation.warning.issue','moderation.restriction.manage','moderation.ban.manage','staff.team.manage','moderation.appeal.review'],

        'support_officer' => ['forum.view','forum.post.create'],
        'support_experienced' => ['forum.view','forum.post.create'],
        'support_superior' => ['forum.view','forum.post.create'],
        'support_super' => ['forum.view','forum.post.create'],
        'support_senior' => ['forum.view','forum.post.create'],
        'support_inspector' => ['forum.view','forum.post.create','staff.team.manage'],
        'support_chief' => ['forum.view','forum.post.create','staff.team.manage','moderation.appeal.review'],

        'writer' => ['forum.view','forum.thread.create','forum.post.create'],
        'writer_experienced' => ['forum.view','forum.thread.create','forum.post.create'],
        'writer_superior' => ['forum.view','forum.thread.create','forum.post.create'],
        'writer_super' => ['forum.view','forum.thread.create','forum.post.create'],
        'writer_senior' => ['forum.view','forum.thread.create','forum.post.create'],
        'writer_inspector' => ['forum.view','forum.thread.create','forum.post.create','staff.team.manage'],
        'writer_chief' => ['forum.view','forum.thread.create','forum.post.create','staff.team.manage','moderation.appeal.review'],

        'community_manager' => ['acp.access','acp.content.view','acp.moderation.view','acp.users.manage','support.ticket.view_all','support.ticket.manage','support.ticket.reply_all','support.ticket.internal_note','support.ticket.assign','support.ticket.escalate','support.ticket.merge','support.ticket.split','support.report.view','support.audit.view','group.moderate_any','giveaway.create','giveaway.manage','trophy.award','promotion.manage','staff.team.manage','moderation.appeal.review'],
        'team_manager' => ['acp.access','acp.content.view','acp.moderation.view','acp.users.manage','support.ticket.view_all','support.ticket.manage','support.ticket.reply_all','support.ticket.internal_note','support.ticket.assign','support.ticket.escalate','support.ticket.merge','support.ticket.split','support.report.view','support.audit.view','group.moderate_any','giveaway.create','giveaway.manage','trophy.award','promotion.manage','staff.team.manage','moderation.appeal.review'],
        'general_responsible' => ['acp.access','acp.content.view','acp.moderation.view','acp.users.manage','support.ticket.view_all','support.ticket.manage','support.ticket.reply_all','support.ticket.internal_note','support.ticket.assign','support.ticket.escalate','support.ticket.merge','support.ticket.split','support.report.view','support.audit.view','group.moderate_any','giveaway.create','giveaway.manage','trophy.award','promotion.manage','staff.team.manage','audit.view','analytics.view_site'],
        'site_manager' => ['acp.access','acp.manage','acp.users.manage','acp.forums.manage','acp.content.view','acp.moderation.view','acp.navigation.manage','acp.permissions.manage','appearance.manage','appearance.theme.manage','appearance.advanced','api.manage','system.health.view','system.logs.view','system.jobs.manage','system.backup.manage','system.maintenance.manage','system.repair.manage','security.manage','critical_content.manage','staff.team.manage','audit.view'],

        'developer' => ['bug.report.create','bug.report.view_all','bug.report.manage','bug.report.assign','bug.report.reply_all','bug.audit.view','system.health.view'],
        'lead_developer' => ['bug.report.create','bug.report.view_all','bug.report.manage','bug.report.assign','bug.report.reply_all','bug.audit.view','system.health.view','system.logs.view'],
        'auditor' => ['audit.view','audit.review','audit.export'],
    ];

    public function id(): MigrationId
    {
        return MigrationId::fromString('20261202103000_community_staff_role_matrix');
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
        $definitions = [
            'staff.team.manage' => 'Manage staff team membership, assignments and team reports.',
            'moderation.appeal.review' => 'Review and decide moderation appeals.',
            'critical_content.manage' => 'Use the audited emergency workflow for critical harmful content.',
            'security.manage' => 'Manage sensitive site security configuration.',
        ];
        foreach ($definitions as $key => $description) {
            $context->execute(new CompiledQuery(
                'INSERT INTO forwext_permissions (permission_key,value_type,description,created_at_utc,updated_at_utc) '
                . "VALUES (:key,'flag',:description,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6)) "
                . 'ON DUPLICATE KEY UPDATE value_type=VALUES(value_type),description=VALUES(description),updated_at_utc=VALUES(updated_at_utc)',
                ['key'=>$key,'description'=>$description],
            ));
        }

        $index = 1;
        foreach (self::GROUPS as [$key,$name]) {
            $sort = $index++ * 10;
            $existing = $context->fetchOne(new CompiledQuery(
                'SELECT group_id FROM forwext_user_groups WHERE group_key=:key', ['key'=>$key],
            ));
            if ($existing !== null) {
                $context->execute(new CompiledQuery(
                    'UPDATE forwext_user_groups SET name=:name,is_system=1,sort_order=:sort,updated_at_utc=UTC_TIMESTAMP(6) WHERE group_key=:key',
                    ['key'=>$key,'name'=>$name,'sort'=>$sort],
                ));
                continue;
            }
            $id = $this->availableId($context, 'forwext_user_groups', 'group_id', 'community-group:' . $key);
            $context->execute(new CompiledQuery(
                'INSERT INTO forwext_user_groups (group_id,group_key,name,is_system,sort_order,created_at_utc,updated_at_utc) '
                . 'VALUES (:id,:key,:name,1,:sort,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))',
                ['id'=>$id,'key'=>$key,'name'=>$name,'sort'=>$sort],
            ));
        }

        foreach (self::ROLES as [$key,$name,$kind,$priority]) {
            $existing = $context->fetchOne(new CompiledQuery(
                'SELECT role_id FROM forwext_roles WHERE role_key=:key', ['key'=>$key],
            ));
            if ($existing !== null) {
                $context->execute(new CompiledQuery(
                    'UPDATE forwext_roles SET name=:name,kind=:kind,priority=:priority,updated_at_utc=UTC_TIMESTAMP(6) WHERE role_key=:key',
                    ['key'=>$key,'name'=>$name,'kind'=>$kind,'priority'=>$priority],
                ));
                continue;
            }
            $id = $this->availableId($context, 'forwext_roles', 'role_id', 'community-role:' . $key);
            $context->execute(new CompiledQuery(
                'INSERT INTO forwext_roles (role_id,role_key,name,kind,is_protected,priority,created_at_utc,updated_at_utc) '
                . 'VALUES (:id,:key,:name,:kind,0,:priority,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))',
                ['id'=>$id,'key'=>$key,'name'=>$name,'kind'=>$kind,'priority'=>$priority],
            ));
        }

        // The installer runs migrations before it creates the first account.
        // Create the protected role here so the permission matrix can be
        // verified; the later account bootstrap resolves this stable key.
        $administrator = $context->fetchOne(new CompiledQuery(
            "SELECT role_id FROM forwext_roles WHERE role_key='administrator'",
        ));
        if ($administrator !== null) {
            $context->execute(new CompiledQuery(
                'UPDATE forwext_roles SET name=:name,kind=:kind,is_protected=1,priority=1000,updated_at_utc=UTC_TIMESTAMP(6) '
                . 'WHERE role_key=:role_key',
                ['name'=>'Site Sahibi','kind'=>'staff','role_key'=>'administrator'],
            ));
        } else {
            $administratorId = $this->availableId($context, 'forwext_roles', 'role_id', 'community-role:administrator');
            $context->execute(new CompiledQuery(
                'INSERT INTO forwext_roles (role_id,role_key,name,kind,is_protected,priority,created_at_utc,updated_at_utc) '
                . 'VALUES (:id,:role_key,:name,:kind,1,1000,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))',
                ['id'=>$administratorId,'role_key'=>'administrator','name'=>'Site Sahibi','kind'=>'staff'],
            ));
        }

        $teamRolePrefixes = [
            'staff_moderation' => ['mod_intern','section_moderator','moderator','moderator_experienced','moderator_superior','moderator_super','moderator_senior','moderator_inspector','moderator_chief'],
            'staff_support' => ['support_intern','support_officer','support_experienced','support_superior','support_super','support_senior','support_inspector','support_chief'],
            'staff_writing' => ['writer_intern','writer','writer_experienced','writer_superior','writer_super','writer_senior','writer_inspector','writer_chief'],
            'staff_development' => ['developer','lead_developer'],
            'staff_oversight' => ['auditor'],
            'staff_management' => ['community_manager','team_manager','general_responsible','site_manager','administrator'],
        ];
        foreach ($teamRolePrefixes as $groupKey => $roleKeys) {
            $roleParameters = [];
            $rolePlaceholders = [];
            foreach ($roleKeys as $index => $roleKey) {
                $parameter = 'role_' . $index;
                $roleParameters[$parameter] = $roleKey;
                $rolePlaceholders[] = ':' . $parameter;
            }
            $context->execute(new CompiledQuery(
                'INSERT IGNORE INTO forwext_user_secondary_groups (user_id,group_id,assigned_at_utc) '
                . 'SELECT a.user_id,g.group_id,UTC_TIMESTAMP(6) FROM forwext_user_role_assignments a '
                . 'INNER JOIN forwext_roles r ON r.role_id=a.role_id '
                . 'INNER JOIN forwext_user_groups g ON g.group_key=:group_key '
                . 'WHERE r.role_key IN (' . implode(',', $rolePlaceholders) . ') '
                . 'AND NOT EXISTS (SELECT 1 FROM forwext_user_primary_groups pg WHERE pg.user_id=a.user_id AND pg.group_id=g.group_id)',
                ['group_key'=>$groupKey,...$roleParameters],
            ));
        }

        foreach (self::PERMISSIONS as $roleKey => $permissions) {
            foreach ($permissions as $permission) {
                $context->execute(new CompiledQuery(
                    'INSERT INTO forwext_permission_global_rules '
                    . '(subject_type,subject_id,permission_key,effect,numeric_limit,updated_at_utc) '
                    . "SELECT 'role',role_id,:permission,'allow',NULL,UTC_TIMESTAMP(6) FROM forwext_roles WHERE role_key=:role "
                    . 'ON DUPLICATE KEY UPDATE effect=VALUES(effect),numeric_limit=VALUES(numeric_limit),updated_at_utc=VALUES(updated_at_utc)',
                    ['permission'=>$permission,'role'=>$roleKey],
                ));
            }
        }

        // Management has broad ACP capability, while the protected installer role remains the owner boundary.
        $context->execute(new CompiledQuery(
            "INSERT INTO forwext_permission_global_rules "
            . '(subject_type,subject_id,permission_key,effect,numeric_limit,updated_at_utc) '
            . "SELECT 'role',r.role_id,p.permission_key,'allow',CASE WHEN p.value_type='numeric' THEN 2147483647 ELSE NULL END,UTC_TIMESTAMP(6) "
            . 'FROM forwext_roles r CROSS JOIN forwext_permissions p '
            . "WHERE r.role_key='site_manager' "
            . 'ON DUPLICATE KEY UPDATE effect=VALUES(effect),numeric_limit=VALUES(numeric_limit),updated_at_utc=VALUES(updated_at_utc)',
        ));

        // Independent review is reserved for the Auditor role; legacy moderator grants are revoked.
        $context->execute(new CompiledQuery(
            "UPDATE forwext_permission_template_rules SET effect='deny',numeric_limit=NULL "
            . "WHERE template_key='moderator' AND permission_key IN ('audit.view','audit.review','audit.export')",
        ));
        $context->execute(new CompiledQuery(
            "UPDATE forwext_permission_global_rules p INNER JOIN forwext_roles r ON r.role_id=p.subject_id "
            . "SET p.effect='deny',p.numeric_limit=NULL,p.updated_at_utc=UTC_TIMESTAMP(6) "
            . "WHERE p.subject_type='role' AND r.role_key='moderator' "
            . "AND p.permission_key IN ('audit.view','audit.review','audit.export')",
        ));

        // Grant the protected Site Owner role the registered permission set.
        $context->execute(new CompiledQuery(
            "INSERT INTO forwext_permission_global_rules "
            . '(subject_type,subject_id,permission_key,effect,numeric_limit,updated_at_utc) '
            . "SELECT 'role',r.role_id,p.permission_key,'allow',CASE WHEN p.value_type='numeric' THEN 2147483647 ELSE NULL END,UTC_TIMESTAMP(6) "
            . 'FROM forwext_roles r CROSS JOIN forwext_permissions p '
            . "WHERE r.role_key='administrator' AND r.is_protected=1 "
            . 'ON DUPLICATE KEY UPDATE effect=VALUES(effect),numeric_limit=VALUES(numeric_limit),updated_at_utc=VALUES(updated_at_utc)',
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $roles = (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_roles WHERE role_key IN ('
            . "'member','new_user','veteran','emekli','server_owner','verified_seller','approved_hosting','approved_clan',"
            . "'mod_intern','section_moderator','moderator','moderator_experienced','moderator_superior','moderator_super','moderator_senior','moderator_inspector','moderator_chief',"
            . "'support_intern','support_officer','support_experienced','support_superior','support_super','support_senior','support_inspector','support_chief',"
            . "'writer_intern','writer','writer_experienced','writer_superior','writer_super','writer_senior','writer_inspector','writer_chief',"
            . "'community_manager','team_manager','general_responsible','site_manager','developer','lead_developer','auditor')",
        ));
        $groups = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_user_groups WHERE group_key IN ('staff_moderation','staff_support','staff_writing','staff_development','staff_oversight','staff_management')",
        ));
        $auditor = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_permission_global_rules p INNER JOIN forwext_roles r ON r.role_id=p.subject_id "
            . "WHERE p.subject_type='role' AND r.role_key='auditor' AND p.permission_key IN ('audit.view','audit.review','audit.export') AND p.effect='allow'",
        ));
        $moderatorAudit = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_permission_global_rules p INNER JOIN forwext_roles r ON r.role_id=p.subject_id "
            . "WHERE p.subject_type='role' AND r.role_key='moderator' AND p.permission_key IN ('audit.view','audit.review','audit.export') AND p.effect='allow'",
        ));
        $protectedOwner = (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_roles WHERE role_key=:role_key AND is_protected=1 AND kind=:kind AND priority=:priority',
            ['role_key'=>'administrator','kind'=>'staff','priority'=>1000],
        ));

        return $roles === count(self::ROLES) && $groups === count(self::GROUPS)
            && $auditor === 3 && $moderatorAudit === 0 && $protectedOwner === 1
            ? MigrationVerification::passed()
            : MigrationVerification::failed(sprintf(
                'Community/staff role verification failed (roles %d/%d, groups %d/%d, auditor grants %d/3, moderator audit grants %d/0, protected owner %d/1).',
                $roles, count(self::ROLES), $groups, count(self::GROUPS), $auditor, $moderatorAudit, $protectedOwner,
            ));
    }

    private function availableId(MigrationContext $context, string $table, string $column, string $seed): string
    {
        for ($attempt = 0; $attempt < 16; $attempt++) {
            $id = substr(hash('sha256', $seed . ':' . $attempt), 0, 32);
            $occupied = $context->fetchOne(new CompiledQuery(
                'SELECT ' . $column . ' FROM ' . $table . ' WHERE ' . $column . '=:id', ['id'=>$id],
            ));
            if ($occupied === null) {
                return $id;
            }
        }

        throw new \RuntimeException('Could not allocate a collision-free identifier for ' . $table . '.');
    }
}
