<?php

declare(strict_types=1);

namespace Forwext\App\Web\CommunityGroup;

use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\App\Web\Forum\ForumCommunityHeroHtml;
use Forwext\Core\CommunityGroup\CommunityGroup;
use Forwext\Core\CommunityGroup\CommunityGroupEvent;
use Forwext\Core\CommunityGroup\CommunityGroupDiscussion;
use Forwext\Core\CommunityGroup\CommunityGroupMember;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbTrail;

final class CommunityGroupHtml
{
    /**
     * @param list<CommunityGroup> $groups
     */
    public static function index(
        array $groups,
        ?string $query,
        int $page,
        bool $hasMore,
        BasePath $basePath,
        bool $authenticated,
        bool $canCreate,
        ?string $viewerId = null,
        ?PermissionAuthorizer $staffAuthorizer = null,
    ): string {
        $rows = '';
        foreach ($groups as $group) {
            $rows .= self::groupCard($group, $basePath);
        }
        if ($rows === '') {
            $hasQuery = $query !== null && trim($query) !== '';
            $emptyTitle = $hasQuery ? 'Bu aramayla eşleşen grup yok.' : 'Henüz bir topluluk grubu yok.';
            $emptyDescription = $hasQuery
                ? 'Farklı bir sözcük deneyebilir veya arama filtrelerini temizleyebilirsin.'
                : 'İlgi alanınızı paylaşan kişileri bir araya getir; üyelik ve katılım ayarlarını sen belirle.';
            $emptyAction = '';
            if ($hasQuery) {
                $emptyAction = '<a class="fx-btn" href="' . self::e($basePath->prepend('/groups')) . '">Aramayı temizle</a>';
            } elseif ($canCreate) {
                $emptyAction = '<a class="fx-btn fx-btn--primary" href="'
                    . self::e($basePath->prepend('/groups/mine#create-group')) . '">İlk grubu oluştur</a>';
            } elseif (!$authenticated) {
                $emptyAction = '<a class="fx-btn fx-btn--primary" href="' . self::e($basePath->prepend('/login'))
                    . '">Giriş yap ve topluluklara katıl</a>';
            }
            $rows = '<div class="surface-empty group-empty"><span class="group-empty-mark" aria-hidden="true">'
                . '<svg viewBox="0 0 48 48" focusable="false"><path d="M24 5 43 16v16L24 43 5 32V16L24 5Z"/><path d="M24 5v38M5 16l19 11 19-11M5 32l19-11 19 11"/></svg>'
                . '</span><strong>' . self::e($emptyTitle) . '</strong><span>' . self::e($emptyDescription) . '</span>'
                . ($emptyAction !== '' ? '<div class="group-empty-actions">' . $emptyAction . '</div>' : '') . '</div>';
        }

        $active = count(array_filter($groups, static fn (CommunityGroup $group): bool => $group->isActive()));
        $open = count(array_filter($groups, static fn (CommunityGroup $group): bool => $group->joinPolicy === 'open'));
        $approval = count(array_filter($groups, static fn (CommunityGroup $group): bool => $group->joinPolicy === 'approval'));
        $actions = '<div class="group-head-actions forum-home-hero-actions">';
        if ($authenticated) {
            $actions .= '<a class="fx-btn" href="' . self::e($basePath->prepend('/groups/mine')) . '">Klanlarım</a>';
            if ($canCreate) {
                $actions .= '<a class="fx-btn fx-btn--primary" href="'
                    . self::e($basePath->prepend('/groups/mine#create-group')) . '">Grup oluştur</a>';
            }
        } else {
            $actions .= '<a class="fx-btn fx-btn--primary" href="' . self::e($basePath->prepend('/login'))
                . '">Katılmak için giriş yap</a>';
        }
        $actions .= '</div>';

        $hero = ForumCommunityHeroHtml::render(
            $basePath,
            'İlgi alanını paylaşan toplulukları keşfet.',
            'Gruplara katıl, birlikte üret ve kendi topluluğunu güvenli üyelik ayarlarıyla oluştur.',
            [
                ['label' => 'Listelenen grup', 'value' => count($groups)],
                ['label' => 'Etkin', 'value' => $active],
                ['label' => 'Açık katılım', 'value' => $open],
                ['label' => 'Onaylı katılım', 'value' => $approval],
            ],
            true,
            $actions,
            [
                [
                    'eyebrow' => 'TOPLULUK · GRUPLAR',
                    'title' => 'İlgi alanını paylaşan toplulukları keşfet.',
                    'intro' => 'Gruplara katıl, birlikte üret ve kendi topluluğunu güvenli üyelik ayarlarıyla oluştur.',
                    'stats' => [
                        ['label' => 'Listelenen grup', 'value' => count($groups)],
                        ['label' => 'Etkin', 'value' => $active],
                        ['label' => 'Açık katılım', 'value' => $open],
                        ['label' => 'Onaylı katılım', 'value' => $approval],
                    ],
                ],
                [
                    'eyebrow' => 'BİRLİKTE ÜRET · BİRLİKTE GELİŞ',
                    'title' => 'Kendi topluluğuna katıl.',
                    'intro' => 'İlgi alanına uygun grupları bul, üyelik koşullarını incele ve toplulukla bağlantı kur.',
                    'stats' => [
                        ['label' => 'Bu sayfada grup', 'value' => count($groups)],
                        ['label' => 'Aktif topluluk', 'value' => $active],
                        ['label' => 'Açık üyelik', 'value' => $open],
                        ['label' => 'Onaylı üyelik', 'value' => $approval],
                    ],
                ],
                [
                    'eyebrow' => 'İLGİ · PAYLAŞIM · TOPLULUK',
                    'title' => 'Birlikte daha fazlasını keşfet.',
                    'intro' => 'Grup açıklamalarını ve katılım yöntemlerini görerek sana uygun topluluğu seç.',
                    'stats' => [
                        ['label' => 'Listelenen topluluk', 'value' => count($groups)],
                        ['label' => 'Etkin grup', 'value' => $active],
                        ['label' => 'Katılıma açık', 'value' => $open],
                        ['label' => 'Başvuruyla katılım', 'value' => $approval],
                    ],
                ],
            ],
        );
        $body = '<section class="community-group-page discovery-page community-group-directory-page">'
            . $hero
            . '<nav class="breadcrumb group-directory-breadcrumbs" aria-label="İçerik yolu"><a href="' . self::e($basePath->prepend('/')) . '">Ana Sayfa</a><span aria-hidden="true">›</span><span>Topluluk</span><span aria-hidden="true">›</span><span>Gruplar</span></nav>'
            . '<div class="community-group-toolbar"><form class="surface-panel group-search" action="' . self::e($basePath->prepend('/groups')) . '" method="get">'
            . '<label><span>Gruplarda ara</span><input type="search" name="q" maxlength="120" value="'
            . self::e($query ?? '') . '" placeholder="Grup adı veya açıklama" aria-label="Grup adı veya açıklama"></label>'
            . '<button class="fx-btn fx-btn--primary" type="submit">Ara</button></form></div>'
            . '<section class="surface-panel group-directory"><header><div><h2>Topluluk grupları</h2><p>'
            . ($query !== null ? '“' . self::e($query) . '” aramasıyla eşleşen sonuçlar.' : 'Kendine uygun topluluğu bul ve üyelik koşulunu önceden gör.')
            . '</p></div><span>Sayfa ' . $page . '</span></header><div class="group-list">' . $rows . '</div>'
            . self::pagination('/groups', $query, $page, $hasMore, $basePath) . '</section></section>';

        return ProfileHtml::page(
            'Klanlar & Gruplar',
            $body,
            $basePath,
            breadcrumbs:new BreadcrumbTrail([]),
            authenticated:$authenticated,
            viewerId:$viewerId,
            staffAuthorizer:$staffAuthorizer,
        );
    }

