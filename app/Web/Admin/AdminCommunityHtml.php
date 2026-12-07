<?php

declare(strict_types=1);

namespace Forwext\App\Web\Admin;

use Forwext\Core\Admin\Community\AdminCommunitySection;
use Forwext\Core\Audit\AuditEvent;
use Forwext\Core\Domain\Access\Appearance\RoleAppearance;
use Forwext\Core\Domain\Access\Permission\Analyzer\PermissionAnalysis;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Domain\User\User;
use Forwext\Core\Domain\User\UserStatus;
use Forwext\Core\Forum\Metadata\ForumContentConfiguration;
use Forwext\Core\Forum\Node\ForumNode;
use Forwext\Core\Forum\Node\ForumNodeType;
use Forwext\Core\Routing\BasePath;
use Forwext\App\Web\Profile\ProfileHtml;

final class AdminCommunityHtml
{
    /** @param array<string,mixed> $snapshot */
    public static function page(
        AdminCommunitySection $section,
        array $snapshot,
        BasePath $basePath,
        string $csrf,
        EntityId $actor,
    ): string {
        $relatedSections = match ($section) {
            AdminCommunitySection::Users, AdminCommunitySection::Access => [
                AdminCommunitySection::Users,
                AdminCommunitySection::Access,
            ],
            AdminCommunitySection::Forums, AdminCommunitySection::Content => [
                AdminCommunitySection::Forums,
                AdminCommunitySection::Content,
            ],
            AdminCommunitySection::Moderation => [],
        };
        if (in_array($section, [AdminCommunitySection::Users, AdminCommunitySection::Access], true)) {
            $canManageUsers = $section === AdminCommunitySection::Users
                ? true
                : (bool) ($snapshot['access']['can_manage_users'] ?? false);
            $canManageAccess = $section === AdminCommunitySection::Users
                ? (bool) ($snapshot['access']['can_manage_access'] ?? false)
                : true;
            $relatedSections = array_values(array_filter($relatedSections, static fn (AdminCommunitySection $tab): bool =>
                $tab === AdminCommunitySection::Users ? $canManageUsers : $canManageAccess));
        }
        if (in_array($section, [AdminCommunitySection::Forums, AdminCommunitySection::Content], true)) {
            $canManageForums = $section === AdminCommunitySection::Forums
                ? true
                : (bool) ($snapshot['operations']['can_manage_forums'] ?? false);
            $canViewContent = $section === AdminCommunitySection::Content
                ? true
                : (bool) ($snapshot['forums']['can_view_content'] ?? false);
            $relatedSections = array_values(array_filter($relatedSections, static fn (AdminCommunitySection $tab): bool =>
                $tab === AdminCommunitySection::Forums ? $canManageForums : $canViewContent));
        }
        $tabs = '';
        foreach ($relatedSections as $tab) {
            $tabs .= '<a class="ac-tab" href="' . self::e($basePath->prepend($tab->path())) . '"'
                . ($tab === $section ? ' aria-current="page"' : '') . '>' . self::e($tab->label()) . '</a>';
        }
        $sectionNav = count($relatedSections) > 1
            ? '<nav class="ac-tabs" aria-label="'
                . ($section === AdminCommunitySection::Users || $section === AdminCommunitySection::Access
                    ? 'Üyeler ve erişim'
                    : 'Forum ve içerik')
                . '">' . $tabs . '</nav>'
            : '';

        $body = match ($section) {
            AdminCommunitySection::Users => self::users(
                $snapshot['users'],
                $snapshot['access'],
                $basePath,
                $csrf,
                $actor,
            ),
            AdminCommunitySection::Access => self::access($snapshot['access'], $basePath, $csrf),
            AdminCommunitySection::Forums => self::forums(
                $snapshot['forums'],
                $basePath,
                $csrf,
                ($snapshot['forums']['metadata_configuration'] ?? null) instanceof ForumContentConfiguration
                    ? $snapshot['forums']['metadata_configuration']
                    : null,
            ),
            AdminCommunitySection::Content => self::content($snapshot['operations'], $basePath),
            AdminCommunitySection::Moderation => self::moderation($snapshot['operations'], $basePath),
        };

        return '<section class="ac-community">'
            . '<header class="ac-community-hero"><div><span class="ac-community-eyebrow">TOPLULUK YÖNETİMİ</span>'
            . '<h1>' . self::e($section->label()) . '</h1><p>' . self::sectionDescription($section) . '</p></div>'
            . '<a class="ac-community-home" href="' . self::e($basePath->prepend('/admin')) . '">Yönetim merkezine dön</a></header>'
            . self::qualityGuidance($section)
            . $sectionNav
            . $body
            . '</section>';
    }

