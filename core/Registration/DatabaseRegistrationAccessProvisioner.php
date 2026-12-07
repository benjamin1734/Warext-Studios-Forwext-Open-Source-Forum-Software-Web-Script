<?php

declare(strict_types=1);

namespace Forwext\Core\Registration;

use DateTimeImmutable;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\TransactionalQueryExecutor;
use Forwext\Core\Domain\Entity\EntityId;
use RuntimeException;

/** Provisions a newly created account with the site's safe starter access. */
final readonly class DatabaseRegistrationAccessProvisioner
{
    public function __construct(private TransactionalQueryExecutor $database)
    {
    }

    /** Must be called inside the account-registration transaction. */
    public function provision(EntityId $userId, DateTimeImmutable $at, string $template = 'new_user'): void
    {
        $groupId = $this->database->fetchValue(new CompiledQuery(
            "SELECT `group_id` FROM `forwext_user_groups` WHERE `group_key` = 'registered' LIMIT 1",
        ));
        if (!is_string($groupId) || $groupId === '') {
            throw new RuntimeException('The registered user group is unavailable.');
        }

        $timestamp = $at->format('Y-m-d H:i:s.u');
        $this->database->execute(new CompiledQuery(
            'INSERT INTO `forwext_user_primary_groups` (`user_id`, `group_id`, `assigned_at_utc`) '
            . 'VALUES (:user_id, :group_id, :assigned_at)',
            ['user_id' => $userId->value(), 'group_id' => $groupId, 'assigned_at' => $timestamp],
        ));

        $newUserRoleId = $this->database->fetchValue(new CompiledQuery(
            "SELECT role_id FROM forwext_roles WHERE role_key='new_user' LIMIT 1",
        ));
        if (!is_string($newUserRoleId) || $newUserRoleId === '') {
            throw new RuntimeException('The New Member role is unavailable.');
        }
        $this->database->execute(new CompiledQuery(
            'INSERT INTO forwext_user_role_assignments(user_id,role_id,assigned_at_utc) VALUES(:user_id,:role_id,:assigned_at)',
            ['user_id'=>$userId->value(),'role_id'=>$newUserRoleId,'assigned_at'=>$timestamp],
        ));

        $templateRuleCount = (int) $this->database->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM `forwext_permission_template_rules` WHERE `template_key` = :template',
            ['template' => $template],
        ));
        if ($templateRuleCount < 1) {
            throw new RuntimeException('The requested registration permission template is unavailable.');
        }

        $this->database->execute(new CompiledQuery(
            'INSERT INTO `forwext_permission_global_rules` '
            . '(`subject_type`, `subject_id`, `permission_key`, `effect`, `numeric_limit`, `updated_at_utc`) '
            . "SELECT 'user', :user_id, `permission_key`, `effect`, `numeric_limit`, :updated_at "
            . 'FROM `forwext_permission_template_rules` WHERE `template_key` = :template',
            ['user_id' => $userId->value(), 'updated_at' => $timestamp, 'template' => $template],
        ));
    }

    /** Replace only unchanged rules copied from the old system template; preserve administrator overrides. */
    public function transitionTemplate(EntityId $userId, string $from, string $to, DateTimeImmutable $at): void
    {
        $targetCount = (int) $this->database->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM `forwext_permission_template_rules` WHERE `template_key` = :template',
            ['template' => $to],
        ));
        if ($targetCount < 1) {
            throw new RuntimeException('The target member permission template is unavailable.');
        }
        $params = ['user_id' => $userId->value(), 'from_template' => $from, 'to_template' => $to,
            'updated_at' => $at->format('Y-m-d H:i:s.u')];

        // Carry forward only direct user rules that still equal the previous template.
        $this->database->execute(new CompiledQuery(
            'UPDATE `forwext_permission_global_rules` AS current_rule '
            . 'INNER JOIN `forwext_permission_template_rules` AS old_rule '
            . 'ON old_rule.`template_key` = :from_template AND old_rule.`permission_key` = current_rule.`permission_key` '
            . 'AND old_rule.`effect` = current_rule.`effect` AND old_rule.`numeric_limit` <=> current_rule.`numeric_limit` '
            . 'INNER JOIN `forwext_permission_template_rules` AS new_rule '
            . 'ON new_rule.`template_key` = :to_template AND new_rule.`permission_key` = current_rule.`permission_key` '
            . 'SET current_rule.`effect` = new_rule.`effect`, current_rule.`numeric_limit` = new_rule.`numeric_limit`, '
            . 'current_rule.`updated_at_utc` = :updated_at '
            . 'WHERE current_rule.`subject_type` = \'user\' AND current_rule.`subject_id` = :user_id', $params,
        ));
        $this->database->execute(new CompiledQuery(
            'DELETE current_rule FROM `forwext_permission_global_rules` AS current_rule '
            . 'INNER JOIN `forwext_permission_template_rules` AS old_rule '
            . 'ON old_rule.`template_key` = :from_template AND old_rule.`permission_key` = current_rule.`permission_key` '
            . 'AND old_rule.`effect` = current_rule.`effect` AND old_rule.`numeric_limit` <=> current_rule.`numeric_limit` '
            . 'LEFT JOIN `forwext_permission_template_rules` AS new_rule '
            . 'ON new_rule.`template_key` = :to_template AND new_rule.`permission_key` = current_rule.`permission_key` '
            . 'WHERE current_rule.`subject_type` = \'user\' AND current_rule.`subject_id` = :user_id '
            . 'AND new_rule.`permission_key` IS NULL', $params,
        ));
        $this->database->execute(new CompiledQuery(
            'INSERT INTO `forwext_permission_global_rules` '
            . '(`subject_type`,`subject_id`,`permission_key`,`effect`,`numeric_limit`,`updated_at_utc`) '
            . 'SELECT \'user\', :user_id, target.`permission_key`, target.`effect`, target.`numeric_limit`, :updated_at '
            . 'FROM `forwext_permission_template_rules` AS target '
            . 'WHERE target.`template_key` = :to_template AND NOT EXISTS ('
            . 'SELECT 1 FROM `forwext_permission_global_rules` AS current_rule '
            . 'WHERE current_rule.`subject_type` = \'user\' AND current_rule.`subject_id` = :user_id_exists '
            . 'AND current_rule.`permission_key` = target.`permission_key`)',
            $params + ['user_id_exists' => $userId->value()],
        ));
    }
}