    /**
     * @param list<CommunityGroup> $groups
     * @param array<string,CommunityGroupMember> $memberships
     */
    public static function mine(
        array $groups,
        array $memberships,
        BasePath $basePath,
        string $csrf,
        bool $canCreate,
        bool $created,
        ?string $viewerId = null,
        ?PermissionAuthorizer $staffAuthorizer = null,
    ): string {
        $rows = '';
        $pendingCount = 0;
        $managedCount = 0;
        foreach ($groups as $group) {
            $membership = $memberships[$group->groupId->value()] ?? null;
            $state = $membership === null
                ? 'Üyelik bulunamadı'
                : self::membershipLabel($membership);
            $pendingCount += $membership?->state === 'pending' ? 1 : 0;
            $managedCount += $membership?->active() && in_array($membership->roleKey, ['owner','moderator'], true) ? 1 : 0;
            $href = self::e($basePath->prepend('/groups/' . rawurlencode($group->groupId->value())));
            $role = $membership === null ? 'Üye' : self::roleLabel($membership->roleKey);
            $rows .= '<article class="group-mine-row"><span class="group-mine-mark" aria-hidden="true">'
                . self::e(self::initial($group->name)) . '</span><div class="group-mine-copy"><div class="group-mine-title"><a href="'
                . $href . '"><strong>' . self::e($group->name) . '</strong></a><span>' . self::e($group->tagline) . '</span></div>'
                . '<div class="group-mine-meta"><span>' . self::e($state) . '</span><span>' . self::e($role) . '</span><strong>'
                . $group->activeMemberCount . ' aktif üye</strong></div></div><a class="fx-btn fx-btn--quiet" href="' . $href
                . '">Grubu aç <span aria-hidden="true">→</span></a></article>';
        }
        if ($rows === '') {
            $rows = '<div class="surface-empty"><strong>Henüz bir grubun yok.</strong>'
                . '<span>Bir gruba katıldığında veya grup oluşturduğunda burada görünür.</span></div>';
        }

        $create = '';
        if ($canCreate) {
            $create = '<section id="create-group" class="surface-panel group-create-panel"><div><h2>Yeni grup oluştur</h2>'
                . '<p>Grup adı, kısa açıklama ve üyelik politikasını belirle.</p></div>'
                . '<form action="' . self::e($basePath->prepend('/groups/mine')) . '" method="post">'
                . self::csrf($csrf) . '<input type="hidden" name="action" value="create">'
                . '<label><span>Grup adı</span><input name="name" maxlength="120" required></label>'
                . '<label><span>Slug</span><input name="slug" maxlength="120" pattern="[a-z0-9]+(?:-[a-z0-9]+)*" '
                . 'placeholder="ornek-klan" required></label>'
                . '<label class="group-create-wide"><span>Kısa açıklama</span><input name="tagline" maxlength="240"></label>'
                . '<label><span>Üyelik</span><select name="join_policy">'
                . '<option value="approval">Onaylı katılım</option><option value="open">Açık katılım</option>'
                . '<option value="closed">Kapalı</option></select></label>'
                . '<label class="group-create-wide"><span>Açıklama</span>'
                . '<textarea name="description" maxlength="20000" rows="7" required></textarea></label>'
                . '<button class="fx-btn fx-btn--primary" type="submit">Grubu oluştur</button></form></section>';
        }

        $mineActions = '<div class="group-head-actions forum-home-hero-actions"><a class="fx-btn" href="' . self::e($basePath->prepend('/groups'))
            . '">Grupları keşfet <span aria-hidden="true">→</span></a>'
            . ($canCreate ? '<a class="fx-btn fx-btn--primary" href="#create-group">Grup oluştur</a>' : '') . '</div>';
        $mineHero = ForumCommunityHeroHtml::render(
            $basePath,
            'Gruplarım',
            'Katıldığın ve yönettiğin toplulukları takip et, üyelik durumlarını gör ve yeni gruplar keşfet.',
            [
                ['label' => 'Üyelik', 'value' => count($groups)],
                ['label' => 'Yönetilen', 'value' => $managedCount],
                ['label' => 'Onay bekliyor', 'value' => $pendingCount],
            ],
            true,
            $mineActions,
            [
                [
                    'eyebrow' => 'TOPLULUK · ÜYELİKLERİM',
                    'title' => 'Gruplarım',
                    'intro' => 'Katıldığın ve yönettiğin toplulukları takip et, üyelik durumlarını gör ve yeni gruplar keşfet.',
                    'stats' => [
                        ['label' => 'Üyelik', 'value' => count($groups)],
                        ['label' => 'Yönetilen', 'value' => $managedCount],
                        ['label' => 'Onay bekliyor', 'value' => $pendingCount],
                    ],
                ],
                [
                    'eyebrow' => 'YÖNET · TAKİP ET · KATIL',
                    'title' => 'Topluluklarını tek yerde gör.',
                    'intro' => 'Grup üyeliklerini, yönettiğin alanları ve bekleyen katılım isteklerini buradan takip et.',
                    'stats' => [
                        ['label' => 'Aktif üyelik', 'value' => count($groups) - $pendingCount],
                        ['label' => 'Yönetilen grup', 'value' => $managedCount],
                        ['label' => 'Bekleyen istek', 'value' => $pendingCount],
                    ],
                ],
                [
                    'eyebrow' => 'KEŞFET · BAĞLAN · BÜYÜ',
                    'title' => 'Bir sonraki topluluğunu bul.',
                    'intro' => 'Yeni grupları incele, ilgi alanlarına uygun üyelikler oluştur ve birlikte ilerle.',
                    'stats' => [
                        ['label' => 'Toplam üyelik', 'value' => count($groups)],
                        ['label' => 'Yönetici olduğun', 'value' => $managedCount],
                        ['label' => 'Yanıt bekleyen', 'value' => $pendingCount],
                    ],
                ],
            ],
        );
        $body = '<section class="community-group-page group-mine-page discovery-page community-group-mine-modern">'
            . $mineHero
            . '<nav class="breadcrumb" aria-label="İçerik yolu"><a href="' . self::e($basePath->prepend('/')) . '">Ana Sayfa</a><span aria-hidden="true">›</span>'
            . '<a href="' . self::e($basePath->prepend('/members')) . '">Üyeler</a><span aria-hidden="true">›</span><span>Gruplarım</span></nav>'
            . ($created ? '<div class="surface-notice" role="status">Grup oluşturuldu.</div>' : '')
            . '<div class="community-group-mine-layout"><div class="community-group-mine-main"><section class="surface-panel group-mine-list">'
            . '<header><div><h2>Üyeliklerim</h2><p>Katıldığın, yönettiğin veya onay bekleyen gruplar.</p></div><span>' . count($groups) . '</span></header>' . $rows . '</section>'
            . $create . '</div><aside class="community-group-mine-aside"><section class="surface-panel"><h2>Yeni gruplar keşfet</h2>'
            . '<p>İlgi alanlarına uygun toplulukları incele ve üyelik koşullarını gör.</p><a class="fx-btn" href="' . self::e($basePath->prepend('/groups')) . '">Tüm grupları gör →</a></section>'
            . '<section class="surface-panel"><h2>Üyelik durumları</h2><p>Katılım isteği gönderdiğin gruplar onaylanana kadar bekliyor etiketiyle görünür. Grup sahibi ve moderatör rolleri yönetim erişimi sağlar.</p></section></aside></div></section>';

        return ProfileHtml::page(
            'Klanlarım', $body, $basePath, authenticated:true,
            viewerId:$viewerId, staffAuthorizer:$staffAuthorizer,
        );
    }