    /** @param array<string,mixed> $usersSnapshot @param array<string,mixed> $accessSnapshot */
    private static function users(
        array $usersSnapshot,
        array $accessSnapshot,
        BasePath $basePath,
        string $csrf,
        EntityId $actor,
    ): string {
        $rows = $usersSnapshot['users'];
        $selected = $usersSnapshot['selected'];
        $history = $usersSnapshot['selected_history'];
        $assignment = $usersSnapshot['access'];
        $query = trim((string) ($usersSnapshot['search'] ?? ''));
        $page = max(1, (int) ($usersSnapshot['page'] ?? 1));
        $perPage = max(1, (int) ($usersSnapshot['per_page'] ?? 50));
        $pageCount = max(1, (int) ($usersSnapshot['page_count'] ?? 1));
        $total = max(0, (int) ($usersSnapshot['total'] ?? count($rows)));
        $filterStatus = (string) ($usersSnapshot['status_filter'] ?? 'all');
        $groupFilter = (string) ($usersSnapshot['group_filter'] ?? '');
        $roleFilter = (string) ($usersSnapshot['role_filter'] ?? '');
        $groups = $accessSnapshot['groups'];
        $roles = $accessSnapshot['roles'];
        $directoryAction = self::e($basePath->prepend('/admin/users'));
        $returnState = [];
        if ($query !== '') {
            $returnState['q'] = $query;
        }
        if ($filterStatus !== 'all') {
            $returnState['status'] = $filterStatus;
        }
        if ($groupFilter !== '') {
            $returnState['group'] = $groupFilter;
        }
        if ($roleFilter !== '') {
            $returnState['role'] = $roleFilter;
        }
        if ($perPage !== 50) {
            $returnState['per_page'] = $perPage;
        }
        if ($page > 1) {
            $returnState['page'] = $page;
        }
        $postActionPath = '/admin/users';
        if ($returnState !== []) {
            $postActionPath .= '?' . http_build_query($returnState, '', '&', PHP_QUERY_RFC3986);
        }
        $action = self::e($basePath->prepend($postActionPath));

        $groupNames = [];
        foreach ($groups as $group) {
            $groupNames[(string) $group['group_id']] = (string) $group['name'];
        }
        $roleNames = [];
        foreach ($roles as $role) {
            $roleNames[(string) $role['role_id']] = (string) $role['name'];
        }

        $table = '';
        foreach ($rows as $row) {
            $rowUserId = (string) $row['user_id'];
            $isSelected = $selected instanceof User && $selected->id()->value() === $rowUserId;
            $url = $basePath->prepend('/admin/users?user=' . rawurlencode((string) $row['user_id'])
                . ($query !== '' ? '&q=' . rawurlencode($query) : '')
                . ($filterStatus !== 'all' ? '&status=' . rawurlencode($filterStatus) : '')
                . ($groupFilter !== '' ? '&group=' . rawurlencode($groupFilter) : '')
                . ($roleFilter !== '' ? '&role=' . rawurlencode($roleFilter) : '')
                . ($perPage !== 50 ? '&per_page=' . $perPage : '')
                . ($page > 1 ? '&page=' . $page : ''));
            $username = (string) $row['username'];
            $primaryGroupName = trim((string) ($row['primary_group_name'] ?? ''));
            $roleNamesText = trim((string) ($row['role_names'] ?? ''));
            $memberPath = ProfileHtml::memberPath($basePath, $username);
            $avatar = '<span class="ac-user-avatar"><img data-member-avatar-image src="'
                . self::e($memberPath . '/avatar') . '" alt="" loading="lazy" decoding="async">'
                . '<span data-avatar-fallback aria-hidden="true">' . ProfileHtml::initial($username) . '</span></span>';
            $table .= '<tr' . ($isSelected ? ' data-selected="true"' : '') . '><td><div class="ac-user-identity">' . $avatar . '<div><a href="' . self::e($url) . '"'
                . ($isSelected ? ' aria-current="true"' : '') . '><strong>' . self::e((string) $row['username'])
                . '</strong></a><small class="ac-user-id">' . self::e((string) $row['user_id']) . '</small></div></div></td>'
                . '<td><span class="ac-user-email">' . self::e((string) $row['email']) . '</span></td>'
                . '<td><span class="ac-user-group-tag">' . self::e($primaryGroupName !== '' ? $primaryGroupName : 'Atanmamış')
                . '</span><small class="ac-user-subline ac-user-role-summary">Roller · '
                . self::e($roleNamesText !== '' ? $roleNamesText : 'Rol yok') . '</small></td>'
                . '<td><span class="ac-badge ac-user-status" data-status="' . self::e((string) $row['status']) . '">'
                . self::userStatusLabel((string) $row['status']) . '</span></td>'
                . '<td><span>' . self::e((string) $row['locale']) . '</span><small class="ac-user-subline">'
                . self::e((string) $row['timezone']) . '</small></td>'
                . '<td><span>' . self::e((string) $row['created_at_utc']) . '</span><small class="ac-user-subline">Güncellendi '
                . self::e((string) $row['updated_at_utc']) . '</small></td></tr>';
        }

        $detail = '<div class="ac-user-empty"><strong>Kullanıcı seçilmedi.</strong><span>Hesap ayrıntılarını açmak için kullanıcı listesinden bir üyeyi seç.</span></div>';
        if ($selected instanceof User) {
            $self = $selected->id()->equals($actor);
            $primaryOptions = '<option value="">Atanmamış</option>';
            foreach ($groups as $group) {
                $id = (string) $group['group_id'];
                $primaryOptions .= '<option value="' . self::e($id) . '"'
                    . (($assignment['primary'] ?? null) === $id ? ' selected' : '') . '>'
                    . self::e((string) $group['name']) . '</option>';
            }

            $secondaryOptions = '';
            foreach ($groups as $group) {
                $id = (string) $group['group_id'];
                $secondaryOptions .= '<label class="ac-access-choice-option"><input type="checkbox" name="secondary_group_ids[]" value="'
                    . self::e($id) . '"' . (in_array($id, $assignment['secondary'], true) ? ' checked' : '') . '><span>'
                    . self::e((string) $group['name']) . '</span></label>';
            }

            $roleOptions = '';
            foreach ($roles as $role) {
                $id = (string) $role['role_id'];
                $roleOptions .= '<label class="ac-access-choice-option"><input type="checkbox" name="role_ids[]" value="'
                    . self::e($id) . '"' . (in_array($id, $assignment['roles'], true) ? ' checked' : '') . '><span><strong>'
                    . self::e((string) $role['name']) . '</strong><small>' . self::roleKindLabel((string) $role['kind'])
                    . '</small></span></label>';
            }

            $statusOptions = '';
            foreach ([UserStatus::Active, UserStatus::PendingApproval, UserStatus::Deactivated, UserStatus::DeletionPending] as $status) {
                $statusOptions .= '<option value="' . self::e($status->value) . '"'
                    . ($selected->status() === $status ? ' selected' : '') . '>' . self::userStatusLabel($status->value) . '</option>';
            }

            $secondaryLabels = [];
            foreach ($assignment['secondary'] as $id) {
                $secondaryLabels[] = $groupNames[$id] ?? $id;
            }
            $roleLabels = [];
            foreach ($assignment['roles'] as $id) {
                $roleLabels[] = $roleNames[$id] ?? $id;
            }
            $primaryLabel = ($assignment['primary'] ?? null) === null
                ? 'Atanmamış'
                : ($groupNames[$assignment['primary']] ?? $assignment['primary']);

            $historyRows = '';
            foreach ($history as $entry) {
                $historyRows .= '<tr><td><strong>' . self::e($entry->eventType) . '</strong></td><td>'
                    . self::e(implode(', ', $entry->changedFields)) . '</td><td>'
                    . self::e($entry->occurredAt->format('Y-m-d H:i:s')) . '</td><td>'
                    . self::e($entry->reasonCode ?? '—') . '</td></tr>';
            }

            $selectedUsername = $selected->username()->display();
            $selectedMemberPath = ProfileHtml::memberPath($basePath, $selectedUsername);
            $userActions = '<a class="ac-btn" href="' . self::e($selectedMemberPath)
                . '">Profili görüntüle</a>';
            if (!empty($accessSnapshot['can_view_discipline'])) {
                $disciplineHref = $basePath->prepend(
                    '/moderation/discipline?target=' . rawurlencode($selectedUsername),
                );
                $userActions .= '<a class="ac-btn" href="' . self::e($disciplineHref)
                    . '">Disiplin geçmişini görüntüle</a>';
            }
            if (!empty($accessSnapshot['can_issue_warning'])) {
                $warningHref = $basePath->prepend(
                    '/moderation/discipline/warnings/new?target=' . rawurlencode($selectedUsername),
                );
                $userActions .= '<a class="ac-btn" href="' . self::e($warningHref) . '">Uyarı ver</a>';
            }
            if (!empty($accessSnapshot['can_manage_access'])) {
                $analysisHref = $basePath->prepend(
                    '/admin/access?analyze_user=' . rawurlencode($selected->id()->value()),
                );
                $userActions .= '<a class="ac-btn" href="' . self::e($analysisHref)
                    . '">Yetkiyi analiz et</a>';
            }
            $selectedAvatar = '<span class="ac-user-avatar ac-user-avatar-large"><img data-member-avatar-image src="'
                . self::e($selectedMemberPath . '/avatar') . '" alt="" loading="lazy" decoding="async">'
                . '<span data-avatar-fallback aria-hidden="true">' . ProfileHtml::initial($selectedUsername) . '</span></span>';
            $detail = '<div class="ac-user-detail">'
                . '<section class="ac-panel ac-user-summary"><div class="ac-user-summary-head">' . $selectedAvatar . '<div class="ac-user-summary-identity"><span class="ac-muted">Seçili hesap</span><h2>'
                . self::e($selectedUsername) . '</h2><p>' . self::e($selected->email()->value()) . '</p></div>'
                . '<span class="ac-badge ac-user-status" data-status="' . self::e($selected->status()->value) . '">'
                . self::userStatusLabel($selected->status()->value) . '</span></div>'
                . '<div class="ac-user-facts">'
                . self::userFact('Kullanıcı ID', $selected->id()->value())
                . self::userFact('Dil', $selected->locale()->value())
                . self::userFact('Saat dilimi', $selected->timezone()->value())
                . self::userFact('Oluşturuldu', $selected->createdAt()->format('Y-m-d H:i:s') . ' UTC')
                . self::userFact('Güncellendi', $selected->updatedAt()->format('Y-m-d H:i:s') . ' UTC')
                . self::userFact('Kayıt sürümü', (string) $selected->version())
                . '</div>'
                . ($self ? '<div class="ac-user-lockout-note">Kendi hesap erişimini ve durumunu buradan değiştiremezsin. Yönetici hesabının kilitlenmesine karşı koruma açık.</div>' : '')
                . '<div class="ac-actions">' . $userActions . '</div></section>'
                . '<section class="ac-panel ac-user-access-summary"><div class="ac-heading"><div><h2>Doğrudan grup ve rol atamaları</h2>'
                . '<p class="ac-muted">Bu özet etkin izin sonucunu değil, hesaba doğrudan atanmış grupları ve rolleri gösterir.</p></div></div>'
                . '<div class="ac-user-access-grid">'
                . self::userAccessFact('Birincil grup', $primaryLabel)
                . self::userAccessFact('Ek gruplar', $secondaryLabels === [] ? 'Yok' : implode(', ', $secondaryLabels))
                . self::userAccessFact('Doğrudan roller', $roleLabels === [] ? 'Yok' : implode(', ', $roleLabels))
                . '</div></section>'
                . '<div class="ac-user-edit-grid"><section class="ac-panel"><h2>Grup ve rol ataması</h2><p class="ac-muted">Profil bannerları bu rollerden gelir. Bir kullanıcıya birden fazla rol atayabilirsin.</p><form class="ac-form" method="post" action="' . $action . '">'
                . self::hidden($csrf, 'replace_access', $selected->id()->value())
                . '<label>Birincil grup<select name="primary_group_id">' . $primaryOptions . '</select></label>'
                . '<fieldset class="ac-access-choice"><legend>Ek gruplar</legend><div class="ac-access-choice-list">'
                . ($secondaryOptions !== '' ? $secondaryOptions : '<span class="ac-access-choice-empty">Henüz grup tanımlanmamış.</span>')
                . '</div></fieldset><fieldset class="ac-access-choice"><legend>Profil rolleri ve bannerlar</legend>'
                . '<div class="ac-access-choice-list">'
                . ($roleOptions !== '' ? $roleOptions : '<span class="ac-access-choice-empty">Henüz profil rolü tanımlanmamış.</span>')
                . '</div></fieldset>'
                . '<button class="ac-btn" type="submit"' . ($self ? ' disabled' : '') . '>Atamaları kaydet</button></form></section>'
                . '<section class="ac-panel"><h2>Hesap durumu</h2><form class="ac-form" method="post" action="' . $action . '">'
                . self::hidden($csrf, 'change_status', $selected->id()->value())
                . '<label>Durum<select name="status">' . $statusOptions . '</select></label>'
                . '<label>Değişiklik nedeni<input name="reason" maxlength="120" required placeholder="Örn. hesap incelemesi tamamlandı"></label>'
                . '<button class="ac-btn" type="submit"' . ($self ? ' disabled' : '') . '>Durumu güncelle</button></form>'
                . '<p class="ac-muted">Askıya alma ve yasaklama işlemleri Moderasyon bölümünden yapılır.</p></section></div>'
                . '<section class="ac-panel ac-user-history"><div class="ac-heading"><div><h2>Kullanıcı geçmişi</h2>'
                . '<p class="ac-muted">User aggregate tarafından tutulan son değişiklik kayıtları.</p></div><span class="ac-count">'
                . count($history) . '</span></div><div class="ac-table-wrap"><table class="ac-table"><thead><tr><th>Olay</th><th>Alanlar</th><th>Zaman</th><th>Neden</th></tr></thead><tbody>'
                . ($historyRows !== '' ? $historyRows : '<tr><td colspan="4">Geçmiş yok.</td></tr>')
                . '</tbody></table></div></section></div>';
        }

        $first = $total === 0 ? 0 : (($page - 1) * $perPage) + 1;
        $last = min($total, ($page - 1) * $perPage + count($rows));
        $searchSummary = $query === ''
            ? $total . ' kullanıcıdan ' . $first . '–' . $last . ' arası'
            : '“' . self::e($query) . '” için ' . $total . ' sonuç · ' . $first . '–' . $last . ' arası';
        if ($filterStatus !== 'all') {
            $searchSummary .= ' · Durum: ' . self::userStatusLabel($filterStatus);
        }
        if ($groupFilter !== '') {
            $searchSummary .= ' · Grup: ' . self::e($groupNames[$groupFilter] ?? $groupFilter);
        }
        if ($roleFilter !== '') {
            $searchSummary .= ' · Rol: ' . self::e($roleNames[$roleFilter] ?? $roleFilter);
        }

        $pageLink = static function (int $number, string $label, bool $current = false) use ($basePath, $query, $filterStatus, $groupFilter, $roleFilter, $perPage): string {
            $href = '/admin/users?page=' . $number . ($query !== '' ? '&q=' . rawurlencode($query) : '')
                . ($filterStatus !== 'all' ? '&status=' . rawurlencode($filterStatus) : '')
                . ($groupFilter !== '' ? '&group=' . rawurlencode($groupFilter) : '')
                . ($roleFilter !== '' ? '&role=' . rawurlencode($roleFilter) : '')
                . ($perPage !== 50 ? '&per_page=' . $perPage : '');
            return '<a class="ac-user-page" href="' . self::e($basePath->prepend($href)) . '"'
                . ($current ? ' aria-current="page"' : '') . '>' . self::e($label) . '</a>';
        };
        $pagination = '';
        if ($pageCount > 1) {
            $links = $page > 1 ? $pageLink(1, 'İlk') . $pageLink($page - 1, 'Önceki') : '';
            $lower = max(1, $page - 2);
            $upper = min($pageCount, $page + 2);
            if ($lower > 1) {
                $links .= '<span class="ac-user-page-ellipsis" aria-hidden="true">…</span>';
            }
            for ($number = $lower; $number <= $upper; $number++) {
                $links .= $pageLink($number, (string) $number, $number === $page);
            }
            if ($upper < $pageCount) {
                $links .= '<span class="ac-user-page-ellipsis" aria-hidden="true">…</span>';
            }
            if ($page < $pageCount) {
                $links .= $pageLink($page + 1, 'Sonraki') . $pageLink($pageCount, 'Son');
            }
            $pagination = '<nav class="ac-user-pagination" aria-label="Kullanıcı dizini sayfaları">'
                . '<span class="ac-user-pagination-context">Sayfa ' . $page . ' / ' . $pageCount . '</span>'
                . '<div class="ac-user-pages">' . $links . '</div></nav>';
        }

        $statusFilterOptions = '<option value="all"' . ($filterStatus === 'all' ? ' selected' : '') . '>Tüm durumlar</option>';
        foreach (UserStatus::cases() as $status) {
            $statusFilterOptions .= '<option value="' . self::e($status->value) . '"'
                . ($filterStatus === $status->value ? ' selected' : '') . '>'
                . self::userStatusLabel($status->value) . '</option>';
        }
        $groupFilterOptions = '<option value="">Tüm gruplar</option>';
        foreach ($groups as $group) {
            $id = (string) $group['group_id'];
            $groupFilterOptions .= '<option value="' . self::e($id) . '"'
                . ($groupFilter === $id ? ' selected' : '') . '>' . self::e((string) $group['name']) . '</option>';
        }
        $roleFilterOptions = '<option value="">Tüm roller</option>';
        foreach ($roles as $role) {
            $id = (string) $role['role_id'];
            $roleFilterOptions .= '<option value="' . self::e($id) . '"'
                . ($roleFilter === $id ? ' selected' : '') . '>' . self::e((string) $role['name']) . '</option>';
        }

        return '<div class="ac-users-shell"><section class="ac-panel ac-users-directory"><div class="ac-heading"><div><h2>Kullanıcı dizini</h2>'
            . '<p class="ac-muted">Üyeyi bul, hesap ayrıntılarını incele ve grup, rol ya da hesap durumunu yönet.</p></div>'
            . '<span class="ac-count">' . $total . '</span></div>'
            . '<form class="ac-filter ac-users-toolbar" method="get" action="' . $directoryAction . '">'
            . '<label>Kullanıcı, e-posta veya kimlik ara<input name="q" maxlength="80" value="' . self::e($query) . '" placeholder="Kullanıcı adı, e-posta veya kullanıcı ID"></label>'
            . '<label>Hesap durumu<select name="status">' . $statusFilterOptions . '</select></label>'
            . '<label>Grup<select name="group">' . $groupFilterOptions . '</select></label>'
            . '<label>Rol<select name="role">' . $roleFilterOptions . '</select></label>'
            . '<label>Sayfa başına<select name="per_page">'
            . '<option value="25"' . ($perPage === 25 ? ' selected' : '') . '>25 kullanıcı</option>'
            . '<option value="50"' . ($perPage === 50 ? ' selected' : '') . '>50 kullanıcı</option>'
            . '<option value="100"' . ($perPage === 100 ? ' selected' : '') . '>100 kullanıcı</option>'
            . '</select></label><button class="ac-btn" type="submit">Filtrele</button>'
            . (($query !== '' || $filterStatus !== 'all' || $groupFilter !== '' || $roleFilter !== '' || $perPage !== 50)
                ? '<a class="ac-btn" href="' . $directoryAction . '">Sıfırla</a>' : '')
            . '</form><div class="ac-user-result-summary">' . $searchSummary . '</div>'
            . '<div class="ac-table-wrap"><table class="ac-table ac-user-table"><thead><tr><th>Kullanıcı</th><th>E-posta</th><th>Grup ve roller</th><th>Durum</th><th>Yerel ayar</th><th>Hesap zamanı</th></tr></thead><tbody>'
            . ($table !== '' ? $table : '<tr><td colspan="6">Kullanıcı bulunamadı.</td></tr>')
            . '</tbody></table></div>' . $pagination . '</section>'
            . '<section class="ac-users-selected">' . $detail . '</section></div>';
    }

