<?php

declare(strict_types=1);

namespace Forwext\App\Web\Admin;

use InvalidArgumentException;

/** Safe, editable starting permission sets for common Forwext staff roles. */
final class AdminRoleStarterCatalog
{
    /** @return array<string,array{label:string,key:string,description:string,scope:string,permissions:array<string,string>,node_permissions:array<string,string>}> */
    public static function all(): array
    {
        return [
            'forum-moderator' => [
                'label' => 'Forum Moderatörü',
                'key' => 'forum_moderator',
                'description' => 'Seçilen forumda konuları ve mesajları yönetir. ACP erişimi verilmez; yetkileri oluştururken forum bazında düzenleyebilirsin.',
                'scope' => 'FORUM',
                'permissions' => ['moderation.access' => 'allow'],
                'node_permissions' => [
                    'forum.view' => 'allow',
                    'forum.thread.lock' => 'allow',
                    'forum.thread.sticky' => 'allow',
                    'forum.thread.delete' => 'allow',
                    'forum.thread.restore' => 'allow',
                    'forum.post.delete_any' => 'allow',
                    'forum.post.restore' => 'allow',
                ],
            ],
            'forum-support' => [
                'label' => 'Forum Destek Ekibi',
                'key' => 'forum_support',
                'description' => 'Seçilen destek forumunda konuları görüntüleyip yanıtlar. ACP ve özel destek talebi yönetimi bu role eklenmez.',
                'scope' => 'FORUM',
                'permissions' => ['support.forum.access' => 'allow'],
                'node_permissions' => [
                    'forum.view' => 'allow',
                    'forum.post.create' => 'allow',
                ],
            ],
            'management-support' => [
                'label' => 'Yönetim Ekibi · Destek',
                'key' => 'management_support',
                'description' => 'Yalnızca destek talebi yönetimi için ACP girişi ve gerekli destek izinlerini önerir. Başka ACP bölümleri eklenmez.',
                'scope' => 'ACP · DESTEK',
                'permissions' => [
                    'acp.access' => 'allow',
                    'support.ticket.management_team' => 'allow',
                    'support.ticket.view_all' => 'allow',
                ],
                'node_permissions' => [],
            ],
            'community-manager' => [
                'label' => 'Topluluk Yöneticisi',
                'key' => 'community_manager',
                'description' => 'Üye, forum ve içerik yönetimi için sınırlı ACP erişimi önerir. Tema ve şablon izinleri eklenmez.',
                'scope' => 'SINIRLI ACP',
                'permissions' => [
                    'acp.access' => 'allow',
                    'acp.users.manage' => 'allow',
                    'acp.forums.manage' => 'allow',
                    'acp.content.view' => 'allow',
                ],
                'node_permissions' => [],
            ],
        ];
    }

    /** @return array<string,array{effect:string,numeric_limit:null}> */
    public static function rules(string $template, mixed $input): array
    {
        $definition = self::all()[$template] ?? null;
        if ($definition === null) {
            throw new InvalidArgumentException('Ekip rolü başlangıcı geçersiz.');
        }
        if (!is_array($input) || count($input) > count($definition['permissions'])) {
            throw new InvalidArgumentException('Başlangıç izinleri geçersiz.');
        }

        $rules = [];
        foreach ($definition['permissions'] as $key => $defaultEffect) {
            $effect = $input[$key] ?? $defaultEffect;
            if (!is_string($effect) || !in_array($effect, ['allow', 'deny', 'inherit'], true)) {
                throw new InvalidArgumentException('Başlangıç izin durumu geçersiz.');
            }
            if ($effect !== 'inherit') {
                $rules[$key] = ['effect' => $effect, 'numeric_limit' => null];
            }
        }

        foreach (array_keys($input) as $key) {
            if (!is_string($key) || !array_key_exists($key, $definition['permissions'])) {
                throw new InvalidArgumentException('Bu rol başlangıcında olmayan bir izin gönderildi.');
            }
        }

        return $rules;
    }

    /** @return array<string,array{effect:string,numeric_limit:null}> */
    public static function nodeRules(string $template, mixed $input): array
    {
        $definition = self::all()[$template] ?? null;
        if ($definition === null) {
            throw new InvalidArgumentException('Ekip rolü başlangıcı geçersiz.');
        }
        $permissions = $definition['node_permissions'];
        if (!is_array($input) || count($input) > count($permissions)) {
            throw new InvalidArgumentException('Forum başlangıç izinleri geçersiz.');
        }
        $rules = [];
        foreach ($permissions as $key => $defaultEffect) {
            $effect = $input[$key] ?? $defaultEffect;
            if (!is_string($effect) || !in_array($effect, ['allow', 'deny', 'inherit'], true)) {
                throw new InvalidArgumentException('Forum başlangıç izin durumu geçersiz.');
            }
            if ($effect !== 'inherit') {
                $rules[$key] = ['effect' => $effect, 'numeric_limit' => null];
            }
        }
        foreach (array_keys($input) as $key) {
            if (!is_string($key) || !array_key_exists($key, $permissions)) {
                throw new InvalidArgumentException('Bu rol başlangıcında olmayan bir forum izni gönderildi.');
            }
        }
        return $rules;
    }
}