    /**
     * @param list<CommunityGroupMember> $members
     * @param array<string,string> $usernames
     * @param list<CommunityGroupEvent> $events
     * @param array<string,string> $eventCreators
     * @param array<string,?string> $eventResponses
     * @param list<CommunityGroupDiscussion> $discussions
     */
    public static function detail(
        CommunityGroup $group,
        array $members,
        array $usernames,
        ?CommunityGroupMember $viewerMembership,
        BasePath $basePath,
        bool $authenticated,
        ?string $csrf,
        bool $canManage,
        bool $canManageRoles,
        ?string $status,
        array $events = [],
        array $eventCreators = [],
        array $eventResponses = [],
        bool $canRespondToEvents = false,
        string $timezone = 'UTC',
        array $discussions = [],
        ?string $viewerId = null,
        ?PermissionAuthorizer $staffAuthorizer = null,
    ): string {
        $groupPath = '/groups/' . rawurlencode($group->groupId->value());
        $notice = match ($status) {
            'joined' => '<div class="surface-notice" role="status">Gruba katıldın.</div>',
            'requested' => '<div class="surface-notice" role="status">Üyelik isteğin gönderildi.</div>',
            'left' => '<div class="surface-notice" role="status">Grup üyeliğin sona erdi.</div>',
            'managed' => '<div class="surface-notice" role="status">Üyelik güncellendi.</div>',
            'created' => '<div class="surface-notice" role="status">Grup oluşturuldu.</div>',
            'settings_saved' => '<div class="surface-notice" role="status">Grup ayarları kaydedildi.</div>',
            'cover_updated' => '<div class="surface-notice" role="status">Grup kapak görseli güncellendi.</div>',
            'cover_removed' => '<div class="surface-notice" role="status">Grup kapak görseli kaldırıldı.</div>',
            'icon_updated' => '<div class="surface-notice" role="status">Grup simgesi güncellendi.</div>',
            'icon_removed' => '<div class="surface-notice" role="status">Grup simgesi kaldırıldı.</div>',
            'event_created' => '<div class="surface-notice" role="status">Etkinlik oluşturuldu.</div>',
            'event_cancelled' => '<div class="surface-notice" role="status">Etkinlik iptal edildi.</div>',
            'event_responded' => '<div class="surface-notice" role="status">Etkinlik yanıtın güncellendi.</div>',
            'discussion_created' => '<div class="surface-notice" role="status">Tartışma yayınlandı.</div>',
            'discussion_replied' => '<div class="surface-notice" role="status">Yanıtın gönderildi.</div>',
            'discussion_pinned' => '<div class="surface-notice" role="status">Tartışma sabitleme durumu güncellendi.</div>',
            default => '',
        };

        $joinAction = '';
        if (!$authenticated) {
            $joinAction = '<a class="fx-btn fx-btn--primary" href="' . self::e($basePath->prepend('/login'))
                . '">Katılmak için giriş yap</a>';
        } elseif ($viewerMembership?->roleKey === 'owner') {
            $joinAction = '<span class="group-membership-state is-owner">Grup sahibi</span>';
        } elseif ($viewerMembership?->active()) {
            $joinAction = '<form action="' . self::e($basePath->prepend($groupPath)) . '" method="post">'
                . self::csrf((string) $csrf) . '<input type="hidden" name="action" value="leave">'
                . '<button class="fx-btn" type="submit">Gruptan ayrıl</button></form>';
        } elseif ($viewerMembership?->state === 'pending') {
            $joinAction = '<div class="group-membership-actions"><span class="group-membership-state">Onay bekliyor</span>'
                . '<form action="' . self::e($basePath->prepend($groupPath)) . '" method="post">'
                . self::csrf((string) $csrf) . '<input type="hidden" name="action" value="leave">'
                . '<button class="fx-btn" type="submit">İsteği iptal et</button></form></div>';
        } elseif ($group->joinPolicy === 'closed') {
            $joinAction = '<span class="group-membership-state">Yeni üyeliğe kapalı</span>';
        } else {
            $label = $group->joinPolicy === 'open' ? 'Gruba katıl' : 'Katılım isteği gönder';
            $joinAction = '<form action="' . self::e($basePath->prepend($groupPath)) . '" method="post">'
                . self::csrf((string) $csrf) . '<input type="hidden" name="action" value="join">'
                . '<button class="fx-btn fx-btn--primary" type="submit">' . self::e($label) . '</button></form>';
        }

        $memberRows = '';
        foreach ($members as $member) {
            $name = $usernames[$member->userId->value()] ?? 'Hesap kullanılamıyor';
            $role = self::roleLabel($member->roleKey);
            $state = $member->state === 'pending' ? 'Onay bekliyor' : $role;
            $actions = '';
            if ($canManage && $member->roleKey !== 'owner' && $csrf !== null) {
                $action = self::e($basePath->prepend($groupPath));
                $buttons = '';
                if ($member->state === 'pending') {
                    $buttons .= '<button class="fx-btn fx-btn--primary" name="member_action" value="approve" type="submit">Onayla</button>';
                } else {
                    if ($canManageRoles && $member->roleKey === 'member') {
                        $buttons .= '<button class="fx-btn" name="member_action" value="promote" type="submit">Moderatör yap</button>';
                    } elseif ($canManageRoles && $member->roleKey === 'moderator') {
                        $buttons .= '<button class="fx-btn" name="member_action" value="demote" type="submit">Üye yap</button>';
                    }
                }
                if ($member->roleKey !== 'moderator' || $canManageRoles) {
                    $buttons .= '<button class="fx-btn fx-btn--danger" name="member_action" value="remove" type="submit">Çıkar</button>';
                }
                if ($buttons !== '') {
                    $actions = '<form class="group-member-actions" action="' . $action . '" method="post">'
                        . self::csrf($csrf) . '<input type="hidden" name="action" value="manage_member">'
                        . '<input type="hidden" name="user_id" value="' . self::e($member->userId->value()) . '">'
                        . $buttons . '</form>';
                }
            }
            $memberRows .= '<article class="group-member-row is-' . self::e($member->state) . '">'
                . self::memberAvatar($name, $basePath, 'group-member-avatar')
                . '<div><strong>' . self::e($name) . '</strong><span>' . self::e($state) . '</span></div>'
                . $actions . '</article>';
        }
        if ($memberRows === '') {
            $memberRows = '<div class="surface-empty"><strong>Üye bulunmuyor.</strong>'
                . '<span>Aktif üyeler burada listelenir.</span></div>';
        }

        $staffRows = '';
        foreach ($members as $member) {
            if (!$member->active() || !in_array($member->roleKey, ['owner', 'moderator'], true)) {
                continue;
            }
            $name = $usernames[$member->userId->value()] ?? 'Hesap kullanılamıyor';
            $staffRows .= '<li class="group-staff-row">' . self::memberAvatar($name, $basePath, 'group-staff-avatar')
                . '<span class="group-staff-identity"><strong>'
                . self::e($name) . '</strong><small>' . self::e(self::roleLabel($member->roleKey))
                . '</small></span></li>';
        }
        if ($staffRows === '') {
            $staffRows = '<li class="group-staff-empty">Yetkili ekip bilgisi şu anda görüntülenemiyor.</li>';
        }
        $staffPanel = '<section class="surface-panel group-staff-panel" aria-labelledby="group-staff-title">'
            . '<div class="group-staff-heading"><h2 id="group-staff-title">Yetkili ekip</h2><span>'
            . count(array_filter($members, static fn (CommunityGroupMember $member): bool => $member->active()
                && in_array($member->roleKey, ['owner', 'moderator'], true)))
            . '</span></div><p>Topluluğu yöneten kişileri görüntüle.</p><ul>' . $staffRows . '</ul></section>';

        $manageBadge = $canManage
            ? '<span class="group-management-badge">Yönetim erişimi</span>'
            : '';
        $settingsPanel = '';
        if ($canManage && $csrf !== null) {
            $action = self::e($basePath->prepend($groupPath));
            $settingsPanel = '<details class="surface-panel community-group-settings"><summary>Grup ayarları</summary>'
                . '<p>Grup bilgilerini ve yeni üyelerin katılım şeklini düzenle.</p>'
                . '<form method="post" action="' . $action . '">' . self::csrf($csrf)
                . '<input type="hidden" name="action" value="update">'
                . '<label>Grup adı<input name="name" maxlength="120" required value="' . self::e($group->name) . '"></label>'
                . '<label>Kısa açıklama<input name="tagline" maxlength="240" value="' . self::e($group->tagline) . '"></label>'
                . '<label>Üyelik politikası<select name="join_policy" required>'
                . '<option value="open"' . ($group->joinPolicy === 'open' ? ' selected' : '') . '>Açık katılım</option>'
                . '<option value="approval"' . ($group->joinPolicy === 'approval' ? ' selected' : '') . '>Onaylı katılım</option>'
                . '<option value="closed"' . ($group->joinPolicy === 'closed' ? ' selected' : '') . '>Kapalı</option>'
                . '</select></label><label>Grup açıklaması<textarea name="description" maxlength="20000" rows="6" required>'
                . self::e($group->description) . '</textarea></label>'
                . '<button class="fx-btn fx-btn--primary" type="submit">Ayarları kaydet</button></form>'
                . '<form class="group-cover-form" method="post" enctype="multipart/form-data" action="' . $action . '">'
                . self::csrf($csrf) . '<input type="hidden" name="action" value="upload_cover">'
                . '<label>Kapak görseli (JPEG, PNG veya WebP, en fazla 12 MB)<input type="file" name="cover" accept="image/jpeg,image/png,image/webp" required></label>'
                . '<button class="fx-btn" type="submit">Kapak görselini yükle</button></form>'
                . '<form class="group-cover-form" method="post" enctype="multipart/form-data" action="' . $action . '">'
                . self::csrf($csrf) . '<input type="hidden" name="action" value="upload_icon">'
                . '<label>Grup simgesi (JPEG, PNG veya WebP, en fazla 12 MB)<input type="file" name="icon" accept="image/jpeg,image/png,image/webp" required></label>'
                . '<button class="fx-btn" type="submit">Grup simgesini yükle</button></form>'
                . ($group->coverPath !== null ? '<form method="post" action="' . $action . '">' . self::csrf($csrf)
                    . '<input type="hidden" name="action" value="remove_cover"><button class="fx-btn" type="submit">Kapak görselini kaldır</button></form>' : '')
                . ($group->iconPath !== null ? '<form method="post" action="' . $action . '">' . self::csrf($csrf)
                    . '<input type="hidden" name="action" value="remove_icon"><button class="fx-btn" type="submit">Grup simgesini kaldır</button></form>' : '')
                . '</details>';
        }

        $eventRows = '';
        foreach ($events as $event) {
            $eventId = $event->eventId->value();
            $localStart = $event->startsAt->setTimezone(new \DateTimeZone($timezone));
            $creator = $eventCreators[$eventId] ?? 'Topluluk yöneticisi';
            $response = $eventResponses[$eventId] ?? null;
            $eventRows .= '<article class="group-event-row"><time class="group-event-date" datetime="'
                . self::e($event->startsAt->format(DATE_ATOM)) . '"><strong>' . self::e($localStart->format('d'))
                . '</strong><span>' . self::e(self::monthLabel($localStart)) . '</span></time><div class="group-event-copy"><h3>'
                . self::e($event->title) . '</h3><p>' . self::e($localStart->format('d.m.Y · H:i'))
                . ' · ' . self::e($timezone) . '</p>'
                . ($event->location !== '' ? '<p class="group-event-location">' . self::e($event->location) . '</p>' : '')
                . '<p class="group-event-description">' . nl2br(self::e($event->description), false) . '</p>'
                . '<small>Düzenleyen: ' . self::e($creator) . ' · ' . $event->attendingCount . ' katılıyor · '
                . $event->interestedCount . ' ilgili</small>'
                . ($canRespondToEvents && $csrf !== null
                    ? '<form class="group-event-response" method="post" action="' . self::e($basePath->prepend($groupPath)) . '">'
                        . self::csrf($csrf) . '<input type="hidden" name="action" value="event_response">'
                        . '<input type="hidden" name="event_id" value="' . self::e($eventId) . '">'
                        . '<button class="fx-btn' . ($response === 'attending' ? ' fx-btn--primary' : '')
                        . '" type="submit" name="response" value="attending" aria-pressed="'
                        . ($response === 'attending' ? 'true' : 'false') . '">Katılacağım</button>'
                        . '<button class="fx-btn' . ($response === 'interested' ? ' fx-btn--primary' : '')
                        . '" type="submit" name="response" value="interested" aria-pressed="'
                        . ($response === 'interested' ? 'true' : 'false') . '">İlgileniyorum</button></form>'
                    : '')
                . ($canManage && $csrf !== null
                    ? '<form class="group-event-cancel" method="post" action="' . self::e($basePath->prepend($groupPath)) . '">'
                        . self::csrf($csrf) . '<input type="hidden" name="action" value="cancel_event">'
                        . '<input type="hidden" name="event_id" value="' . self::e($eventId) . '">'
                        . '<button class="fx-btn fx-btn--danger" type="submit">Etkinliği iptal et</button></form>'
                    : '')
                . '</div></article>';
        }
        if ($eventRows === '') {
            $eventRows = '<div class="group-events-empty"><strong>Yaklaşan etkinlik yok.</strong>'
                . '<span>Bir etkinlik oluşturulduğunda burada görünür.</span></div>';
        }
        $eventCreateForm = '';
        if ($canManage && $csrf !== null) {
            $eventCreateForm = '<details class="group-event-create"><summary>Etkinlik oluştur</summary>'
                . '<form method="post" action="' . self::e($basePath->prepend($groupPath)) . '">'
                . self::csrf($csrf) . '<input type="hidden" name="action" value="create_event">'
                . '<label>Etkinlik adı<input name="title" maxlength="120" required></label>'
                . '<label>Başlangıç (' . self::e($timezone) . ')<input type="datetime-local" name="starts_at" required></label>'
                . '<label>Bitiş (' . self::e($timezone) . ') · isteğe bağlı<input type="datetime-local" name="ends_at"></label>'
                . '<label>Konum veya bağlantı<input name="location" maxlength="240" placeholder="Toplantı yeri veya çevrimiçi bağlantı"></label>'
                . '<label>Açıklama<textarea name="description" maxlength="4000" rows="4" required></textarea></label>'
                . '<button class="fx-btn fx-btn--primary" type="submit">Etkinliği yayınla</button></form></details>';
        }
        $eventsPanel = '<section id="group-events" class="surface-panel group-events-panel" aria-labelledby="group-events-title">'
            . '<div class="group-events-heading"><div><h2 id="group-events-title">Yaklaşan etkinlikler</h2>'
            . '<p>Toplulukla buluşma ve etkinlik planları</p></div><span>' . count($events) . '</span></div>'
            . '<div class="group-event-list">' . $eventRows . '</div>' . $eventCreateForm . '</section>';
        $pinnedDiscussionRows = '';
        $recentDiscussionRows = '';
        foreach ($discussions as $discussion) {
            $authorPath = self::e(ProfileHtml::memberPath($basePath, $discussion->authorUsername));
            $authorName = self::e($discussion->authorUsername);
            $authorInitial = self::e(self::initial($discussion->authorUsername));
            $authorAvatar = '<a class="group-discussion-avatar-link" data-member-hovercard-trigger data-member-username="' . $authorName
                . '" href="' . $authorPath . '" aria-label="' . $authorName . ' profilini aç"><span class="group-discussion-avatar group-discussion-avatar-frame" aria-hidden="true">'
                . '<img data-member-avatar-image src="' . $authorPath . '/avatar" alt="" loading="lazy" decoding="async">'
                . '<span class="group-discussion-avatar group-discussion-avatar--fallback" data-avatar-fallback>' . $authorInitial . '</span></span></a>';
            $authorLink = '<a class="group-discussion-author" data-member-hovercard-trigger data-member-username="' . $authorName
                . '" href="' . $authorPath . '">' . $authorName . '</a>';
            $discussionRow = '<article class="group-discussion-row' . ($discussion->pinned ? ' is-pinned' : '') . '">' . $authorAvatar . '<div class="group-discussion-content">'
                . '<div class="group-discussion-meta"><span>' . $authorLink . ' · ' . ($discussion->pinned ? 'SABİTLENMİŞ' : 'TARTIŞMA') . '</span><time datetime="'
                . self::e($discussion->createdAt->format(DATE_ATOM)) . '">' . self::e($discussion->createdAt->format('d.m.Y')) . '</time></div>'
                . '<h3><a href="#group-discussions">' . self::e($discussion->title) . '</a></h3><p>' . nl2br(self::e($discussion->body), false) . '</p>'
                . '<div class="group-discussion-footer"><span>' . $discussion->replyCount . ' yanıt</span>'
                . ($discussion->lastReply !== null ? '<span>Son yanıt: ' . self::e((string)$discussion->lastReplyAuthor) . ' · ' . self::e(mb_strimwidth($discussion->lastReply, 0, 110, '…')) . '</span>' : '<span>Henüz yanıt yok</span>')
                . '</div>';
            if ($canManage && $csrf !== null) {
                $discussionRow .= '<form class="group-discussion-pin" method="post" action="' . self::e($basePath->prepend($groupPath)) . '">'
                    . self::csrf($csrf) . '<input type="hidden" name="action" value="pin_discussion"><input type="hidden" name="discussion_id" value="'
                    . self::e($discussion->discussionId->value()) . '"><input type="hidden" name="pinned" value="' . ($discussion->pinned?'0':'1') . '">'
                    . '<button class="fx-btn" type="submit">' . ($discussion->pinned?'Sabitlemeyi kaldır':'Tartışmayı sabitle') . '</button></form>';
            }
            if ($canRespondToEvents && $csrf !== null) {
                $discussionRow .= '<details class="group-discussion-reply"><summary>Yanıt yaz</summary><form method="post" action="'
                    . self::e($basePath->prepend($groupPath)) . '">' . self::csrf($csrf)
                    . '<input type="hidden" name="action" value="reply_discussion"><input type="hidden" name="discussion_id" value="'
                    . self::e($discussion->discussionId->value()) . '"><label>Yanıtın<textarea name="body" maxlength="6000" rows="3" required></textarea></label>'
                    . '<button class="fx-btn fx-btn--primary" type="submit">Yanıtı gönder</button></form></details>';
            }
            $discussionRow .= '</div></article>';
            if ($discussion->pinned) {
                $pinnedDiscussionRows .= $discussionRow;
            } else {
                $recentDiscussionRows .= $discussionRow;
            }
        }
        if ($pinnedDiscussionRows === '') {
            $pinnedDiscussionRows = '<div class="group-discussions-empty"><strong>Sabit konu bulunmuyor.</strong><span>Topluluk için önemli bir tartışmayı moderatörler sabitleyebilir.</span></div>';
        }
        if ($recentDiscussionRows === '') {
            $recentDiscussionRows = '<div class="group-discussions-empty"><strong>Henüz yeni tartışma yok.</strong><span>İlk soruyu veya fikri paylaşarak konuşmayı başlat.</span></div>';
        }
        $discussionCreate = '';
        if ($canRespondToEvents && $csrf !== null) {
            $discussionCreate = '<details class="group-discussion-create"><summary>Yeni tartışma başlat</summary><form method="post" action="'
                . self::e($basePath->prepend($groupPath)) . '">' . self::csrf($csrf)
                . '<input type="hidden" name="action" value="create_discussion"><label>Başlık<input name="title" maxlength="160" required></label>'
                . '<label>Mesajın<textarea name="body" maxlength="12000" rows="5" required></textarea></label>'
                . '<button class="fx-btn fx-btn--primary" type="submit">Tartışmayı yayınla</button></form></details>';
        }
        $pinnedPanel = '<section class="surface-panel group-discussions-panel group-pinned-discussion" aria-labelledby="group-pinned-title">'
            . '<header class="group-discussions-heading"><div><h2 id="group-pinned-title">Sabit Konu</h2><p>Topluluğun öne çıkan ve önemli başlığı</p></div><span aria-label="Sabit konu sayısı">'
            . count(array_filter($discussions, static fn (CommunityGroupDiscussion $item): bool => $item->pinned)) . '</span></header>'
            . '<div class="group-discussion-list">' . $pinnedDiscussionRows . '</div></section>';
        $discussionsPanel = $pinnedPanel . '<section id="group-discussions" class="surface-panel group-discussions-panel" aria-labelledby="group-discussions-title">'
            . '<header class="group-discussions-heading"><div><h2 id="group-discussions-title">Son Tartışmalar</h2><p>Topluluk üyelerinin güncel konuşmaları</p></div><span>'
            . count(array_filter($discussions, static fn (CommunityGroupDiscussion $item): bool => !$item->pinned)) . '</span></header>'
            . '<div class="group-discussion-list">' . $recentDiscussionRows . '</div>' . $discussionCreate . '</section>';
        $discussionMessageCount = array_sum(array_map(static fn (CommunityGroupDiscussion $item): int => 1 + $item->replyCount, $discussions));
        $stateLabel = $group->isActive() ? 'Etkin topluluk' : 'Arşivlenmiş grup';
        $body = '<section class="community-group-page group-detail-page discovery-page community-group-detail-modern">'
            . '<header class="community-group-detail-hero">'
            . ($group->coverPath !== null ? '<img class="community-group-detail-cover" src="' . self::e($basePath->prepend('/groups/' . rawurlencode($group->groupId->value()) . '/cover')) . '" alt="" aria-hidden="true">' : '')
            . '<div class="community-group-detail-brand">'
            . ($group->iconPath !== null
                ? '<img class="community-group-detail-mark community-group-detail-icon" src="' . self::e($basePath->prepend('/groups/' . rawurlencode($group->groupId->value()) . '/icon')) . '" alt="">'
                : '<span class="community-group-detail-mark" aria-hidden="true">' . self::e(self::initial($group->name)) . '</span>')
            . '<div><span class="forum-eyebrow">TOPLULUK GRUBU</span><h1>' . self::e($group->name) . '</h1>'
            . '<p>' . self::e($group->tagline !== '' ? $group->tagline : $group->description) . '</p>'
            . '<div class="community-group-detail-badges"><span>' . self::e($stateLabel) . '</span><span>'
            . self::e(self::joinPolicyLabel($group->joinPolicy)) . '</span><span>' . $group->activeMemberCount . ' aktif üye</span></div>'
            . '<div class="community-group-detail-actions">' . $manageBadge . $joinAction . '</div></div></div>'
            . '<div class="community-group-detail-hero-count"><strong>' . $group->activeMemberCount . '</strong><span>Topluluk üyesi</span></div></header>'
            . '<nav class="community-group-detail-tabs" aria-label="Grup bölümleri"><a href="#group-discussions">Tartışmalar <span>' . count($discussions) . '</span></a><a href="#group-members">Üyeler <span>' . $group->activeMemberCount . '</span></a><a href="#group-about">Hakkında</a>'
            . '<a href="#group-events">Etkinlikler <span>' . count($events) . '</span></a></nav>'
            . '<nav class="breadcrumb" aria-label="İçerik yolu"><a href="' . self::e($basePath->prepend('/')) . '">Ana Sayfa</a><span aria-hidden="true">›</span>'
            . '<a href="' . self::e($basePath->prepend('/groups')) . '">Gruplar</a><span aria-hidden="true">›</span><span>' . self::e($group->name) . '</span></nav>' . $notice
            . '<div class="group-detail-grid"><div class="community-group-detail-main">' . $discussionsPanel . '<section id="group-about" class="surface-panel group-about">'
            . '<header><span aria-hidden="true">✦</span><div><h2>Topluluk hakkında</h2><p>Grubun amacı ve katılım koşulları</p></div></header>'
            . '<div class="group-description">' . nl2br(self::e($group->description), false) . '</div><dl>'
            . self::fact('Üyelik politikası', self::joinPolicyLabel($group->joinPolicy))
            . self::fact('Aktif üye', (string) $group->activeMemberCount)
            . self::fact('Oluşturulma', $group->createdAt->format('d.m.Y'))
            . ($canManage ? self::fact('Onay bekleyen', (string) $group->pendingMemberCount) : '') . '</dl></section>'
            . '<section id="group-members" class="surface-panel group-members"><div class="group-members-head"><div><h2>Topluluk üyeleri</h2>'
            . '<p>' . ($canManage ? 'Aktif ve onay bekleyen üyelikleri yönet.' : 'Bu gruptaki aktif ve bekleyen üyeler.') . '</p></div>'
            . '<span>' . $group->activeMemberCount . ' üye</span></div><div class="group-member-list">' . $memberRows . '</div></section></div>'
            . '<aside class="community-group-detail-aside"><section class="surface-panel"><h2>Grup bilgileri</h2><dl>'
            . self::fact('Durum', $stateLabel) . self::fact('Katılım', self::joinPolicyLabel($group->joinPolicy))
            . self::fact('Konu', (string) count($discussions)) . self::fact('Mesaj', (string) $discussionMessageCount)
            . self::fact('Üye sayısı', (string) $group->activeMemberCount) . self::fact('Kuruluş', $group->createdAt->format('d.m.Y'))
            . '</dl></section>' . $staffPanel . $eventsPanel . $settingsPanel . '<section class="surface-panel"><h2>Birlikte büyüyün</h2><p>Grubun kurallarını ve üyelik beklentilerini katılmadan önce incele.</p>'
            . $joinAction . '</section></aside></div></section>';

        return ProfileHtml::page(
            $group->name,
            $body,
            $basePath,
            breadcrumbs: new BreadcrumbTrail([]),
            authenticated: $authenticated,
            viewerId: $viewerId,
            staffAuthorizer: $staffAuthorizer,
        );
    }