    private static function userFact(string $label, string $value): string
    {
        return '<div class="ac-user-fact"><span>' . self::e($label) . '</span><strong>' . self::e($value) . '</strong></div>';
    }

    private static function userAccessFact(string $label, string $value): string
    {
        return '<div class="ac-user-access-fact"><span>' . self::e($label) . '</span><strong>' . self::e($value) . '</strong></div>';
    }

    private static function userStatusLabel(string $status): string
    {
        return match ($status) {
            'active' => 'Etkin',
            'pending_email' => 'E-posta onayı bekliyor',
            'pending_approval' => 'Onay bekliyor',
            'suspended' => 'Askıya alındı',
            'banned' => 'Yasaklandı',
            'deactivated' => 'Devre dışı',
            'deletion_pending' => 'Silme bekliyor',
            default => self::e($status),
        };
    }

    private static function roleKindLabel(string $kind): string
    {
        return match ($kind) {
            'custom' => 'Özel rol',
            'staff' => 'Yetkili rolü',
            'system' => 'Sistem rolü',
            default => self::e($kind),
        };
    }

    private static function roleKindOptions(string $selected): string
    {
        $options = '';
        foreach (['custom' => 'Özel rol', 'staff' => 'Yetkili rolü', 'system' => 'Sistem rolü'] as $value => $label) {
            $options .= '<option value="' . self::e($value) . '"'
                . ($selected === $value ? ' selected' : '') . '>' . self::e($label) . '</option>';
        }

        return $options;
    }

    /** @param array{label:string,key:string,description:string,scope:string,permissions:array<string,string>,node_permissions:array<string,string>} $definition */
    private static function rolePreset(string $template, array $definition): string
    {
        $permissions = htmlspecialchars(
            json_encode($definition['permissions'], JSON_THROW_ON_ERROR),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
        );
        $nodePermissions = htmlspecialchars(
            json_encode($definition['node_permissions'], JSON_THROW_ON_ERROR),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
        );
        return '<article class="ac-role-preset"><span class="ac-role-preset-scope">' . self::e($definition['scope']) . '</span>'
            . '<h3>' . self::e($definition['label']) . '</h3><p>' . self::e($definition['description']) . '</p>'
            . '<button class="ac-btn ac-btn-secondary" type="button" data-role-template="' . self::e($template)
            . '" data-role-key="' . self::e($definition['key']) . '" data-role-name="' . self::e($definition['label'])
            . '" data-role-permissions="' . $permissions
            . '" data-role-node-permissions="' . $nodePermissions
            . '" data-role-kind="staff">Bu rolle başla</button></article>';
    }

