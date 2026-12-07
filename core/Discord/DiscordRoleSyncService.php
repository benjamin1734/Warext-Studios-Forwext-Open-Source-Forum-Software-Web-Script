<?php

declare(strict_types=1);

namespace Forwext\Core\Discord;

use Forwext\Core\Auth\OAuth\ConnectedAccountStore;
use Forwext\Core\Config\ConfigRepository;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\DatabaseConnection;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Security\Secret\SecretStore;

final readonly class DiscordRoleSyncService
{
    public function __construct(
        private ConfigRepository $config,
        private DatabaseConnection $database,
        private ConnectedAccountStore $accounts,
        private SecretStore $secrets,
        private DiscordBotApiClient $discord,
    ) {}

    public function synchronize(EntityId $userId): string
    {
        if ($this->config->get('discord.enabled') !== true) {
            return 'disabled';
        }
        $account = $this->accounts->findForUser($userId, 'discord');
        if ($account === null) {
            return 'not_linked';
        }
        $guildId = $this->config->get('discord.guild_id');
        $secretName = $this->config->get('discord.bot_token_secret_name', 'discord.bot_token');
        $token = is_string($secretName) ? $this->secrets->get($secretName) : null;
        if (!is_string($guildId) || !is_string($token) || $token === '') {
            return 'not_configured';
        }
        $mappings = $this->mappings();
        if ($mappings === []) {
            return 'no_mappings';
        }
        $currentRoles = $this->discord->memberRoleIds($guildId, $account->subject, $token);
        $assignmentKeys = $this->assignmentKeys($userId);
        $desired = [];
        foreach ($assignmentKeys as $assignmentKey) {
            if (isset($mappings[$assignmentKey])) {
                $desired[$mappings[$assignmentKey]] = true;
            }
        }
        foreach (array_values(array_unique($mappings)) as $roleId) {
            $hasRole = in_array($roleId, $currentRoles, true);
            $wantsRole = isset($desired[$roleId]);
            if ($wantsRole && !$hasRole) {
                $this->discord->setMemberRole($guildId, $account->subject, $roleId, $token, true);
            } elseif (!$wantsRole && $hasRole) {
                $this->discord->setMemberRole($guildId, $account->subject, $roleId, $token, false);
            }
        }
        return 'synchronized';
    }

    public function removeManagedRoles(EntityId $userId): void
    {
        if ($this->config->get('discord.enabled') !== true) {
            return;
        }
        $account = $this->accounts->findForUser($userId, 'discord');
        $guildId = $this->config->get('discord.guild_id');
        $secretName = $this->config->get('discord.bot_token_secret_name', 'discord.bot_token');
        $token = is_string($secretName) ? $this->secrets->get($secretName) : null;
        if ($account === null || !is_string($guildId) || !is_string($token) || $token === '') {
            return;
        }
        $currentRoles = $this->discord->memberRoleIds($guildId, $account->subject, $token);
        foreach (array_values(array_unique($this->mappings())) as $roleId) {
            if (in_array($roleId, $currentRoles, true)) {
                $this->discord->setMemberRole($guildId, $account->subject, $roleId, $token, false);
            }
        }
    }

    /** @return array<string,string> */
    public function mappings(): array
    {
        $raw = $this->config->get('discord.role_mappings', []);
        if (!is_array($raw)) {
            return [];
        }
        $mappings = [];
        foreach ($raw as $line) {
            if (!is_string($line) || !str_contains($line, '=')) {
                continue;
            }
            [$group, $role] = array_map('trim', explode('=', $line, 2));
            if (preg_match('/^(?:group|role):[a-z][a-z0-9_]{1,63}$/D', $group) === 1
                && preg_match('/^[0-9]{17,20}$/D', $role) === 1
            ) {
                $mappings[$group] = $role;
            } elseif (preg_match('/^[a-z][a-z0-9_]{1,63}$/D', $group) === 1
                && preg_match('/^[0-9]{17,20}$/D', $role) === 1
            ) {
                $mappings['group:' . $group] = $role;
            }
        }
        return $mappings;
    }

    /** @return list<string> */
    private function assignmentKeys(EntityId $userId): array
    {
        $keys = [];
        foreach ([
            ['SELECT g.group_key FROM forwext_user_primary_groups pg INNER JOIN forwext_user_groups g ON g.group_id=pg.group_id WHERE pg.user_id=:user_id', 'group:'],
            ['SELECT g.group_key FROM forwext_user_secondary_groups sg INNER JOIN forwext_user_groups g ON g.group_id=sg.group_id WHERE sg.user_id=:user_id', 'group:'],
            ['SELECT r.role_key FROM forwext_user_role_assignments a INNER JOIN forwext_roles r ON r.role_id=a.role_id WHERE a.user_id=:user_id', 'role:'],
        ] as [$sql, $prefix]) {
            foreach ($this->database->fetchAll(new CompiledQuery($sql, ['user_id' => $userId->value()])) as $row) {
                if (is_string($row['group_key'] ?? null)) {
                    $keys[] = $prefix . $row['group_key'];
                } elseif (is_string($row['role_key'] ?? null)) {
                    $keys[] = $prefix . $row['role_key'];
                }
            }
        }
        return array_values(array_unique($keys));
    }
}