    private static function groupCard(CommunityGroup $group, BasePath $basePath): string
    {
        $href = self::e($basePath->prepend('/groups/' . rawurlencode($group->groupId->value())));
        return '<article class="group-card"><a class="group-card-mark" href="' . $href . '" aria-hidden="true">'
            . self::e(self::initial($group->name)) . '</a><div class="group-card-copy"><div class="group-card-title">'
            . '<h2><a href="' . $href . '">' . self::e($group->name) . '</a></h2><span>'
            . self::e(self::joinPolicyLabel($group->joinPolicy)) . '</span></div>'
            . '<p>' . self::e($group->tagline) . '</p><div class="group-card-meta"><strong>'
            . $group->activeMemberCount . ' üye</strong><span>Güncelleme '
            . self::e($group->updatedAt->format('d.m.Y')) . '</span></div></div></article>';
    }

    private static function membershipLabel(CommunityGroupMember $membership): string
    {
        if ($membership->state === 'pending') {
            return 'Onay bekliyor';
        }
        return self::roleLabel($membership->roleKey);
    }

    private static function roleLabel(string $role): string
    {
        return match ($role) {
            'owner' => 'Sahip',
            'moderator' => 'Moderatör',
            default => 'Üye',
        };
    }

    private static function joinPolicyLabel(string $policy): string
    {
        return match ($policy) {
            'open' => 'Açık katılım',
            'closed' => 'Kapalı',
            default => 'Onaylı katılım',
        };
    }