    /** @param array<string,mixed> $snapshot */
    private static function access(array $snapshot, BasePath $basePath, string $csrf): string
    {
        $action = self::e($basePath->prepend('/admin/access'));
        $query = trim((string) ($snapshot['ux_query'] ?? ''));
        $selectedAnalyzeUser = (string) ($snapshot['analyze_user_id'] ?? '');
        $selectedPermission = (string) ($snapshot['permission_key'] ?? '');
        $selectedNode = (string) ($snapshot['node_id'] ?? '');

        $groups = '';
        $filteredGroups = 0;
        foreach ($snapshot['groups'] as $group) {
            if (!self::matches($query, [
                (string) $group['name'],
                (string) $group['group_key'],
                (bool) $group['is_system'] ? 'system' : 'custom',
            ])) {
                continue;
            }
            $filteredGroups++;
            $groupUrl = $basePath->prepend('/admin/access?group=' . rawurlencode((string) $group['group_id'])
                . ($query !== '' ? '&q=' . rawurlencode($query) : ''));
            $groups .= '<tr id="group-' . self::e((string) $group['group_id']) . '"><td><a href="' . self::e($groupUrl) . '"><strong>'
                . self::e((string) $group['name']) . '</strong></a></td><td><code>' . self::e((string) $group['group_key'])
                . '</code></td><td><span class="ac-badge">' . ((bool) $group['is_system'] ? 'Sistem' : 'Özel') . '</span></td><td>'
                . (int) $group['primary_members'] . '</td><td>' . (int) $group['secondary_members'] . '</td></tr>';
        }

        $selectedGroup = $snapshot['selected_group'] ?? null;
        $groupEditor = '';
        $groupRulesEditor = '';
        if (is_array($selectedGroup)) {
            $groupRulesEditor = self::permissionRulesEditor($snapshot, $action, $csrf, 'group', (string) $selectedGroup['group_id']);
            $groupEditor = '<section class="ac-panel ac-access-editor"><div class="ac-heading"><div><span class="ac-muted">Seçili grup</span><h2>'
                . self::e((string) $selectedGroup['name']) . '</h2><p><code>' . self::e((string) $selectedGroup['group_key'])
                . '</code></p></div><span class="ac-badge">' . ((bool) $selectedGroup['is_system'] ? 'Sistem' : 'Özel') . '</span></div>'
                . '<div class="ac-access-facts">'
                . self::userAccessFact('Birincil üyeler', (string) (int) $selectedGroup['primary_members'])
                . self::userAccessFact('Ek grup üyeleri', (string) (int) $selectedGroup['secondary_members'])
                . self::userAccessFact('Sıralama', (string) (int) $selectedGroup['sort_order'])
                . '</div><form class="ac-form" method="post" action="' . $action . '">'
                . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '"><input type="hidden" name="action" value="save_group">'
                . '<input type="hidden" name="group_id" value="' . self::e((string) $selectedGroup['group_id']) . '">'
                . '<div class="ac-row"><label>Grup kodu<input name="group_key" maxlength="64" value="' . self::e((string) $selectedGroup['group_key']) . '"></label>'
                . '<label>Ad<input name="name" maxlength="100" value="' . self::e((string) $selectedGroup['name']) . '"></label>'
                . '<label>Sıralama<input name="sort_order" type="number" min="0" max="65535" value="' . (int) $selectedGroup['sort_order'] . '"></label></div>'
                . ((bool) $selectedGroup['is_system'] ? '<p class="ac-muted">Sistem grubunun anahtarı backend tarafından değiştirilemez tutulur.</p>' : '')
                . '<button class="ac-btn" type="submit">Grubu kaydet</button></form></section>';
        }

        $roles = '';
        $filteredRoles = 0;
        foreach ($snapshot['roles'] as $role) {
            if (!self::matches($query, [(string) $role['name'], (string) $role['role_key'], (string) $role['kind']])) {
                continue;
            }
            $filteredRoles++;
            $url = $basePath->prepend('/admin/access?role=' . rawurlencode((string) $role['role_id'])
                . ($query !== '' ? '&q=' . rawurlencode($query) : ''));
            $roles .= '<tr><td><a href="' . self::e($url) . '"><strong>' . self::e((string) $role['name'])
                . '</strong></a></td><td><code>' . self::e((string) $role['role_key']) . '</code></td><td><span class="ac-badge">'
                . self::roleKindLabel((string) $role['kind']) . '</span></td><td>' . (int) $role['priority']
                . '</td><td>' . (int) $role['direct_members'] . '</td></tr>';
        }

        $roleEditor = '<div class="ac-user-empty"><strong>Rol seçilmedi.</strong><span>Bir rol seçerek yapılandırma ve banner görünümünü düzenle.</span></div>';
        $selectedRole = $snapshot['selected_role'];
        if (is_array($selectedRole)) {
            $roleRulesEditor = self::permissionRulesEditor($snapshot, $action, $csrf, 'role', (string) $selectedRole['role_id']);
            $appearance = $snapshot['selected_appearance'];
            if (!$appearance instanceof RoleAppearance) {
                $appearance = new RoleAppearance(EntityId::fromString((string) $selectedRole['role_id']));
            }
            $roleEditor = '<div class="ac-access-role-grid"><section class="ac-panel ac-access-editor"><div class="ac-heading"><div><span class="ac-muted">Seçili rol</span><h2>'
                . self::e((string) $selectedRole['name']) . '</h2><p><code>' . self::e((string) $selectedRole['role_key'])
                . '</code></p></div><span class="ac-badge">' . self::roleKindLabel((string) $selectedRole['kind']) . '</span></div>'
                . '<div class="ac-access-facts">'
                . self::userAccessFact('Görünüm önceliği', (string) (int) $selectedRole['priority'])
                . self::userAccessFact('Atanan üyeler', (string) (int) $selectedRole['direct_members'])
                . self::userAccessFact('Sistem rolü', (bool) $selectedRole['is_protected'] ? 'Evet' : 'Hayır')
                . '</div>'
                . ((bool) $selectedRole['is_protected']
                    ? '<p class="ac-role-permission-hint"><strong>Korumalı tam yönetici rolü.</strong> Bu rol temel yönetim izinlerini korur. Sınırlı ekip yetkileri için ayrı bir yetkili rolü oluşturup izinlerini o rolde düzenle.</p>'
                    : '<p class="ac-role-permission-hint">Bu rolün türü tek başına yönetim paneli erişimi vermez. Panel için <code>acp.access</code>, erişilecek her bölüm için ilgili izni ayrıca ver. Tema yönetimi <code>appearance.theme.manage</code> iznini gerektirir.</p>')
                . '<form class="ac-form" method="post" action="' . $action . '">'
                . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '"><input type="hidden" name="action" value="save_role">'
                . '<input type="hidden" name="role_id" value="' . self::e((string) $selectedRole['role_id']) . '">'
                . '<label>Rol anahtarı<input name="role_key" value="' . self::e((string) $selectedRole['role_key']) . '" maxlength="64"></label>'
                . '<label>Rol adı<input name="name" value="' . self::e((string) $selectedRole['name']) . '" maxlength="100"></label>'
                . '<div class="ac-row"><label>Rol türü<select name="kind">' . self::roleKindOptions((string) $selectedRole['kind']) . '</select></label>'
                . '<label>Görünüm önceliği<input type="number" name="priority" min="0" max="65535" value="' . (int) $selectedRole['priority'] . '"></label></div>'
                . '<button class="ac-btn" type="submit">Rolü kaydet</button></form></section>'
                . '<section class="ac-panel ac-access-editor"><div class="ac-heading"><div><h2>Banner ve görünüm</h2>'
                . '<p class="ac-muted">Profil üstünde gösterilecek rol bannerını düzenle; önizleme değişikliklerinle anında güncellenir.</p></div></div><form class="ac-form ac-role-appearance-form" method="post" enctype="multipart/form-data" action="' . $action . '">'
                . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '"><input type="hidden" name="action" value="save_appearance">'
                . '<input type="hidden" name="role_id" value="' . self::e((string) $selectedRole['role_id']) . '">'
                . '<input type="hidden" name="existing_custom_icon" value="' . self::e($appearance->customIcon() !== null && self::isRoleIconImage($appearance->customIcon()) ? $appearance->customIcon() : '') . '">'
                . '<div class="ac-row"><label>Metin rengi<input name="text_color" placeholder="#FFFFFF" value="' . self::e($appearance->textColor()?->value() ?? '') . '"></label>'
                . '<label>Banner rengi<input name="banner_color" placeholder="#4F46E5" value="' . self::e($appearance->bannerColor()?->value() ?? '') . '"></label></div>'
                . '<div class="ac-row"><label>Degrade başlangıcı<input name="gradient_from" value="' . self::e($appearance->gradientFrom()?->value() ?? '') . '"></label>'
                . '<label>Degrade bitişi<input name="gradient_to" value="' . self::e($appearance->gradientTo()?->value() ?? '') . '"></label>'
                . '<label>Degrade açısı<input type="number" name="gradient_angle" min="0" max="360" value="' . $appearance->gradientAngle() . '"></label></div>'
                . '<label>Banner alt yazısı<input name="banner_text" maxlength="64" value="' . self::e($appearance->bannerText() ?? '') . '"></label>'
                . '<div class="ac-row"><label>Hazır ikon<select name="icon"><option value="">Yok</option>' . self::options(['shield'=>'Kalkan','star'=>'Yıldız','crown'=>'Taç','hammer'=>'Çekiç','check'=>'Onay','diamond'=>'Elmas'], $appearance->icon()?->value ?? '') . '</select></label>'
                . '<label>Özel emoji<input name="custom_icon" maxlength="255" value="' . self::e($appearance->customIcon() !== null && !self::isRoleIconImage($appearance->customIcon()) ? $appearance->customIcon() : '') . '" placeholder="Örn. 🛡️" aria-describedby="role-custom-icon-help">'
                . '<small id="role-custom-icon-help" class="ac-muted">Emoji yazabilir veya altından küçük bir PNG, JPEG ya da WebP görseli seçebilirsin.</small></label>'
                . '<label>İkon görseli<input type="file" name="role_icon_image" accept="image/png,image/jpeg,image/webp"><small class="ac-muted">En fazla 1 MB; görsel boyutu 1024 × 1024 pikseli aşamaz. Yeni görsel varsa emoji yerine kullanılır.</small></label>'
                . '<label>Desen<select name="pattern">' . self::options(['none'=>'Yok','stripes'=>'Çizgiler','dots'=>'Noktalar','grid'=>'Izgara','diagonal'=>'Çapraz'], $appearance->pattern()->value) . '</select></label>'
                . '<label>Animasyon<select name="animation">' . self::options(['none'=>'Yok','pulse'=>'Nabız','glow'=>'Parıltı','shimmer'=>'Işık geçişi','rainbow'=>'Renk geçişi'], $appearance->animation()->value) . '</select></label></div>'
                . '<div class="ac-checks">' . self::check('clear_custom_icon','Özel ikonu kaldır ve hazır ikona dön',false) . '</div>'
                . '<div class="ac-checks">' . self::check('show_mobile','Mobilde göster', $appearance->showMobile())
                . self::check('show_profile','Profillerde göster', $appearance->showProfile())
                . self::check('show_posts','Mesajlarda göster', $appearance->showPosts()) . '</div>'
                . '<button class="ac-btn" type="submit">Görünümü kaydet</button></form>'
                . self::roleAppearancePreview((string) $selectedRole['name'], $appearance, $basePath)
                . '</section></div>' . $roleRulesEditor;
        }

        $analysis = $snapshot['analysis'];
        $analysisHtml = '<div class="ac-user-empty"><strong>Analiz bekleniyor.</strong><span>Kullanıcı ve izin seçerek izin verildi/engellendi sonucunun hangi katmandan geldiğini incele.</span></div>';
        if ($analysis instanceof PermissionAnalysis) {
            $layers = '';
            foreach ($analysis->layers() as $layer) {
                $steps = '';
                foreach ($layer->steps() as $step) {
                    $steps .= '<li>' . self::e($step->explanation()) . '</li>';
                }
                $layers .= '<div class="ac-analysis-layer"><strong>' . self::e($layer->label()) . ' · '
                    . self::e($layer->state()->value) . '</strong><p>' . self::e($layer->explanation()) . '</p>'
                    . ($steps === '' ? '' : '<ul>' . $steps . '</ul>') . '</div>';
            }
            $analysisHtml = '<div class="ac-permission-result" data-result="' . ($analysis->isAllowed() ? 'allow' : 'deny') . '"><strong>'
                . ($analysis->isAllowed() ? 'ALLOW' : 'DENY') . ' · ' . self::e($analysis->permissionKey()->value())
                . '</strong><p>' . self::e($analysis->summary()) . '</p></div><div class="ac-stack">' . $layers . '</div>';
        }

        $userOptions = '';
        foreach ($snapshot['users'] ?? [] as $user) {
            $id = (string) $user['user_id'];
            $userOptions .= '<option value="' . self::e($id) . '"' . ($selectedAnalyzeUser === $id ? ' selected' : '') . '>'
                . self::e((string) $user['username']) . '</option>';
        }
        $permissionOptions = self::permissionAnalyzerOptions($snapshot['permissions'], $selectedPermission);
        $nodeOptions = '<option value="">Tüm forum alanları</option>';
        foreach ($snapshot['nodes'] as $node) {
            $id = (string) $node['node_id'];
            $nodeOptions .= '<option value="' . self::e($id) . '"' . ($selectedNode === $id ? ' selected' : '') . '>'
                . self::e((string) $node['title']) . ' · ' . self::e((string) $node['node_type']) . '</option>';
        }

        $filter = '<form class="ac-filter ac-access-filter" method="get" action="' . $action . '"><label>Grup veya rol ara<input name="q" maxlength="80" value="'
            . self::e($query) . '" placeholder="Ad, kod veya rol türü"></label><button class="ac-btn" type="submit">Filtrele</button>'
            . ($query !== '' ? '<a class="ac-btn" href="' . $action . '">Filtreyi sıfırla</a>' : '') . '</form>';

        $overview = '<section class="ac-access-overview" aria-label="Erişim özeti">'
            . self::accessStat('Gruplar', count($snapshot['groups']), 'Kayıtlı üye grupları')
            . self::accessStat('Roller', count($snapshot['roles']), 'Yetkili, özel ve sistem rolleri')
            . self::accessStat('İzinler', count($snapshot['permissions']), 'İncelenebilir erişim izinleri')
            . self::accessStat('Forum alanları', count($snapshot['nodes']), 'İzin denetiminde seçilebilir alanlar')
            . '</section>';

        $create = '<div class="ac-role-starters"><div><strong>Profil rolleri</strong><span>Emektar, Premium, MinePass ve Onaylı Satıcı bannerlarını kullanabilir; yeni rol oluşturup kullanıcı yönetiminden atayabilirsin.</span></div>'
            . '<div class="ac-role-starter-actions"><a class="ac-btn ac-btn-secondary" href="#create-role">Yeni rol oluştur</a>'
            . '<a class="ac-btn" href="' . self::e($basePath->prepend('/admin/users')) . '">Kullanıcıya rol ata</a></div></div>'
            . '<section class="ac-role-presets" aria-labelledby="ac-role-presets-title"><div class="ac-heading"><div><h2 id="ac-role-presets-title">Ekip rolü başlangıçları</h2>'
            . '<p class="ac-muted">Bir başlangıç seç; rol bilgileri ve izin önerileri forma gelir. İzinleri kaydetmeden önce düzenleyebilirsin; yalnızca kendi sahip olduğun izinleri verebilirsin.</p></div></div>'
            . '<div class="ac-role-presets-grid">'
            . implode('', array_map(
                static fn (string $template, array $definition): string => self::rolePreset($template, $definition),
                array_keys(AdminRoleStarterCatalog::all()),
                array_values(AdminRoleStarterCatalog::all()),
            ))
            . '</div></section>'
            . '<div class="ac-access-create-grid"><details class="ac-panel ac-access-create"><summary>Yeni grup oluştur</summary>'
            . '<form class="ac-form" method="post" action="' . $action . '"><input type="hidden" name="_csrf" value="' . self::e($csrf) . '"><input type="hidden" name="action" value="save_group">'
            . '<label>Grup anahtarı<input name="group_key" maxlength="64" required></label><label>Görünen ad<input name="name" maxlength="100" required></label>'
            . '<label>Sıralama<input name="sort_order" type="number" min="0" max="65535" value="100"></label><button class="ac-btn" type="submit">Grup oluştur</button></form></details>'
            . '<details id="create-role" class="ac-panel ac-access-create" open><summary>Yeni rol oluştur</summary><form class="ac-form" method="post" action="' . $action . '">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '"><input type="hidden" name="action" value="save_role">'
            . '<label>Rol anahtarı<input id="ac-role-key" name="role_key" maxlength="64" required></label><label>Rol adı<input id="ac-role-name" name="name" maxlength="100" required></label>'
            . '<div class="ac-row"><label>Rol türü<select id="ac-role-kind" name="kind"><option value="custom">Özel rol</option><option value="staff">Yetkili rolü</option></select></label>'
            . '<label>Görünüm önceliği<input name="priority" type="number" min="0" max="65535" value="100"></label></div>'
            . '<input type="hidden" name="role_template" value="" data-role-template-input>'
            . '<fieldset class="ac-role-starter-rules" data-role-starter-rules hidden><legend>Başlangıç izinleri</legend>'
            . '<p>Bu izinler rol oluşturulurken kaydedilir. “Kalıtsın” seçeneği rol için ayrı bir kural oluşturmaz.</p>'
            . '<div data-role-starter-rules-list></div><span data-role-starter-rules-status aria-live="polite"></span></fieldset>'
            . '<fieldset class="ac-role-starter-rules" data-role-starter-node-rules hidden><legend>Forum izinleri</legend>'
            . '<p>Yetkiler yalnızca seçtiğin forumda geçerli olur. Moderatör ve forum destek rolü ACP erişimi almaz.</p>'
            . '<label>Yetki uygulanacak forum<select name="starter_node_id" data-role-starter-node-id><option value="">Forum seç</option>'
            . implode('', array_map(static function (array $node): string {
                if (($node['node_type'] ?? '') !== 'forum') {
                    return '';
                }
                return '<option value="' . self::e((string) $node['node_id']) . '">' . self::e((string) $node['title']) . '</option>';
            }, is_array($snapshot['nodes'] ?? null) ? $snapshot['nodes'] : []))
            . '</select></label><div data-role-starter-node-rules-list></div></fieldset>'
            . '<p class="ac-role-permission-hint">Başlangıç seçmeden oluşturulan rol erişim izni almaz. Tema ve şablon yönetimi için <code>appearance.theme.manage</code> ayrıca verilmelidir.</p>'
            . '<button class="ac-btn" type="submit">Rol oluştur</button></form></details></div>';

        $directories = '<div class="ac-access-directory-grid"><section class="ac-panel"><div class="ac-heading"><div><h2>Gruplar</h2>'
            . '<p class="ac-muted">Üyelerin birincil ve ek grup üyelik sayılarını gösterir.</p></div><span class="ac-count">'
            . $filteredGroups . '</span></div><div class="ac-table-wrap"><table class="ac-table ac-access-table"><thead><tr><th>Ad</th><th>Kod</th><th>Tür</th><th>Birincil</th><th>Ek</th></tr></thead><tbody>'
            . ($groups !== '' ? $groups : '<tr><td colspan="5">Filtreyle eşleşen grup yok.</td></tr>') . '</tbody></table></div></section>'
            . '<section class="ac-panel"><div class="ac-heading"><div><h2>Roller</h2><p class="ac-muted">Priority ve direct member sayıları gerçek role assignment verisidir.</p></div>'
            . '<span class="ac-count">' . $filteredRoles . '</span></div><div class="ac-table-wrap"><table class="ac-table ac-access-table"><thead><tr><th>Ad</th><th>Kod</th><th>Tür</th><th>Öncelik</th><th>Üye</th></tr></thead><tbody>'
            . ($roles !== '' ? $roles : '<tr><td colspan="5">Filtreyle eşleşen rol yok.</td></tr>') . '</tbody></table></div></section></div>';

        $analyzer = '<section class="ac-panel ac-permission-analyzer"><div class="ac-heading"><div><h2>İzin denetleyici</h2>'
            . '<p class="ac-muted">Sitenin kullandığı gerçek izin katmanlarını inceler; yeni bir kural oluşturmaz.</p></div></div>'
            . '<form class="ac-form" method="get" action="' . $action . '"><div class="ac-row">'
            . '<label>Kullanıcı<select name="analyze_user" required><option value="">Seç</option>' . $userOptions . '</select></label>'
            . '<label>İzin<select name="permission" required><option value="">Seç</option>' . $permissionOptions . '</select></label>'
            . '<label>Forum alanı<select name="node">' . $nodeOptions . '</select></label></div><button class="ac-btn" type="submit">Denetle</button></form>'
            . $analysisHtml . '</section>';

        $nodeRulesEditor = '';
        $scopeSubjectType = is_array($selectedGroup) ? 'group' : (is_array($selectedRole ?? null) ? 'role' : null);
        $scopeSubjectId = is_array($selectedGroup)
            ? (string) $selectedGroup['group_id']
            : (is_array($selectedRole ?? null) ? (string) $selectedRole['role_id'] : '');
        if ($scopeSubjectType !== null && $scopeSubjectId !== '') {
            $scopeNodeId = (string) ($snapshot['scope_node_id'] ?? '');
            $scopeNodeOptions = '<option value="">Forum alanı seç</option>';
            $scopeNodeTitle = '';
            foreach ($snapshot['nodes'] ?? [] as $node) {
                if (($node['node_type'] ?? '') !== 'forum') {
                    continue;
                }
                $id = (string) ($node['node_id'] ?? '');
                if ($id === '') {
                    continue;
                }
                $label = (string) ($node['title'] ?? $id);
                $scopeNodeOptions .= '<option value="' . self::e($id) . '"'
                    . ($scopeNodeId === $id ? ' selected' : '') . '>' . self::e($label) . '</option>';
                if ($scopeNodeId === $id) {
                    $scopeNodeTitle = $label;
                }
            }
            $nodeRulesEditor = '<section class="ac-panel ac-node-permission-panel"><div class="ac-heading"><div><h2>Forum bazlı izinler</h2>'
                . '<p class="ac-muted">' . ($scopeSubjectType === 'role' ? 'Seçili rol' : 'Seçili grup')
                . ' için yalnızca seçtiğin forumda geçerli kurallar belirle. Kategoriler, sayfalar ve bağlantılar forum izni kapsamına girmez; diğer forumlara erişim etkilenmez.</p></div></div>'
                . '<form class="ac-node-permission-picker" method="get" action="' . $action . '">'
                . '<input type="hidden" name="' . $scopeSubjectType . '" value="' . self::e($scopeSubjectId) . '">'
                . '<label>Forum alanı<select name="scope_node" required>' . $scopeNodeOptions . '</select></label>'
                . '<button class="ac-btn" type="submit">Forum izinlerini aç</button></form></section>';
            if ($scopeNodeId !== '' && $scopeNodeTitle !== '') {
                $nodeRulesEditor .= self::permissionRulesEditor(
                    $snapshot,
                    $action,
                    $csrf,
                    $scopeSubjectType,
                    $scopeSubjectId,
                    $scopeNodeId,
                    $scopeNodeTitle,
                );
            }
        }

        return '<div class="ac-access-shell"><section class="ac-panel"><div class="ac-heading"><div><h2>Gruplar ve erişim</h2>'
            . '<p class="ac-muted">Grupları, profil bannerlarını ve izinleri düzenle. Rol atamasını Kullanıcı Yönetimi sayfasından yap.</p></div></div>'
            . $filter . '</section>' . $overview . $create . $directories . $groupEditor . $groupRulesEditor
            . '<section class="ac-access-role-section">' . $roleEditor . '</section>' . $nodeRulesEditor . $analyzer . '</div>';
    }

    /** @param array<string,mixed> $snapshot */
    private static function permissionRulesEditor(
        array $snapshot,
        string $action,
        string $csrf,
        string $subjectType,
        string $subjectId,
        ?string $scopeNodeId = null,
        string $scopeNodeTitle = '',
    ): string {
        if (!($snapshot['can_manage_permission_rules'] ?? false)) {
            return '<section class="ac-panel ac-access-editor"><h2>İzinler</h2><p class="ac-muted">İzin atamalarını yalnızca bu yetkiye sahip yönetici düzenleyebilir.</p></section>';
        }

        $ruleKey = $scopeNodeId === null ? 'selected_rules' : 'selected_node_rules';
        $rules = is_array($snapshot[$ruleKey] ?? null) ? $snapshot[$ruleKey] : [];
        $rowsByCategory = [];
        $count = 0;
        foreach ($snapshot['permissions'] ?? [] as $permission) {
            $key = (string) ($permission['permission_key'] ?? '');
            if ($key === '') {
                continue;
            }
            if ($scopeNodeId !== null && !str_starts_with($key, 'forum.')) {
                continue;
            }
            $description = (string) ($permission['description'] ?? '');
            $description = match ($key) {
                'forum.view' => 'Bu forumun konu ve mesajlarını görüntüler.',
                'forum.thread.create' => 'Bu forumda yeni konu açar.',
                'forum.post.create' => 'Bu forumdaki konulara yanıt verir.',
                'forum.thread.lock' => 'Bu forumdaki konuları kilitler veya yeniden açar.',
                'forum.thread.sticky' => 'Bu forumdaki konuları sabitler veya sabitlemeyi kaldırır.',
                'forum.thread.feature' => 'Bu forumdaki konuları öne çıkarır veya öne çıkarmayı kaldırır.',
                'forum.thread.moderate' => 'Bu forumdaki konu onaylarını yönetir.',
                'forum.thread.move' => 'Konuları bu forumdan veya bu foruma taşır.',
                'forum.thread.copy' => 'Konuları bu foruma kopyalar.',
                'forum.thread.merge' => 'Bu forumdaki konuları birleştirir.',
                'forum.thread.split' => 'Konuları bu forumda ayırır.',
                'forum.thread.delete' => 'Bu forumdaki konuları siler.',
                'forum.thread.restore' => 'Bu forumdaki silinmiş konuları geri yükler.',
                'forum.moderation.bulk' => 'Bu forumda izin verilen işlemleri toplu uygular.',
                'forum.post.edit_own' => 'Bu forumdaki kendi mesajlarını düzenler.',
                'forum.post.edit_any' => 'Bu forumdaki tüm mesajları düzenler.',
                'forum.post.delete_own' => 'Bu forumdaki kendi mesajlarını siler.',
                'forum.post.delete_any' => 'Bu forumdaki tüm mesajları siler.',
                'forum.post.restore' => 'Bu forumdaki silinmiş mesajları geri yükler.',
                'forum.post.moderate' => 'Bu forumdaki mesajları onaylar veya reddeder.',
                'forum.content.daily_limit' => 'Bu forumda günlük içerik oluşturma sınırını belirler.',
                'acp.access' => 'Yönetim paneline giriş kapısıdır. Her yönetim bölümü ayrıca kendi iznini ister.',
                'acp.permissions.manage' => 'Grup ve rol izinlerini atar. Yalnızca bu izne sahip olduğun yetkileri verebilirsin.',
                'appearance.theme.manage' => 'Tema, şablon ve dil ayarlarını yönetir. Bu izin genel görünüm izninden ayrıdır.',
                'acp.users.manage' => 'Hesapları yönetir ve üyelere mevcut grup/rolleri atar; grup izinlerini düzenlemez.',
                'acp.forums.manage' => 'Forum yapısı ve forum ayarlarını yönetir.',
                'acp.content.view' => 'Yönetim panelindeki içerik özetini görüntüler.',
                'acp.moderation.view' => 'Yönetim panelindeki moderasyon özetini görüntüler; moderasyon işlemleri forum çalışma alanında yapılır.',
                'acp.navigation.manage' => 'Ana site gezinme bağlantılarını yönetir.',
                'moderation.access' => 'Forum içindeki moderasyon çalışma alanını açar; yönetim paneli erişimi vermez.',
                'moderation.manage' => 'Forum içi onay ve moderasyon işlemlerini yapar; ACP erişimi vermez.',
                'moderation.warning.issue' => 'Konu veya üye içinden tanımlı uyarıları uygular.',
                'moderation.warning.manage' => 'Uyarı türlerini ve puan/süre varsayılanlarını düzenler.',
                'moderation.discipline.view' => 'Üyelere ait uyarı, kısıtlama ve yasaklama kayıtlarını görüntüler.',
                'moderation.restriction.manage' => 'Üyelerin mesaj ve içerik kısıtlamalarını uygular.',
                'moderation.ban.manage' => 'Geçici veya kalıcı uzaklaştırma uygular.',
                'moderation.discipline.revoke' => 'Yürürlükteki uyarı ve kısıtlama işlemlerini geri alır.',
                'support.ticket.view_all' => 'Tüm kullanıcıların destek taleplerini görüntüler; tek başına yönetim paneli açmaz.',
                'support.forum.access' => 'Üst menüde normal forumlara giden Destek · Forum bağlantısını gösterir. Hangi forumu görebileceği ve yanıtlayabileceği forum alanı izinleriyle belirlenir; ACP veya destek talebi erişimi vermez.',
                'support.ticket.management_team' => 'Yalnızca yönetim ekibinin destek talebi kuyruğuna erişimini açar. Forum içi destek konularının izni ayrıdır; bu izin tek başına ACP erişimi vermez.',
                'support.ticket.manage' => 'Destek talebinin durumunu ve yönetim işlemlerini değiştirir.',
                'support.ticket.reply_all' => 'Kullanıcıların destek taleplerine herkese açık yanıt verir.',
                'support.ticket.internal_note' => 'Destek talebine yalnızca yetkililerin görebildiği iç not ekler.',
                'support.ticket.assign' => 'Destek taleplerini yönetim ekibi üyelerine atar veya atamayı kaldırır.',
                'support.ticket.escalate' => 'Destek talebini daha üst incelemeye taşır.',
                'support.ticket.merge' => 'Aynı kullanıcıya ait uygun destek taleplerini birleştirir.',
                'support.ticket.split' => 'Herkese açık bir destek mesajını yeni talebe ayırır.',
                'support.report.view' => 'Destek kuyruğu, yanıt süreleri ve kategori raporlarını görüntüler.',
                default => $description,
            };
            ++$count;
            $category = self::permissionCategory($key);
            $rule = is_array($rules[$key] ?? null) ? $rules[$key] : [];
            $effect = (string) ($rule['effect'] ?? 'inherit');
            if (!in_array($effect, ['allow', 'deny', 'inherit'], true)) {
                $effect = 'inherit';
            }
            $numeric = (string) ($permission['value_type'] ?? '') === 'numeric';
            $limit = $rule['numeric_limit'] ?? '';
            $selectName = 'permission_rules[' . self::e($key) . '][effect]';
            $rowsByCategory[$category]['rows'] = ($rowsByCategory[$category]['rows'] ?? '')
                . '<tr data-permission-row><th scope="row"><code>' . self::e($key) . '</code><small>' . self::e($description) . '</small></th><td>'
                . '<select name="' . $selectName . '"><option value="inherit"' . ($effect === 'inherit' ? ' selected' : '') . '>Devral</option>'
                . '<option value="allow"' . ($effect === 'allow' ? ' selected' : '') . '>İzin ver</option>'
                . '<option value="deny"' . ($effect === 'deny' ? ' selected' : '') . '>Reddet</option></select></td><td>'
                . ($numeric
                    ? '<input type="number" name="permission_rules[' . self::e($key) . '][numeric_limit]" min="0" max="2147483647" value="' . self::e((string) ($scopeNodeId !== null && $limit === '' ? 0 : $limit)) . '" aria-label="' . self::e($key) . ' sayısal sınır">'
                    : '<span class="ac-muted">—</span>')
                . '</td></tr>';
            $rowsByCategory[$category]['count'] = ($rowsByCategory[$category]['count'] ?? 0) + 1;
        }

        $categoryOrder = [
            'Yönetim paneli',
            'Üyeler ve erişim',
            'Forum ve içerik',
            'Moderasyon ve denetim',
            'Destek ve hata bildirimleri',
            'Görünüm ve gezinme',
            'Ticaret ve kazanç',
            'İstatistikler',
            'Sistem ve modüller',
            'Topluluk özellikleri',
            'Diğer izinler',
        ];
        $groupsHtml = '';
        foreach ($categoryOrder as $index => $category) {
            if (!isset($rowsByCategory[$category])) {
                continue;
            }
            $categoryRows = $rowsByCategory[$category]['rows'];
            $categoryCount = (int) $rowsByCategory[$category]['count'];
            $groupsHtml .= '<details class="ac-permission-group"' . ($index === 0 ? ' open' : '') . '><summary>'
                . '<span>' . self::e($category) . '</span><span class="ac-permission-group-count">' . $categoryCount . ' izin</span></summary>'
                . '<div class="ac-table-wrap"><table class="ac-table"><thead><tr><th>İzin</th><th>Etki</th><th>Sayısal sınır</th></tr></thead><tbody>'
                . $categoryRows . '</tbody></table></div></details>';
        }

        $title = $scopeNodeId === null ? 'Grup ve rol izinleri' : 'Forum alanı izinleri · ' . $scopeNodeTitle;
        $description = $scopeNodeId === null
            ? 'Her yetkiliye yalnızca yapacağı işi ver. Panel erişimi, panel bölümleri ve forum içi ekip araçları birbirinden bağımsız izinlerdir.'
            : 'Bu kurallar yalnızca seçili forum alanında geçerlidir. Devral seçeneği, rol veya grubun genel kuralına döner.';
        $permissionModel = $scopeNodeId === null ? '<div class="ac-permission-model" aria-label="Yetki modeli">'
            . '<article><span>1</span><div><strong>Yönetim paneli</strong><p><code>acp.access</code> panel girişini açar. Bu izin tek başına hiçbir yönetim bölümünü açmaz.</p></div></article>'
            . '<article><span>2</span><div><strong>Yönetim bölümleri</strong><p>Kullanıcılar, forumlar, görünüm ve tema gibi her bölüm kendi iznini ister. Örneğin tema için <code>appearance.theme.manage</code> gerekir.</p></div></article>'
            . '<article><span>3</span><div><strong>Forum içi ekip araçları</strong><p>Moderatör ve içerik ekibi, kendilerine verilen forum izinleriyle çalışabilir; bu izinler tek başına yönetim paneline giriş sağlamaz.</p></div></article>'
            . '</div><p class="ac-permission-denial-note">İzinsiz yönetim bölümü menüde görünmez. Doğrudan bağlantı açılırsa “Yetkiniz yok” yanıtı verilir.</p>' : '';
        $saveAction = $scopeNodeId === null ? 'save_permission_rules' : 'save_node_permission_rules';
        return '<section class="ac-panel ac-access-editor ac-permission-rule-editor"><div class="ac-heading"><div><h2>' . self::e($title) . '</h2>'
            . '<p class="ac-muted">' . self::e($description) . '</p></div></div>'
            . $permissionModel
            . '<p class="ac-muted">Devral doğrudan kuralı kaldırır; izin ver yalnızca sende bulunan yetkiler için kullanılabilir. '
            . 'Kaydetme yalnızca aşağıdaki izinleri günceller (' . $count . ' izin).</p>'
            . '<form method="post" action="' . $action . '"><input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<input type="hidden" name="action" value="' . $saveAction . '">'
            . ($scopeNodeId === null ? '' : '<input type="hidden" name="node_id" value="' . self::e($scopeNodeId) . '">')
            . '<input type="hidden" name="subject_type" value="' . self::e($subjectType) . '">'
            . '<input type="hidden" name="subject_id" value="' . self::e($subjectId) . '">'
                . '<div class="ac-permission-filter"><label for="ac-permission-search">İzinlerde ara</label>'
                . '<input id="ac-permission-search" type="search" data-permission-search maxlength="100" placeholder="İzin adı veya açıklaması">'
                . '<span data-permission-search-status role="status" aria-live="polite">' . $count . ' izin</span></div>'
                . '<div class="ac-permission-groups">' . ($groupsHtml !== '' ? $groupsHtml : '<p class="ac-muted">Gösterilecek izin bulunmuyor.</p>') . '</div>'
                . '<p class="ac-permission-no-results" data-permission-no-results hidden>Bu aramayla eşleşen izin yok.</p>'
            . '<button class="ac-btn" type="submit"' . ($count === 0 ? ' disabled' : '') . '>İzinleri kaydet</button></form></section>';
    }