    private static function pagination(
        string $path,
        ?string $query,
        int $page,
        bool $hasMore,
        BasePath $basePath,
    ): string {
        if ($page === 1 && !$hasMore) {
            return '';
        }
        $html = '<nav class="surface-pagination" aria-label="Grup sayfaları">';
        if ($page > 1) {
            $html .= '<a href="' . self::e(self::pageUrl($path, $query, $page - 1, $basePath)) . '">← Önceki</a>';
        }
        $html .= '<span aria-current="page">Sayfa ' . $page . '</span>';
        if ($hasMore) {
            $html .= '<a href="' . self::e(self::pageUrl($path, $query, $page + 1, $basePath)) . '">Sonraki →</a>';
        }
        return $html . '</nav>';
    }

    private static function pageUrl(string $path, ?string $query, int $page, BasePath $basePath): string
    {
        $params = ['page'=>$page];
        if ($query !== null && $query !== '') {
            $params['q'] = $query;
        }
        return $basePath->prepend($path . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
    }

    private static function fact(string $label, string $value): string
    {
        return '<div><dt>' . self::e($label) . '</dt><dd>' . self::e($value) . '</dd></div>';
    }

    private static function csrf(string $token): string
    {
        return '<input type="hidden" name="_csrf" value="' . self::e($token) . '">';
    }

    private static function initial(string $value): string
    {
        $value = trim($value);
        return $value === '' ? '?' : mb_strtoupper(mb_substr($value, 0, 1));
    }

    private static function monthLabel(\DateTimeImmutable $date): string
    {
        return [
            1=>'Oca',2=>'Şub',3=>'Mar',4=>'Nis',5=>'May',6=>'Haz',
            7=>'Tem',8=>'Ağu',9=>'Eyl',10=>'Eki',11=>'Kas',12=>'Ara',
        ][(int) $date->format('n')];
    }

    private static function memberAvatar(string $username, BasePath $basePath, string $class): string
    {
        $initial = self::e(self::initial($username));
        $src = self::e(ProfileHtml::memberPath($basePath, $username) . '/avatar');
        return '<span class="' . $class . ' group-member-avatar-frame" aria-hidden="true">'
            . '<img data-member-avatar-image src="' . $src . '" alt="" loading="lazy" decoding="async">'
            . '<span data-avatar-fallback>' . $initial . '</span></span>';
    }

    private static function e(string $value): string
    {
        return ProfileHtml::escape($value);
    }
}