    private static function permissionCategory(string $key): string
    {
        return match (true) {
            str_starts_with($key, 'acp.') => 'Yönetim paneli',
            str_starts_with($key, 'user.'), str_starts_with($key, 'group.'), str_starts_with($key, 'role.'),
            str_starts_with($key, 'account.'), str_starts_with($key, 'profile.'), str_starts_with($key, 'privacy.') => 'Üyeler ve erişim',
            str_starts_with($key, 'forum.'), str_starts_with($key, 'content.'), str_starts_with($key, 'search.'),
            str_starts_with($key, 'faq.') => 'Forum ve içerik',
            str_starts_with($key, 'moderation.'), str_starts_with($key, 'audit.'), str_starts_with($key, 'report.') => 'Moderasyon ve denetim',
            str_starts_with($key, 'support.'), str_starts_with($key, 'bug.') => 'Destek ve hata bildirimleri',
            str_starts_with($key, 'appearance.'), str_starts_with($key, 'theme.'), str_starts_with($key, 'navigation.'),
            str_starts_with($key, 'layout.') => 'Görünüm ve gezinme',
            str_starts_with($key, 'marketplace.'), str_starts_with($key, 'payment.'), str_starts_with($key, 'subscription.'),
            str_starts_with($key, 'ads.'), str_starts_with($key, 'advertising.'), str_starts_with($key, 'reward.'),
            str_starts_with($key, 'referral.') => 'Ticaret ve kazanç',
            str_starts_with($key, 'analytics.') => 'İstatistikler',
            str_starts_with($key, 'system.'), str_starts_with($key, 'module.'), str_starts_with($key, 'integration.') => 'Sistem ve modüller',
            str_starts_with($key, 'trophy.'), str_starts_with($key, 'giveaway.'), str_starts_with($key, 'easteregg.'),
            str_starts_with($key, 'promotion.'), str_starts_with($key, 'social.') => 'Topluluk özellikleri',
            default => 'Diğer izinler',
        };
    }

    /** @param list<array{permission_key:string}> $permissions */
    private static function permissionAnalyzerOptions(array $permissions, string $selected): string
    {
        $optionsByCategory = [];
        foreach ($permissions as $permission) {
            $key = (string) ($permission['permission_key'] ?? '');
            if ($key === '') {
                continue;
            }
            $category = self::permissionCategory($key);
            $optionsByCategory[$category] = ($optionsByCategory[$category] ?? '')
                . '<option value="' . self::e($key) . '"' . ($selected === $key ? ' selected' : '') . '>'
                . self::e($key) . '</option>';
        }

        $categoryOrder = [
            'Yönetim paneli',
            'Üyeler ve erişim',
            'Forum ve içerik',
            'Moderasyon ve denetim',
            'Destek ve hata bildirimleri',
            'Görünüm ve gezinme',
            'Ticaret ve kazanç',
            'İstatistikler',
            'Sistem ve modüller',
            'Topluluk özellikleri',
            'Diğer izinler',
        ];
        $html = '';
        foreach ($categoryOrder as $category) {
            if (isset($optionsByCategory[$category])) {
                $html .= '<optgroup label="' . self::e($category) . '">' . $optionsByCategory[$category] . '</optgroup>';
                unset($optionsByCategory[$category]);
            }
        }
        ksort($optionsByCategory, SORT_NATURAL | SORT_FLAG_CASE);
        foreach ($optionsByCategory as $category => $options) {
            $html .= '<optgroup label="' . self::e((string) $category) . '">' . $options . '</optgroup>';
        }

        return $html;
    }

    private static function accessStat(string $label, int $value, string $description): string
    {
        return '<article class="ac-access-stat"><span>' . self::e($label) . '</span><strong>' . $value
            . '</strong><small>' . self::e($description) . '</small></article>';
    }

    /** @param array<string,mixed> $snapshot */
    private static function forums(
        array $snapshot,
        BasePath $basePath,
        string $csrf,
        ?ForumContentConfiguration $metadataConfiguration,
    ): string
    {
        $action = self::e($basePath->prepend('/admin/forums'));
        $query = trim((string) ($snapshot['ux_query'] ?? ''));
        $nodes = $snapshot['nodes'];
        $stats = $snapshot['stats'];
        $totals = $snapshot['totals'];

        $parentTitles = [];
        $typeCounts = ['category'=>0,'forum'=>0,'page'=>0,'link'=>0];
        foreach ($nodes as $node) {
            if (!$node instanceof ForumNode) {
                continue;
            }
            $parentTitles[$node->id()->value()] = $node->title();
            if (isset($typeCounts[$node->type()->value])) {
                ++$typeCounts[$node->type()->value];
            }
        }

        $rows = '';
        $visibleRows = 0;
        foreach ($nodes as $node) {
            if (!$node instanceof ForumNode) {
                continue;
            }
            $parentLabel = $node->parentId() === null
                ? 'Root'
                : ($parentTitles[$node->parentId()->value()] ?? $node->parentId()->value());
            if (!self::matches($query, [
                $node->title(),
                $node->slug()->value(),
                $node->type()->value,
                $node->visibility()->value,
                $parentLabel,
            ])) {
                continue;
            }
            ++$visibleRows;
            $stat = $stats[$node->id()->value()] ?? ['threads'=>0,'posts'=>0];
            $url = $basePath->prepend('/admin/forums?node=' . rawurlencode($node->id()->value())
                . ($query !== '' ? '&q=' . rawurlencode($query) : ''));
            $rows .= '<tr data-node-type="' . self::e($node->type()->value) . '"><td><a href="' . self::e($url)
                . '"><strong>' . self::e($node->title()) . '</strong></a><small class="ac-node-subline">/'
                . self::e($node->slug()->value()) . ' · ' . self::e($node->id()->value()) . '</small></td><td>'
                . self::e($parentLabel) . '</td><td><span class="ac-badge">' . self::e($node->type()->value)
                . '</span></td><td>' . self::e($node->visibility()->value)
                . '</td><td>' . (int) $stat['threads'] . '</td><td>' . (int) $stat['posts'] . '</td></tr>';
        }

        $selected = $snapshot['selected'];
        $nodeId = $selected instanceof ForumNode ? $selected->id()->value() : '';
        $type = $selected instanceof ForumNode ? $selected->type()->value : ForumNodeType::Forum->value;
        $settings = $selected instanceof ForumNode ? $selected->forumSettings() : null;
        $selectedStat = $selected instanceof ForumNode
            ? ($stats[$selected->id()->value()] ?? ['threads'=>0,'posts'=>0])
            : ['threads'=>0,'posts'=>0];
        $selectedParent = $selected instanceof ForumNode && $selected->parentId() !== null
            ? ($parentTitles[$selected->parentId()->value()] ?? $selected->parentId()->value())
            : 'Root';

        $parentOptions = '<option value="">Root</option>';
        foreach ($nodes as $node) {
            if (!$node instanceof ForumNode || ($selected instanceof ForumNode && $node->id()->equals($selected->id()))) {
                continue;
            }
            $parentOptions .= '<option value="' . self::e($node->id()->value()) . '"'
                . ($selected instanceof ForumNode && $selected->parentId()?->equals($node->id()) ? ' selected' : '')
                . '>' . self::e($node->title()) . '</option>';
        }

        $editor = '<form class="ac-form ac-forum-editor-form" method="post" action="' . $action . '">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '"><input type="hidden" name="action" value="save_node">'
            . ($nodeId !== '' ? '<input type="hidden" name="node_id" value="' . self::e($nodeId) . '">' : '')
            . '<div class="ac-row"><label>Tür<select name="node_type">' . self::options(['category'=>'Kategori','forum'=>'Forum','page'=>'Sayfa','link'=>'Bağlantı'], $type) . '</select></label>'
            . '<label>Üst bölüm<select name="parent_id">' . $parentOptions . '</select></label>'
            . '<label>Görünürlük<select name="visibility">' . self::options(['listed'=>'Listeleniyor','unlisted'=>'Listelenmiyor','disabled'=>'Devre dışı'], $selected instanceof ForumNode ? $selected->visibility()->value : 'listed') . '</select></label></div>'
            . '<div class="ac-row"><label>Başlık<input name="title" maxlength="150" value="' . self::e($selected instanceof ForumNode ? $selected->title() : '') . '" required></label>'
            . '<label>Slug<input name="slug" maxlength="100" value="' . self::e($selected instanceof ForumNode ? $selected->slug()->value() : '') . '" required></label>'
            . '<label>Sıralama<input type="number" name="sort_order" min="0" max="4294967295" value="' . ($selected instanceof ForumNode ? $selected->sortOrder() : 0) . '"></label></div>'
            . '<label>Açıklama<textarea name="description" maxlength="500">' . self::e($selected instanceof ForumNode ? $selected->description() : '') . '</textarea></label>'
            . '<details class="ac-forum-editor-group" open><summary>Forum ayarları</summary><div class="ac-forum-editor-group-body"><div class="ac-checks">'
            . self::check('allow_new_threads','Yeni konu', $settings?->allowNewThreads() ?? true)
            . self::check('allow_replies','Yanıt', $settings?->allowReplies() ?? true)
            . self::check('require_thread_approval','Konu onayı', $settings?->requireThreadApproval() ?? false)
            . self::check('require_post_approval','Mesaj onayı', $settings?->requirePostApproval() ?? false)
            . '</div><div class="ac-row"><label>Varsayılan konu sırası<select name="default_thread_sort">' . self::options(['last_post'=>'Son mesaj','created'=>'Oluşturulma zamanı','title'=>'Başlık'], $settings?->defaultThreadSort()->value ?? 'last_post') . '</select></label>'
            . '<label>Sayfa başına konu<input type="number" name="threads_per_page" min="5" max="100" value="' . ($settings?->threadsPerPage() ?? 20) . '"></label></div></div></details>'
            . '<details class="ac-forum-editor-group"><summary>Sayfa ve bağlantı alanları</summary><div class="ac-forum-editor-group-body">'
            . '<label>Sayfa içeriği<textarea name="page_content">' . self::e($selected instanceof ForumNode ? ($selected->pageContent() ?? '') : '') . '</textarea></label>'
            . '<div class="ac-row"><label>Bağlantı adresi<input name="link_target" maxlength="2048" value="' . self::e($selected instanceof ForumNode ? ($selected->linkTarget()?->value() ?? '') : '') . '"></label>'
            . '<div class="ac-checks">' . self::check('link_new_window','Yeni pencere', $selected instanceof ForumNode && $selected->linkNewWindow()) . '</div></div></div></details>'
            . '<button class="ac-btn" type="submit">' . ($selected instanceof ForumNode ? 'Node’u güncelle' : 'Yeni node oluştur') . '</button></form>';

        $filter = '<form class="ac-filter ac-forum-filter" method="get" action="' . $action . '"><label>Node ara<input name="q" maxlength="80" value="'
            . self::e($query) . '" placeholder="Başlık, slug, parent, tür veya görünürlük"></label><button class="ac-btn" type="submit">Filtrele</button>'
            . '<a class="ac-btn" href="' . $action . '">Filtreyi sıfırla</a></form>';

        $selectedPanel = '<section class="ac-panel ac-forum-selected"><div class="ac-heading"><div><h2>'
            . ($selected instanceof ForumNode ? 'Seçili node' : 'Yeni node')
            . '</h2><p class="ac-muted">'
            . ($selected instanceof ForumNode
                ? 'Hiyerarşi, içerik yoğunluğu ve mevcut yapılandırma tek yerde.'
                : 'Yeni kategori, forum, page veya link node oluştur.')
            . '</p></div></div>';
        if ($selected instanceof ForumNode) {
            $selectedPanel .= '<div class="ac-forum-facts">'
                . self::forumFact('Başlık', $selected->title())
                . self::forumFact('Tür', $selected->type()->value)
                . self::forumFact('Parent', $selectedParent)
                . self::forumFact('Visibility', $selected->visibility()->value)
                . self::forumFact('Konu', (string) (int) $selectedStat['threads'])
                . self::forumFact('Mesaj', (string) (int) $selectedStat['posts'])
                . self::forumFact('Slug', '/' . $selected->slug()->value())
                . self::forumFact('Sort', (string) $selected->sortOrder())
                . '</div>';
        }
        $selectedPanel .= $editor . '</section>';
        if ($selected instanceof ForumNode && $selected->type() === ForumNodeType::Forum) {
            $configuration = $metadataConfiguration ?? new ForumContentConfiguration($selected->id());
            $tagForm = '<section class="ac-panel ac-forum-tags-panel"><div class="ac-heading"><div><h2>Konu etiketleri</h2>'
                . '<p class="ac-muted">Etiketler konuların sınıflandırılmasına ve bulunmasına yardım eder. Arama motoru sıralaması garanti etmez.</p>'
                . '</div></div><form class="ac-form" method="post" action="' . $action . '">'
                . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                . '<input type="hidden" name="action" value="save_tag_settings">'
                . '<input type="hidden" name="forum_node_id" value="' . self::e($selected->id()->value()) . '">'
                . '<div class="ac-checks">'
                . self::check('tags_enabled', 'Bu forumda konu etiketlerini etkinleştir', $configuration->tagsEnabled())
                . self::check('allow_new_tags', 'Kullanıcıların yeni etiket eklemesine izin ver', $configuration->allowNewTags())
                . '</div><div class="ac-row"><label>Konu başına en fazla etiket'
                . '<select name="max_tags">' . self::options(range(1, 20), (string) max(1, min(20, $configuration->maxTags() ?: 5)))
                . '</select></label><p class="ac-muted">Yeni etiket izni kapalıysa kullanıcılar sadece daha önce kullanılan etiketleri seçebilir.</p></div>'
                . '<button class="ac-btn" type="submit">Etiket ayarlarını kaydet</button></form></section>';
            $selectedPanel .= $tagForm;
        }

        return '<div class="ac-forums-shell">'
            . '<section class="ac-forum-overview" aria-label="Forum node özeti">'
            . self::forumOverviewStat('Node', count($nodes), 'Toplam kayıt')
            . self::forumOverviewStat('Forum', $typeCounts['forum'], 'Kategori ' . $typeCounts['category'] . ' · Page ' . $typeCounts['page'] . ' · Link ' . $typeCounts['link'])
            . self::forumOverviewStat('Konu', (int) $totals['threads'], 'Onay bekleyen ' . (int) $totals['thread_pending'])
            . self::forumOverviewStat('Mesaj', (int) $totals['posts'], 'Onay bekleyen ' . (int) $totals['post_pending'])
            . '</section>'
            . '<section class="ac-panel ac-forum-directory"><div class="ac-heading"><div><h2>Forum yapısı</h2>'
            . '<p class="ac-muted">Kategori, forum, page ve link node’ları üretim hiyerarşi doğrulamasını kullanır; mevcut node tipi backend tarafından korunur.</p></div>'
            . '<span class="ac-count">' . $visibleRows . '</span></div>' . $filter
            . '<div class="ac-table-wrap"><table class="ac-table ac-forum-table"><thead><tr><th>Node</th><th>Parent</th><th>Tür</th><th>Visibility</th><th>Konu</th><th>Mesaj</th></tr></thead><tbody>'
            . ($rows !== '' ? $rows : '<tr><td colspan="6">Filtreyle eşleşen node yok.</td></tr>')
            . '</tbody></table></div></section>'
            . $selectedPanel
            . '</div>';
    }

    private static function forumOverviewStat(string $label, int $value, string $detail): string
    {
        return '<article class="ac-forum-stat"><span>' . self::e($label) . '</span><strong>' . $value
            . '</strong><small>' . self::e($detail) . '</small></article>';
    }

    private static function forumFact(string $label, string $value): string
    {
        return '<div class="ac-forum-fact"><span>' . self::e($label) . '</span><strong>' . self::e($value) . '</strong></div>';
    }

    /** @param array<string,mixed> $snapshot */
    private static function content(array $snapshot, BasePath $basePath): string
    {
        $totals = $snapshot['totals'];
        $capabilities = $snapshot['capabilities'];
        $pending = (int) $totals['thread_pending'] + (int) $totals['post_pending'];
        $deleted = (int) $totals['deleted_threads'] + (int) $totals['deleted_posts'];

        $operations = '<div class="ac-content-operations">';
        $operations .= self::contentOperation(
            'Forum / node yapısı',
            'İçeriğin bağlandığı kategori, forum, page ve link hiyerarşisini yönet.',
            '/admin/forums',
            (bool) ($snapshot['can_manage_forums'] ?? false),
            $basePath,
        );
        $operations .= self::contentOperation(
            'Kullanıcı İçerik Yönetimi',
            'Kullanıcı içeriklerini üretim içerik yönetimi yetkileriyle incele ve yönet.',
            '/content-manager',
            (bool) ($capabilities['content_manager'] ?? false),
            $basePath,
        );
        $operations .= self::contentOperation(
            'Onay Kuyruğu',
            'Onay bekleyen konu ve mesajları mevcut moderasyon kuyruğunda işle.',
            '/moderation/approval',
            (bool) ($capabilities['moderation'] ?? false),
            $basePath,
        );
        $operations .= self::contentOperation(
            'Thread Freshness',
            'Konu güncelliği ve yaşam döngüsü kontrollerini mevcut moderasyon yüzeyinde aç.',
            '/moderation/freshness',
            (bool) ($capabilities['moderation'] ?? false),
            $basePath,
        );
        $operations .= '</div>';

        return '<div class="ac-content-shell"><section class="ac-content-overview" aria-label="İçerik özeti">'
            . self::contentMetric('Konular', (int) $totals['threads'], 'Silinmiş ' . (int) $totals['deleted_threads'])
            . self::contentMetric('Mesajlar', (int) $totals['posts'], 'Silinmiş ' . (int) $totals['deleted_posts'])
            . self::contentMetric('Onay bekleyen', $pending, 'Konu ' . (int) $totals['thread_pending'] . ' · Mesaj ' . (int) $totals['post_pending'])
            . self::contentMetric('Silinmiş içerik', $deleted, 'Değişiklik sahipliği içerik yönetimi ve moderasyon servislerinde')
            . '</section>'
            . '<section class="ac-panel ac-content-workspace"><div class="ac-heading"><div><h2>İçerik işlemleri</h2>'
            . '<p class="ac-muted">Bu yüzey içerik mutation’larını kopyalamaz; ilgili üretim servislerine permission-aware giriş noktası sağlar.</p></div></div>'
            . $operations
            . '</section></div>';
    }

    private static function contentMetric(string $label, int $value, string $detail): string
    {
        return '<article class="ac-content-metric"><span>' . self::e($label) . '</span><strong>' . $value
            . '</strong><small>' . self::e($detail) . '</small></article>';
    }

    private static function contentOperation(
        string $title,
        string $description,
        string $path,
        bool $available,
        BasePath $basePath,
    ): string {
        return '<article class="ac-content-operation" data-available="' . ($available ? '1' : '0') . '"><div><h2>'
            . self::e($title) . '</h2><p>' . self::e($description) . '</p></div>'
            . ($available
                ? '<a class="ac-btn" href="' . self::e($basePath->prepend($path)) . '">Aç</a>'
                : '<span class="ac-content-unavailable">Bu hesapta gerekli backend izni yok.</span>')
            . '</article>';
    }

    /** @param array<string,mixed> $snapshot */
    private static function moderation(array $snapshot, BasePath $basePath): string
    {
        $m = $snapshot['moderation'];
        $c = $snapshot['capabilities'];
        $cards = '';
        if ($c['moderation']) {
            $cards .= self::linkCard('Moderasyon Çalışma Alanı', 'Raporlar, onaylar, görevler ve kötüye kullanım.', '/moderation', $basePath);
        }
        if ($c['reports']) {
            $cards .= self::linkCard('Raporlar', (int) $m['reports'] . ' aktif rapor grubu.', '/moderation', $basePath);
        }
        if ($c['discipline']) {
            $cards .= self::linkCard('Uyarılar ve Yasaklamalar', (int) $m['active_warnings'] . ' aktif uyarı · '
                . (int) $m['active_bans'] . ' aktif yasaklama veya askıya alma.', '/moderation/discipline', $basePath);
        }
        if ($c['audit']) {
            $cards .= self::linkCard('Denetim kaydı', 'Yönetim işlemlerinin geçmişini ve sorumlu hesapları görüntüle.', '/moderation/audit', $basePath);
        }

        $auditRows = '';
        foreach ($snapshot['audit'] as $event) {
            if (!$event instanceof AuditEvent) {
                continue;
            }
            $action = $event->action->value();
            $actionLabel = match ($action) {
                'thread.restore' => 'Konu geri yüklendi',
                'thread.delete' => 'Konu silindi',
                'thread.create' => 'Konu oluşturuldu',
                'post.create' => 'Yanıt eklendi',
                'content.manager.enqueue' => 'İçerik inceleme kuyruğuna alındı',
                'install.theme.publish' => 'Tema yayımlandı',
                'install.modules.configure' => 'Modül ayarları kaydedildi',
                'install.administrator.bootstrap' => 'Yönetici hesabı oluşturuldu',
                'user.created' => 'Üye hesabı oluşturuldu',
                'user.status.changed' => 'Üye durumu değiştirildi',
                'user.access.replaced' => 'Üye yetkileri güncellendi',
                default => 'Yönetim işlemi',
            };
            $actionCell = '<span title="' . self::e($action) . '">' . self::e($actionLabel) . '</span>';
            if ($actionLabel === 'Yönetim işlemi') {
                $actionCell .= '<small class="ac-audit-code">' . self::e($action) . '</small>';
            }
            $actorId = $event->actorUserId->value();
            $actorName = $snapshot['audit_actor_names'][$actorId] ?? 'Bilinmeyen hesap';
            $targetLabel = match ($event->targetType) {
                'thread' => 'Konu',
                'post' => 'Yanıt',
                'user.account' => 'Kullanıcı hesabı',
                'content.manager_operation' => 'İçerik işlemi',
                'ui.theme' => 'Tema',
                'module.selection' => 'Modül seçimi',
                default => $event->targetType,
            };
            $targetId = $event->targetId;
            $targetPreview = strlen($targetId) > 16 ? substr($targetId, 0, 8) . '…' : $targetId;
            $auditRows .= '<tr><td>' . self::e($event->occurredAt->format('Y-m-d H:i:s')) . '</td><td>'
                . $actionCell . '</td><td title="' . self::e($event->targetType . ':' . $targetId) . '"><strong>'
                . self::e($targetLabel) . '</strong><small class="ac-audit-target-id">' . self::e($targetPreview) . '</small>'
                . '</td><td title="' . self::e($actorId) . '">' . self::e($actorName) . '</td></tr>';
        }

        return '<section class="ac-panel"><h2>Moderasyon özeti</h2><div class="ac-kpis">'
            . self::kpi('Aktif rapor', (int) $m['reports'])
            . self::kpi('Moderasyon görevi', (int) $m['tasks'])
            . self::kpi('Aktif uyarı', (int) $m['active_warnings'])
            . self::kpi('Aktif yasaklama veya askıya alma', (int) $m['active_bans'])
            . '</div><div class="ac-grid" style="margin-top:12px">' . $cards . '</div></section>'
            . ($c['audit'] ? '<section class="ac-panel"><h2>Son denetim olayları</h2><div class="ac-table-wrap"><table class="ac-table"><thead><tr><th>Zaman</th><th>İşlem</th><th>Hedef</th><th>İşlemi yapan</th></tr></thead><tbody>'
                . ($auditRows !== '' ? $auditRows : '<tr><td colspan="4">Denetim kaydı yok.</td></tr>')
                . '</tbody></table></div></section>' : '');
    }

    private static function linkCard(string $title, string $description, string $path, BasePath $basePath): string
    {
        return '<article class="ac-card"><h3>' . self::e($title) . '</h3><p>' . self::e($description)
            . '</p><a class="ac-btn" href="' . self::e($basePath->prepend($path)) . '">Aç</a></article>';
    }

    private static function kpi(string $label, int $value): string
    {
        return '<div class="ac-kpi"><strong>' . $value . '</strong><span>' . self::e($label) . '</span></div>';
    }

    private static function hidden(string $csrf, string $action, string $userId): string
    {
        return '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<input type="hidden" name="action" value="' . self::e($action) . '">'
            . '<input type="hidden" name="user_id" value="' . self::e($userId) . '">';
    }

    /** @param array<int|string,string> $values */
    private static function options(array $values, string $selected): string
    {
        $html = '';
        foreach ($values as $key => $option) {
            $value = is_int($key) ? $option : (string) $key;
            $html .= '<option value="' . self::e($value) . '"' . ($value === $selected ? ' selected' : '') . '>'
                . self::e($option) . '</option>';
        }
        return $html;
    }

    private static function check(string $name, string $label, bool $checked): string
    {
        return '<label><input type="checkbox" name="' . self::e($name) . '" value="1"'
            . ($checked ? ' checked' : '') . '> ' . self::e($label) . '</label>';
    }

    private static function qualityGuidance(AdminCommunitySection $section): string
    {
        return match ($section) {
            AdminCommunitySection::Users => AdminUxQualityHtml::guidance(
                'Kullanıcıyı ara, hesap geçmişini incele ve doğrudan grup/rol atamalarını kontrollü biçimde yönet.',
                'Kendi hesabının erişimi bu yüzeyden değiştirilemez; ban ve suspension Discipline workflow’una bırakılır.',
                'Kaydetmeden önce seçili kullanıcının geçmişi ve mevcut doğrudan atamaları görünür.',
                'Her değişiklik yönetim denetim kaydına yazılır; disiplin yaptırımları kendi iptal/itiraz akışını kullanır.',
            ),
            AdminCommunitySection::Access => AdminUxQualityHtml::guidance(
                'Grup/rol listesini filtrele, permission analyzer ile gerçek efektif yetkinin nedenini gör.',
                'Sistem/korumalı anahtarları backend tarafından korunur; yeni rol varsayılan olarak özel/personel kapsamındadır.',
                'Permission analyzer değişiklik yapmadan Allow/Deny katmanlarını açıklar; rol görünümü için kaydedilmiş değer önizlemesi gösterilir.',
                'Override ve rol değişiklikleri audit kaydıyla izlenir; kalıcı silme bu yüzeyde sunulmaz.',
            ),
            AdminCommunitySection::Forums => AdminUxQualityHtml::guidance(
                'Node listesini başlık, slug, tür veya görünürlükle filtrele; seçili node’u aynı hiyerarşi kurallarıyla düzenle.',
                'Yeni node güvenli forum varsayılanlarıyla başlar; mevcut node türü bu ekrandan dönüştürülemez.',
                'Tablodaki mevcut durum ve sayaçlar kaydetmeden önce doğrulama bağlamı sağlar.',
                'Değişiklikler audit edilir; yıkıcı node silme bu yüzeyde sunulmaz.',
            ),
            AdminCommunitySection::Content => AdminUxQualityHtml::guidance(
                'İçerik toplamlarını incele ve gerçek yönetim işini ilgili içerik yönetimi / kuyruk yüzeyinde aç.',
                'Bu özet ekranı veri değiştirmez ve yeni bir permission yolu oluşturmaz.',
                'KPI değerleri salt-okunur doğrulama görünümüdür.',
                'Mutasyon olmadığı için rollback gerekmez; hedef yüzeylerin kendi audit/undo kuralları geçerlidir.',
            ),
            AdminCommunitySection::Moderation => AdminUxQualityHtml::guidance(
                'Rapor, discipline ve audit durumunu özetle; işlemi tek yetkili moderasyon workspace’inde sürdür.',
                'Bu ACP özeti yaptırım üretmez; mevcut moderation permission ve workflow’ları authoritative kalır.',
                'Sayaçlar ve audit bağlantısı işlem öncesi durumu doğrulamaya yarar.',
                'Warning/ban/restriction geri alma davranışı Discipline ve audit akışında yönetilir.',
            ),
        };
    }

    private static function sectionDescription(AdminCommunitySection $section): string
    {
        return match ($section) {
            AdminCommunitySection::Users => 'Üyeleri bul, hesap durumlarını incele ve grup ya da rol atamalarını yönet.',
            AdminCommunitySection::Access => 'Üye gruplarını ve profil afişlerini düzenle; izinlerin nasıl uygulandığını incele.',
            AdminCommunitySection::Forums => 'Kategori ve forum yapısını, görünürlük ve içerik ayarlarıyla düzenle.',
            AdminCommunitySection::Content => 'İçerik durumunu izle ve gerekli işlemler için ilgili çalışma alanına geç.',
            AdminCommunitySection::Moderation => 'Bildirimleri, yaptırımları ve denetim kayıtlarını tek bir yönetim alanından incele.',
        };
    }

    /** @param list<string> $values */
    private static function matches(string $query, array $values): bool
    {
        if ($query === '') {
            return true;
        }

        $needle = strtolower($query);
        foreach ($values as $value) {
            if (str_contains(strtolower($value), $needle)) {
                return true;
            }
        }

        return false;
    }

    private static function appearancePreviewStyle(RoleAppearance $appearance): string
    {
        $styles = [];
        if ($appearance->textColor() !== null) {
            $styles[] = '--profile-role-text:' . $appearance->textColor()->value();
        }
        if ($appearance->bannerColor() !== null) {
            $styles[] = '--profile-role-bg:' . $appearance->bannerColor()->value();
        }
        if ($appearance->gradientFrom() !== null && $appearance->gradientTo() !== null) {
            $styles[] = '--profile-role-gradient-from:' . $appearance->gradientFrom()->value();
            $styles[] = '--profile-role-gradient-to:' . $appearance->gradientTo()->value();
            $styles[] = '--profile-role-gradient-angle:' . $appearance->gradientAngle() . 'deg';
        }

        return implode(';', $styles);
    }

    private static function roleAppearancePreview(string $name, RoleAppearance $appearance, BasePath $basePath): string
    {
        $iconGlyphs = [
            'shield' => '◆', 'star' => '✦', 'crown' => '♛',
            'hammer' => '⚒', 'check' => '✓', 'diamond' => '◇',
        ];
        $icon = $appearance->customIcon() !== null
            ? (self::isRoleIconImage($appearance->customIcon())
                ? '<img class="profile-role-banner-icon profile-role-banner-image" src="' . self::e($basePath->prepend($appearance->customIcon())) . '" alt="" aria-hidden="true">'
                : '<span class="profile-role-banner-icon profile-role-banner-icon--custom" aria-hidden="true">'
                    . self::e($appearance->customIcon()) . '</span>')
            : ($appearance->icon() === null
                ? ''
                : '<span class="profile-role-banner-icon" aria-hidden="true">'
                    . $iconGlyphs[$appearance->icon()->value] . '</span>');
        $detail = $appearance->bannerText() === null
            ? ''
            : '<span class="profile-role-banner-detail">' . self::e($appearance->bannerText()) . '</span>';
        $style = self::appearancePreviewStyle($appearance);

        return '<div class="ac-role-preview"><strong>Üye profilinde böyle görünür</strong><span class="profile-role-banner'
            . ($appearance->hasGradient() ? ' profile-role-banner--gradient' : '') . '"'
            . ' data-pattern="' . self::e($appearance->pattern()->value) . '"'
            . ' data-animation="' . self::e($appearance->animation()->value) . '"'
            . ' data-show-mobile="' . ($appearance->showMobile() ? 'true' : 'false') . '"'
            . ($style === '' ? '' : ' style="' . self::e($style) . '"') . '>'
            . $icon . '<span class="profile-role-banner-name">' . self::e($name) . '</span>' . $detail
            . '</span><small class="ac-muted" data-role-preview-status>Önizleme kayıtlı ayarları gösteriyor.</small></div>';
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function isRoleIconImage(string $value): bool
    {
        return preg_match('#^/uploads/role-icons/[a-f0-9]{32}\\.(?:png|jpe?g|webp)$#D', $value) === 1;
    }
}
