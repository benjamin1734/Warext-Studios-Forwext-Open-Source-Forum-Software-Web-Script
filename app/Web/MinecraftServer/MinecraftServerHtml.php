<?php

declare(strict_types=1);

namespace Forwext\App\Web\MinecraftServer;

use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\App\Web\Forum\ForumCommunityHeroHtml;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Minecraft\Server\MinecraftServer;
use Forwext\Core\Minecraft\Server\MinecraftServerDirectorySummary;
use Forwext\Core\Minecraft\Server\MinecraftServerClaim;
use Forwext\Core\Minecraft\Server\MinecraftServerSeason;
use Forwext\Core\Minecraft\Server\MinecraftServerStatistics;
use Forwext\Core\Minecraft\Server\MinecraftServerTeamMember;
use Forwext\Core\Minecraft\Server\MinecraftServerUpdate;
use Forwext\Core\Minecraft\Server\MinecraftServerVoteIntegration;
use Forwext\Core\Minecraft\Server\MinecraftServerVoteSummary;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbTrail;

final class MinecraftServerHtml
{
    /** @param list<MinecraftServer> $servers */
    public static function directory(
        array $servers,
        BasePath $basePath,
        bool $authenticated,
        ?string $query,
        ?string $edition,
        int $page,
        bool $hasMore,
        bool $canCreate = false,
        ?MinecraftServerDirectorySummary $summary = null,
        array $popularGameModes = [],
        string $sort = 'recommended',
        ?string $viewerId = null,
        ?PermissionAuthorizer $staffAuthorizer = null,
    ): string {
        $summary ??= new MinecraftServerDirectorySummary(count($servers), 0, 0, [
            'java' => count(array_filter($servers, static fn (MinecraftServer $s): bool => $s->edition === 'java')),
            'bedrock' => count(array_filter($servers, static fn (MinecraftServer $s): bool => $s->edition === 'bedrock')),
            'crossplay' => count(array_filter($servers, static fn (MinecraftServer $s): bool => $s->edition === 'crossplay')),
        ]);
        $rows = '';
        foreach ($servers as $server) {
            $rows .= self::directoryRow($server, $basePath);
        }
        if ($rows === '') {
            $rows = '<div class="surface-empty minecraft-server-empty"><strong>Sunucu bulunamadı.</strong>'
                . '<span>Filtreyi değiştir veya daha sonra tekrar kontrol et.</span></div>';
        }

        $counts = $summary->editionCounts;
        $tabs = '<nav class="server-directory-tabs" aria-label="Sunucu sürümü">'
            . self::tab('Tümü', null, $edition, $query, $sort, $basePath, $summary->totalServers)
            . self::tab('Java', 'java', $edition, $query, $sort, $basePath, $counts['java'])
            . self::tab('Bedrock', 'bedrock', $edition, $query, $sort, $basePath, $counts['bedrock'])
            . self::tab('Crossplay', 'crossplay', $edition, $query, $sort, $basePath, $counts['crossplay'])
            . '</nav>';

        $form = '<form class="server-directory-search" action="' . self::e($basePath->prepend('/servers')) . '" method="get">'
            . '<label class="server-directory-search-field"><span class="sr-only">Sunucu adı, açıklama, adres veya oyun modu ara</span>'
            . '<span aria-hidden="true">⌕</span><input type="search" name="q" maxlength="120" value="'
            . self::e($query ?? '') . '" placeholder="Sunucu adı, açıklama veya oyun modu ara..." autocomplete="off"></label>';
        if ($edition !== null) {
            $form .= '<input type="hidden" name="edition" value="' . self::e($edition) . '">';
        }
        $form .= '<label class="server-directory-sort"><span class="sr-only">Sıralama</span><select name="sort">'
            . self::option('recommended', 'Öne çıkanlar', $sort)
            . self::option('players', 'Oyuncu sayısı', $sort)
            . self::option('recent', 'Son güncellenen', $sort)
            . '</select></label><button class="fx-btn fx-btn--primary" type="submit">Ara</button></form>';

        $pagination = self::pagination($page, $hasMore, $query, $edition, $sort, $basePath);
        $createAction = $canCreate
            ? '<a class="fx-btn server-directory-add" href="' . self::e($basePath->prepend('/servers/manage')) . '">＋ Sunucu ekle</a>'
            : '';
        $heroActions = '';
        $hero = ForumCommunityHeroHtml::render(
            $basePath,
            'En iyi oyun sunucularını keşfedin.',
            'Topluluk tarafından paylaşılan Minecraft sunucularını karşılaştır, oyun tarzına uygun dünyayı bul ve yeni oyuncularla tanış.',
            [
                ['label' => 'Yayımlanmış sunucu', 'value' => $summary->totalServers],
                ['label' => 'Şu an çevrimiçi', 'value' => $summary->onlineServers],
                ['label' => 'Bilinen oyuncu', 'value' => $summary->knownOnlinePlayers],
            ],
            true,
            $heroActions,
            [
                ['eyebrow' => 'OYNA · KEŞFET · TOPLULUK', 'title' => 'En iyi oyun sunucularını keşfedin.', 'intro' => 'Topluluk tarafından paylaşılan Minecraft sunucularını karşılaştır, oyun tarzına uygun dünyayı bul ve yeni oyuncularla tanış.', 'stats' => [
                    ['label' => 'Yayımlanmış sunucu', 'value' => $summary->totalServers], ['label' => 'Şu an çevrimiçi', 'value' => $summary->onlineServers], ['label' => 'Bilinen oyuncu', 'value' => $summary->knownOnlinePlayers],
                ]],
                ['eyebrow' => 'OYUN TARZINI SEÇ · DÜNYANI BUL', 'title' => 'Oyun tarzına uygun dünyayı bul.', 'intro' => 'Java, Bedrock ve crossplay seçeneklerini incele; sunucu ayrıntılarını ve güncel oyuncu durumunu karşılaştır.', 'stats' => [
                    ['label' => 'Java Edition', 'value' => $counts['java']], ['label' => 'Bedrock Edition', 'value' => $counts['bedrock']], ['label' => 'Crossplay', 'value' => $counts['crossplay']],
                ]],
                ['eyebrow' => 'KATIL · PAYLAŞ · BİRLİKTE OYNA', 'title' => 'Topluluk sunucularını karşılaştır.', 'intro' => 'Sunucu etiketlerini ve oyun modlarını keşfet; sana uygun topluluğa katıl veya kendi sunucunu listele.', 'stats' => [
                    ['label' => 'Toplam sunucu', 'value' => $summary->totalServers], ['label' => 'Çevrimiçi sunucu', 'value' => $summary->onlineServers], ['label' => 'Oyuncu', 'value' => $summary->knownOnlinePlayers],
                ]],
            ],
        );
        $body = '<section class="minecraft-server-page server-directory-page discovery-page">'
            . $hero
            . '<nav class="server-directory-breadcrumbs" aria-label="İçerik yolu"><a href="' . self::e($basePath->prepend('/'))
            . '">Ana sayfa</a><span aria-hidden="true">›</span><span>Sunucular</span></nav>'
            . '<div id="server-directory" class="server-directory-layout"><div class="server-directory-main">'
            . (($createAction !== '') ? '<div class="server-directory-page-actions">' . $createAction . '</div>' : '')
            . '<section class="surface-panel server-directory-controls">' . $tabs . $form . '</section>'
            . '<div class="server-directory-results-head"><div><h2>Sunucuları keşfet</h2><p>'
            . ($hasMore ? count($servers) . ' sunucu listeleniyor · Sayfa ' . $page : count($servers) . ' sunucu listeleniyor')
            . '</p></div><span class="server-directory-online-count"><i aria-hidden="true"></i>'
            . $summary->onlineServers . ' çevrimiçi</span></div>'
            . '<section class="server-directory-results" aria-label="Sunucu sonuçları">' . $rows . '</section>' . $pagination
            . '</div><aside class="server-directory-sidebar">'
            . '<section class="surface-panel server-directory-side-card"><header><h2>Sunucu kategorileri</h2></header><nav aria-label="Sunucu kategorileri">'
            . self::sideCategory('Tümü', null, $edition, $query, $sort, $basePath, $summary->totalServers, 'all')
            . self::sideCategory('Java Edition', 'java', $edition, $query, $sort, $basePath, $counts['java'], 'java')
            . self::sideCategory('Bedrock Edition', 'bedrock', $edition, $query, $sort, $basePath, $counts['bedrock'], 'bedrock')
            . self::sideCategory('Crossplay', 'crossplay', $edition, $query, $sort, $basePath, $counts['crossplay'], 'crossplay')
            . '</nav></section>'
            . '<section class="surface-panel server-directory-side-card"><header><h2>Popüler oyun modları</h2></header><div class="server-directory-tags">';
        if ($popularGameModes === []) {
            $body .= '<p class="muted">Oyun modu etiketi eklenmiş sunucu bulunmuyor.</p>';
        } else {
            foreach ($popularGameModes as $mode) {
                $body .= '<a href="' . self::e(self::queryPath($mode['gameMode'], $edition, $sort, $basePath)) . '">'
                    . self::e($mode['gameMode']) . '<span>' . $mode['serverCount'] . '</span></a>';
            }
        }
        $body .= '</div></section><section class="surface-panel server-directory-side-card server-directory-stats">'
            . '<header><h2>Sunucu istatistikleri</h2></header><dl>'
            . '<div><dt>Yayımlanmış sunucu</dt><dd>' . $summary->totalServers . '</dd></div>'
            . '<div><dt>Çevrimiçi sunucu</dt><dd>' . $summary->onlineServers . '</dd></div>'
            . '<div><dt>Java Edition</dt><dd>' . $counts['java'] . '</dd></div>'
            . '<div><dt>Bedrock Edition</dt><dd>' . $counts['bedrock'] . '</dd></div>'
            . '<div><dt>Crossplay</dt><dd>' . $counts['crossplay'] . '</dd></div></dl></section>'
            . ((!$authenticated)
                ? '<section class="surface-panel server-directory-submit"><span aria-hidden="true">＋</span><div><strong>Sunucu mu eklemek istiyorsun?</strong>'
                    . '<p>Toplulukla paylaş, yeni oyunculara ulaş.</p></div>'
                    . '<a class="fx-btn fx-btn--primary" href="' . self::e($basePath->prepend('/login')) . '">Giriş yapıp sunucu ekle</a>'
                    . '</section>'
                : '')
            . '</aside></div></section>';

        return ProfileHtml::page(
            'Minecraft Sunucuları',
            $body,
            $basePath,
            authenticated: $authenticated,
            viewerId: $viewerId,
            staffAuthorizer: $staffAuthorizer,
            breadcrumbs: new BreadcrumbTrail([]),
        );
    }

    public static function detail(
        MinecraftServer $server,
        BasePath $basePath,
        bool $authenticated,
        bool $canManage = false,
        bool $canClaim = false,
        ?MinecraftServerVoteSummary $voteSummary = null,
        bool $canVote = false,
        ?string $csrf = null,
        ?string $voteStatus = null,
        ?string $viewerId = null,
        ?PermissionAuthorizer $staffAuthorizer = null,
    ): string
    {
        $status = self::statusLabel($server);
        $verified = $server->verified()
            ? '<span class="minecraft-server-verified">Doğrulandı</span>'
            : '<span class="minecraft-server-unverified">Doğrulanmadı</span>';
        $players = self::players($server);
        $website = self::safeExternal($server->websiteUrl);
        $discord = self::safeExternal($server->discordUrl);

        $votePanel = '';
        if ($voteSummary !== null) {
            $notice = match ($voteStatus) {
                'recorded' => '<div class="surface-notice" role="status">Oy kaydedildi.</div>',
                'already' => '<div class="surface-notice" role="status">Bugün bu sunucuya zaten oy verdin.</div>',
                default => '',
            };
            $voteAction = '';
            if ($canVote && $csrf !== null) {
                $voteAction = '<form action="'
                    . self::e($basePath->prepend('/servers/' . rawurlencode($server->serverId->value()) . '/vote'))
                    . '" method="post"><input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                    . '<button class="fx-btn fx-btn--primary" type="submit">Bugün oy ver</button></form>';
            } elseif ($voteSummary->votedToday) {
                $voteAction = '<span class="minecraft-vote-state is-done">Bugünkü oyun kaydedildi</span>';
            } elseif (!$authenticated) {
                $voteAction = '<a class="fx-btn" href="' . self::e($basePath->prepend('/login')) . '">Oy vermek için giriş yap</a>';
            } else {
                $voteAction = '<span class="minecraft-vote-state">Oy verme iznin bulunmuyor</span>';
            }

            $votePanel = $notice . '<section class="surface-panel minecraft-server-vote-panel"><div>'
                . '<span class="forum-eyebrow">TOPLULUK OYU</span><h2>' . $voteSummary->totalVotes . ' oy</h2>'
                . '<p>Son 30 gün: <strong>' . $voteSummary->votesLast30Days . '</strong>. '
                . 'Her hesap aynı sunucuya UTC gününde bir kez oy verebilir.</p></div>'
                . '<div class="minecraft-server-vote-action">' . $voteAction . '</div></section>';
        }

        $serverPath = '/servers/' . rawurlencode($server->serverId->value());
        $editionLabel = match ($server->edition) {
            'java' => 'Java Edition',
            'bedrock' => 'Bedrock Edition',
            default => 'Crossplay',
        };
        $chips = '<span>' . self::e($editionLabel) . '</span>';
        if ($server->gameMode !== '') {
            $chips .= '<span>' . self::e($server->gameMode) . '</span>';
        }
        if ($server->versionLabel !== '') {
            $chips .= '<span>' . self::e($server->versionLabel) . '</span>';
        }
        $copyButton = '<div class="minecraft-server-copy" data-minecraft-server-copy>'
            . '<code data-minecraft-server-address>' . self::e($server->address()) . '</code>'
            . '<button class="fx-btn fx-btn--primary" type="button" data-minecraft-server-copy-button>Adresi kopyala</button>'
            . '<span class="sr-only" role="status" aria-live="polite" data-minecraft-server-copy-status></span></div>';
        $nav = '<nav class="minecraft-server-detail-nav" aria-label="Sunucu sayfaları">'
            . '<span aria-current="page">Genel bakış</span>'
            . '<a href="' . self::e($basePath->prepend($serverPath . '/updates')) . '">Güncellemeler</a>'
            . '<a href="' . self::e($basePath->prepend($serverPath . '/team')) . '">Yetkili kadrosu</a>'
            . '<a href="' . self::e($basePath->prepend($serverPath . '/stats')) . '">İstatistikler</a></nav>';
        $about = '<section class="surface-panel minecraft-server-about"><header><span aria-hidden="true">▤</span>'
            . '<h2>Sunucu hakkında</h2></header><div class="minecraft-server-about-copy">'
            . nl2br(self::e($server->description), false) . '</div>';
        if ($server->motd !== null && trim($server->motd) !== '') {
            $about .= '<div class="minecraft-server-motd"><strong>Sunucu mesajı</strong><span>'
                . self::e($server->motd) . '</span></div>';
        }
        $about .= '</section>';
        $sideLinks = '<a href="' . self::e($basePath->prepend($serverPath . '/updates')) . '">'
            . '<span>Sunucu güncellemeleri</span><b aria-hidden="true">→</b></a>'
            . '<a href="' . self::e($basePath->prepend($serverPath . '/team')) . '">'
            . '<span>Yetkili kadrosu</span><b aria-hidden="true">→</b></a>'
            . '<a href="' . self::e($basePath->prepend($serverPath . '/stats')) . '">'
            . '<span>Sunucu istatistikleri</span><b aria-hidden="true">→</b></a>';
        $externalLinks = ($website !== null
            ? '<a href="' . self::e($website) . '" rel="nofollow noopener noreferrer">Resmî web sitesi ↗</a>' : '')
            . ($discord !== null
                ? '<a href="' . self::e($discord) . '" rel="nofollow noopener noreferrer">Discord topluluğu ↗</a>' : '');
        if ($externalLinks === '') {
            $externalLinks = '<p>Bu sunucu için harici bağlantı paylaşılmamış.</p>';
        }

        $body = '<section class="minecraft-server-page minecraft-server-detail discovery-page">'
            . '<nav class="minecraft-server-detail-breadcrumb" aria-label="İçerik yolu">'
            . '<a href="' . self::e($basePath->prepend('/')) . '">Ana sayfa</a><span aria-hidden="true">›</span>'
            . '<a href="' . self::e($basePath->prepend('/servers')) . '">Minecraft sunucuları</a>'
            . '<span aria-hidden="true">›</span><span aria-current="page">' . self::e($server->name) . '</span></nav>'
            . '<header class="minecraft-server-detail-hero minecraft-server-detail-hero--' . self::e($server->edition) . '">'
            . '<div class="minecraft-server-detail-banner" aria-hidden="true"><span>' . self::e(strtoupper($server->edition)) . '</span></div>'
            . '<div class="minecraft-server-detail-identity"><span class="minecraft-server-detail-mark" aria-hidden="true">'
            . self::e(self::initial($server->name)) . '</span><div class="minecraft-server-detail-name">'
            . '<span class="forum-eyebrow">' . self::e($editionLabel) . '</span><h1>' . self::e($server->name) . '</h1>'
            . '<p>' . self::e($server->summary) . '</p><div class="minecraft-server-detail-chips">' . $chips . '</div></div>'
            . '<div class="minecraft-server-detail-hero-aside"><span class="server-directory-status"><i aria-hidden="true"></i>'
            . self::e($status) . '</span><span class="minecraft-server-verified-state">' . $verified . '</span>'
            . '<span class="minecraft-server-detail-player-count"><strong>' . self::e($players) . '</strong><small>'
            . ($server->maxPlayers !== null ? ' / ' . $server->maxPlayers : '') . ' oyuncu</small></span></div></div>'
            . '<div class="minecraft-server-detail-hero-join">' . $copyButton . '</div></header>'
            . $nav . '<div class="minecraft-server-detail-layout"><div class="minecraft-server-detail-main">'
            . $votePanel . '<section class="surface-panel minecraft-server-overview"><header><span aria-hidden="true">▦</span>'
            . '<h2>Hızlı bilgiler</h2></header><dl>'
            . self::fact('Sunucu durumu', $status)
            . self::fact('Oyun sürümü', $server->versionLabel !== '' ? $server->versionLabel : 'Belirtilmedi')
            . self::fact('Oyun modu', $server->gameMode !== '' ? $server->gameMode : 'Belirtilmedi')
            . self::fact('Oyuncu sayısı', $players . ($server->maxPlayers !== null ? ' / ' . $server->maxPlayers : ''))
            . self::fact('Bağlantı türü', $editionLabel)
            . self::fact('Gecikme', $server->latencyMs === null ? 'Ölçüm yok' : $server->latencyMs . ' ms')
            . '</dl></section>' . $about . '</div><aside class="minecraft-server-detail-sidebar">'
            . '<section class="surface-panel minecraft-server-join-card"><header><span aria-hidden="true">◈</span><h2>Sunucuya katıl</h2></header>'
            . $copyButton . '<div class="minecraft-server-join-facts"><span><small>Sürüm</small><b>'
            . self::e($server->versionLabel !== '' ? $server->versionLabel : 'Belirtilmedi') . '</b></span>'
            . '<span><small>Oyuncular</small><b>' . self::e($players)
            . ($server->maxPlayers !== null ? ' / ' . $server->maxPlayers : '') . '</b></span></div>'
            . '<div class="minecraft-server-join-status"><span><small>Durum</small><b>' . self::e($status)
            . '</b></span><span><small>Platform</small><b>' . self::e($editionLabel) . '</b></span></div></section>'
            . '<section class="surface-panel minecraft-server-quicklinks"><header><span aria-hidden="true">↗</span><h2>Sunucu bölümleri</h2></header>'
            . '<nav aria-label="Sunucu bölümleri">' . $sideLinks . '</nav></section>'
            . '<section class="surface-panel minecraft-server-external-links"><header><h2>Bağlantılar</h2></header>'
            . $externalLinks . '</section>';
        if ($canManage) {
            $body .= '<a class="fx-btn fx-btn--primary minecraft-server-manage-link" href="'
                . self::e($basePath->prepend($serverPath . '/edit')) . '">Sunucuyu yönet</a>';
        } elseif ($canClaim) {
            $body .= '<a class="fx-btn fx-btn--primary minecraft-server-manage-link" href="'
                . self::e($basePath->prepend($serverPath . '/verify')) . '">Sahipliği talep et</a>';
        }
        $body .= '</aside></div></section>';
        $copyScript = '<script src="' . self::e($basePath->prepend('/assets/minecraft-server-copy.js?v=1.0.132')) . '" defer></script>';
        return ProfileHtml::page(
            $server->name, $body, $basePath, authenticated:$authenticated,
            headAssets:$copyScript, breadcrumbs:new BreadcrumbTrail([]),
            viewerId:$viewerId, staffAuthorizer:$staffAuthorizer,
        );
    }

    /**
     * @param list<MinecraftServer> $candidates
     * @param list<MinecraftServer> $comparison
     * @param list<string> $selectedIds
     */
    public static function comparison(
        array $candidates,
        array $comparison,
        array $selectedIds,
        ?string $warning,
        BasePath $basePath,
        bool $authenticated,
        ?string $viewerId = null,
        ?PermissionAuthorizer $staffAuthorizer = null,
    ): string {
        $selected = array_fill_keys($selectedIds, true);
        $options = '';
        foreach ($candidates as $server) {
            $id = $server->serverId->value();
            $options .= '<label class="minecraft-compare-option"><input type="checkbox" name="server[]" value="'
                . self::e($id) . '"' . (isset($selected[$id]) ? ' checked' : '') . '>'
                . '<span class="minecraft-server-icon" aria-hidden="true">' . self::e(self::initial($server->name)) . '</span>'
                . '<span><strong>' . self::e($server->name) . '</strong><small>'
                . self::e(strtoupper($server->edition) . ' · ' . ($server->versionLabel !== '' ? $server->versionLabel : 'Sürüm yok'))
                . '</small></span></label>';
        }
        if ($options === '') {
            $options = '<div class="surface-empty"><strong>Karşılaştırılabilir sunucu bulunmuyor.</strong>'
                . '<span>Yayınlanmış sunucular burada seçilebilir.</span></div>';
        }

        $notice = $warning === null
            ? ''
            : '<div class="surface-notice" role="status">' . self::e($warning) . '</div>';

        $result = '';
        if ($comparison !== []) {
            $cards = '';
            foreach ($comparison as $server) {
                $href = self::e($basePath->prepend('/servers/' . rawurlencode($server->serverId->value())));
                $cards .= '<article class="surface-panel minecraft-compare-card">'
                    . '<header><span class="minecraft-server-icon" aria-hidden="true">' . self::e(self::initial($server->name))
                    . '</span><div><h2><a href="' . $href . '">' . self::e($server->name) . '</a></h2><small>'
                    . self::e($server->address()) . '</small></div></header><dl>'
                    . self::fact('Doğrulama', $server->verified() ? 'Doğrulandı' : 'Doğrulanmadı')
                    . self::fact('Durum', self::statusLabel($server))
                    . self::fact('Oyuncular', self::players($server))
                    . self::fact('Edition', strtoupper($server->edition))
                    . self::fact('Sürüm', $server->versionLabel !== '' ? $server->versionLabel : 'Belirtilmedi')
                    . self::fact('Oyun modu', $server->gameMode !== '' ? $server->gameMode : 'Belirtilmedi')
                    . self::fact('Gecikme', $server->latencyMs === null ? '—' : $server->latencyMs . ' ms')
                    . '</dl></article>';
            }
            $result = '<section class="minecraft-compare-results"><h2>Karşılaştırma</h2>'
                . '<div class="minecraft-compare-grid">' . $cards . '</div></section>';
        }

        $heroActions = '<div class="forum-home-hero-actions"><a class="fx-btn" href="'
            . self::e($basePath->prepend('/servers')) . '">Sunucu dizinine dön</a><a class="fx-btn fx-btn--primary" href="#server-comparison">'
            . 'Sunucuları seç</a></div>';
        $hero = ForumCommunityHeroHtml::render(
            $basePath,
            'Sunucuları yan yana karşılaştır.',
            'İki ile dört yayınlanmış sunucunun sürümünü, çevrimiçi durumunu ve oyuncu ölçümlerini birlikte incele.',
            [
                ['label' => 'Karşılaştırılabilir sunucu', 'value' => count($candidates)],
                ['label' => 'Seçili sunucu', 'value' => count($selectedIds)],
                ['label' => 'Maksimum seçim', 'value' => 4],
            ],
            true,
            $heroActions,
            [
                [
                    'eyebrow' => 'SUNUCU · KARŞILAŞTIR · SEÇ',
                    'title' => 'Sunucuları yan yana karşılaştır.',
                    'intro' => 'İki ile dört yayınlanmış sunucunun sürümünü, çevrimiçi durumunu ve oyuncu ölçümlerini birlikte incele.',
                    'stats' => [
                        ['label' => 'Karşılaştırılabilir sunucu', 'value' => count($candidates)],
                        ['label' => 'Seçili sunucu', 'value' => count($selectedIds)],
                        ['label' => 'Maksimum seçim', 'value' => 4],
                    ],
                ],
                [
                    'eyebrow' => 'SÜRÜM · OYUNCU · DURUM',
                    'title' => 'Aradığın oyun dünyasını bul.',
                    'intro' => 'Sunucuların sürümünü, çevrimiçi durumunu ve oyuncu sayılarını tek görünümde karşılaştır.',
                    'stats' => [
                        ['label' => 'Uygun sunucu', 'value' => count($candidates)],
                        ['label' => 'Karşılaştırma seçimi', 'value' => count($selectedIds)],
                        ['label' => 'Seçim sınırı', 'value' => '4 sunucu'],
                    ],
                ],
                [
                    'eyebrow' => 'KEŞFET · DEĞERLENDİR · KATIL',
                    'title' => 'Topluluğuna uygun sunucuyu seç.',
                    'intro' => 'Oyun modu, edition, sürüm ve gecikme bilgilerini değerlendirerek seçimini yap.',
                    'stats' => [
                        ['label' => 'Yayınlanmış aday', 'value' => count($candidates)],
                        ['label' => 'Seçilen aday', 'value' => count($selectedIds)],
                        ['label' => 'Karşılaştırma sınırı', 'value' => 4],
                    ],
                ],
            ],
        );
        $body = '<section class="minecraft-server-page minecraft-compare-page discovery-page">'
            . $hero
            . $notice
            . '<form id="server-comparison" class="surface-panel minecraft-compare-form" action="'
            . self::e($basePath->prepend('/servers/compare')) . '" method="get">'
            . '<div class="minecraft-compare-form-head"><div><h2>Sunucuları seç</h2>'
            . '<p>En fazla dört sunucu seçebilirsin.</p></div>'
            . '<button class="fx-btn fx-btn--primary" type="submit">Karşılaştır</button></div>'
            . '<div class="minecraft-compare-options">' . $options . '</div></form>'
            . $result . '</section>';

        return ProfileHtml::page(
            'Sunucu Karşılaştırma', $body, $basePath, authenticated:$authenticated,
            viewerId:$viewerId, staffAuthorizer:$staffAuthorizer,
        );
    }

    /** @param list<MinecraftServerSeason> $seasons */
    public static function seasons(
        array $seasons,
        ?string $state,
        int $page,
        bool $hasMore,
        BasePath $basePath,
        bool $authenticated,
        ?string $viewerId = null,
        ?PermissionAuthorizer $staffAuthorizer = null,
    ): string {
        $rows = '';
        foreach ($seasons as $season) {
            $rows .= self::seasonRow($season);
        }
        if ($rows === '') {
            $rows = '<div class="surface-empty minecraft-season-empty"><strong>Sezon bulunmuyor.</strong>'
                . '<span>Bu filtrede yayınlanmış sezon kaydı yok.</span></div>';
        }

        $tabs = '<nav class="surface-tabs minecraft-season-tabs" aria-label="Sezon filtreleri">'
            . self::seasonTab('Tümü', null, $state, $basePath)
            . self::seasonTab('Aktif', 'active', $state, $basePath)
            . self::seasonTab('Yaklaşan', 'upcoming', $state, $basePath)
            . self::seasonTab('Tamamlanan', 'closed', $state, $basePath)
            . '</nav>';

        $pagination = self::seasonPagination($page, $hasMore, $state, $basePath);
        $stateLabel = match ($state) {
            'active' => 'Aktif',
            'upcoming' => 'Yaklaşan',
            'closed' => 'Tamamlanan',
            default => 'Tümü',
        };
        $heroActions = '<div class="forum-home-hero-actions"><a class="fx-btn" href="'
            . self::e($basePath->prepend('/servers')) . '">Sunucu dizinine dön</a><a class="fx-btn fx-btn--primary" href="#server-seasons">'
            . 'Sezonları incele</a></div>';
        $hero = ForumCommunityHeroHtml::render(
            $basePath,
            'Sunucu sezonlarını takip et.',
            'Topluluk sunucularının dönemsel sezonlarını, katılım durumunu ve yaklaşan başlangıçları tek yerde gör.',
            [
                ['label' => 'Bu sayfadaki sezon', 'value' => count($seasons)],
                ['label' => 'Etkin filtre', 'value' => $stateLabel],
                ['label' => 'Sayfa', 'value' => $page],
            ],
            true,
            $heroActions,
            [
                [
                    'eyebrow' => 'SUNUCU · SEZON · TOPLULUK',
                    'title' => 'Sunucu sezonlarını takip et.',
                    'intro' => 'Topluluk sunucularının dönemsel sezonlarını, katılım durumunu ve yaklaşan başlangıçları tek yerde gör.',
                    'stats' => [
                        ['label' => 'Bu sayfadaki sezon', 'value' => count($seasons)],
                        ['label' => 'Etkin filtre', 'value' => $stateLabel],
                        ['label' => 'Sayfa', 'value' => $page],
                    ],
                ],
                [
                    'eyebrow' => 'AKTİF · YAKLAŞAN · TAMAMLANAN',
                    'title' => 'Bir sonraki sezonu keşfet.',
                    'intro' => 'Katılım durumlarını ve tarihleri incele; ilgini çeken sunucu etkinliklerini takip et.',
                    'stats' => [
                        ['label' => 'Listelenen sezon', 'value' => count($seasons)],
                        ['label' => 'Görünüm filtresi', 'value' => $stateLabel],
                        ['label' => 'Geçerli sayfa', 'value' => $page],
                    ],
                ],
                [
                    'eyebrow' => 'KATIL · OYNA · BİRLİKTE GELİŞ',
                    'title' => 'Topluluk etkinliklerine katıl.',
                    'intro' => 'Açık sezonları ve gelecek başlangıçları görerek oyun takvimini planla.',
                    'stats' => [
                        ['label' => 'Görünen sezon', 'value' => count($seasons)],
                        ['label' => 'Sezon durumu', 'value' => $stateLabel],
                        ['label' => 'Sayfa numarası', 'value' => $page],
                    ],
                ],
            ],
        );
        $body = '<section class="minecraft-server-page minecraft-season-page discovery-page">'
            . $hero . $tabs . '<section id="server-seasons" class="surface-panel minecraft-season-list">'
            . $rows . $pagination . '</section></section>';

        return ProfileHtml::page(
            'Sunucu Sezonları', $body, $basePath, authenticated:$authenticated,
            viewerId:$viewerId, staffAuthorizer:$staffAuthorizer,
        );
    }

    /**
     * @param list<MinecraftServerUpdate> $updates
     */
    public static function updates(
        MinecraftServer $server,
        array $updates,
        int $page,
        bool $hasMore,
        BasePath $basePath,
        bool $authenticated,
        ?string $viewerId = null,
        ?PermissionAuthorizer $staffAuthorizer = null,
    ): string {
        $rows = '';
        foreach ($updates as $update) {
            $rows .= '<article class="minecraft-update-row"><header><h2>' . self::e($update->title) . '</h2>'
                . '<time datetime="' . self::e($update->createdAt->format(DATE_ATOM)) . '">'
                . self::e($update->createdAt->format('d.m.Y H:i')) . '</time></header>'
                . '<div>' . nl2br(self::e($update->body), false) . '</div></article>';
        }
        if ($rows === '') {
            $rows = '<div class="surface-empty minecraft-update-empty"><strong>Henüz güncelleme yok.</strong>'
                . '<span>Sunucu ekibi yayınladığında güncellemeler burada görünür.</span></div>';
        }

        $pagination = self::updatePagination($server, $page, $hasMore, $basePath);
        $serverPath = '/servers/' . rawurlencode($server->serverId->value());
        $heroActions = '<div class="forum-home-hero-actions"><a class="fx-btn" href="'
            . self::e($basePath->prepend($serverPath)) . '">' . self::e($server->name) . ' sunucusuna dön</a><a class="fx-btn fx-btn--primary" href="'
            . self::e($basePath->prepend($serverPath . '/stats')) . '">İstatistikleri gör</a></div>';
        $hero = ForumCommunityHeroHtml::render(
            $basePath,
            'Sunucu güncellemeleri',
            $server->name . ' için sunucu sahibi veya yetkili ekip tarafından yayınlanan değişiklikleri takip et.',
            [
                ['label' => 'Bu sayfadaki güncelleme', 'value' => count($updates)],
                ['label' => 'Sayfa', 'value' => $page],
            ],
            true,
            $heroActions,
            [
                [
                    'eyebrow' => 'SUNUCU · GÜNCELLEMELER · TOPLULUK',
                    'title' => 'Sunucu güncellemeleri',
                    'intro' => $server->name . ' için sunucu sahibi veya yetkili ekip tarafından yayınlanan değişiklikleri takip et.',
                    'stats' => [
                        ['label' => 'Bu sayfadaki güncelleme', 'value' => count($updates)],
                        ['label' => 'Sayfa', 'value' => $page],
                    ],
                ],
                [
                    'eyebrow' => 'YENİLİKLER · DUYURULAR · BİLGİ',
                    'title' => 'Sunucudaki son gelişmeleri öğren.',
                    'intro' => 'Sürüm, etkinlik ve sunucu yönetimi duyurularını tarih sırasıyla incele.',
                    'stats' => [
                        ['label' => 'Görünen güncelleme', 'value' => count($updates)],
                        ['label' => 'Sunucu', 'value' => $server->name],
                    ],
                ],
                [
                    'eyebrow' => 'TAKİP ET · HAZIRLAN · OYNA',
                    'title' => 'Bir sonraki değişikliğe hazır ol.',
                    'intro' => 'Güncel duyuruları takip et ve sunucudaki yenilikleri kaçırma.',
                    'stats' => [
                        ['label' => 'Listelenen kayıt', 'value' => count($updates)],
                        ['label' => 'Geçerli sayfa', 'value' => $page],
                    ],
                ],
            ],
        );
        $body = '<section class="minecraft-server-page minecraft-update-page discovery-page">'
            . $hero . '<section id="server-updates" class="surface-panel minecraft-update-list">'
            . $rows . $pagination . '</section></section>';

        return ProfileHtml::page(
            'Güncellemeler · ' . $server->name, $body, $basePath, authenticated:$authenticated,
            viewerId:$viewerId, staffAuthorizer:$staffAuthorizer,
        );
    }

    public static function statistics(
        MinecraftServer $server,
        MinecraftServerStatistics $statistics,
        BasePath $basePath,
        bool $authenticated,
        ?string $viewerId = null,
        ?PermissionAuthorizer $staffAuthorizer = null,
    ): string {
        $maxVotes = max(1, ...array_values($statistics->dailyVotes));
        $trend = '';
        foreach ($statistics->dailyVotes as $day=>$votes) {
            $trend .= '<li><time datetime="' . self::e($day) . '">' . self::e(self::shortDay($day)) . '</time>'
                . '<meter min="0" max="' . $maxVotes . '" value="' . $votes . '">'
                . $votes . '</meter><strong>' . $votes . '</strong></li>';
        }

        $serverPath = '/servers/' . rawurlencode($server->serverId->value());
        $heroActions = '<div class="forum-home-hero-actions"><a class="fx-btn" href="'
            . self::e($basePath->prepend($serverPath)) . '">' . self::e($server->name) . ' sunucusuna dön</a><a class="fx-btn fx-btn--primary" href="'
            . self::e($basePath->prepend($serverPath . '/updates')) . '">Güncellemeleri gör</a></div>';
        $hero = ForumCommunityHeroHtml::render(
            $basePath,
            'Sunucu istatistikleri',
            $server->name . ' için oy geçmişini, güncellemeleri ve çevrimiçi durum ölçümlerini incele.',
            [
                ['label' => 'Toplam oy', 'value' => $statistics->totalVotes],
                ['label' => 'Son 30 gün', 'value' => $statistics->votesLast30Days],
                ['label' => 'Yayınlanan güncelleme', 'value' => $statistics->publishedUpdates],
            ],
            true,
            $heroActions,
            [
                [
                    'eyebrow' => 'SUNUCU · İSTATİSTİK · TOPLULUK',
                    'title' => 'Sunucu istatistikleri',
                    'intro' => $server->name . ' için oy geçmişini, güncellemeleri ve çevrimiçi durum ölçümlerini incele.',
                    'stats' => [
                        ['label' => 'Toplam oy', 'value' => $statistics->totalVotes],
                        ['label' => 'Son 30 gün', 'value' => $statistics->votesLast30Days],
                        ['label' => 'Yayınlanan güncelleme', 'value' => $statistics->publishedUpdates],
                    ],
                ],
                [
                    'eyebrow' => 'OY · AKTİFLİK · DURUM',
                    'title' => 'Topluluğun sunucuya ilgisini gör.',
                    'intro' => 'Oy hareketlerini, oyuncu durumunu ve son güncellemeleri bir arada takip et.',
                    'stats' => [
                        ['label' => 'Toplam destek oyu', 'value' => $statistics->totalVotes],
                        ['label' => 'Aylık oy', 'value' => $statistics->votesLast30Days],
                        ['label' => 'Güncelleme', 'value' => $statistics->publishedUpdates],
                    ],
                ],
                [
                    'eyebrow' => 'KEŞFET · DESTEKLE · TAKİP ET',
                    'title' => 'Sunucu topluluğunu yakından tanı.',
                    'intro' => 'Sunucunun güncel durumunu ve zaman içindeki destek hareketini incele.',
                    'stats' => [
                        ['label' => 'Biriken oy', 'value' => $statistics->totalVotes],
                        ['label' => 'Son ayın oyu', 'value' => $statistics->votesLast30Days],
                        ['label' => 'Yayımlanan yenilik', 'value' => $statistics->publishedUpdates],
                    ],
                ],
            ],
        );
        $body = '<section class="minecraft-server-page minecraft-statistics-page discovery-page">'
            . $hero
            . '<section class="minecraft-stat-grid">'
            . self::statCard('Toplam oy', (string) $statistics->totalVotes)
            . self::statCard('Son 30 gün', (string) $statistics->votesLast30Days)
            . self::statCard('Yayınlanmış güncelleme', (string) $statistics->publishedUpdates)
            . self::statCard('Mevcut oyuncular', self::players($server))
            . self::statCard('Gecikme', $server->latencyMs === null ? '—' : $server->latencyMs . ' ms')
            . self::statCard('Durum', self::statusLabel($server))
            . '</section>'
            . '<section class="surface-panel minecraft-vote-trend"><header><div><h2>30 günlük oy trendi</h2>'
            . '<p>UTC günleri temel alınır. Boş günler sıfır olarak gösterilir.</p></div>'
            . '<span>Son oy: ' . self::e($statistics->lastVoteAt?->format('d.m.Y H:i') ?? '—') . '</span></header>'
            . '<ol>' . $trend . '</ol></section></section>';

        return ProfileHtml::page(
            'İstatistikler · ' . $server->name, $body, $basePath, authenticated:$authenticated,
            viewerId:$viewerId, staffAuthorizer:$staffAuthorizer,
        );
    }

    /**
     * @param list<MinecraftServer> $servers
     * @param list<MinecraftServerClaim> $claims
     * @param array<string,string> $claimantNames
     */
    public static function manageIndex(
        array $servers,
        array $claims,
        array $claimantNames,
        BasePath $basePath,
        string $csrf,
        bool $canCreate,
        ?string $viewerId = null,
        ?PermissionAuthorizer $staffAuthorizer = null,
    ): string {
        $rows = '';
        $published = 0;
        $pending = 0;
        $online = 0;
        foreach ($servers as $server) {
            $published += $server->listingState === 'published' ? 1 : 0;
            $pending += $server->verificationState === 'pending' ? 1 : 0;
            $online += $server->reachability === 'online' ? 1 : 0;
            $id = rawurlencode($server->serverId->value());
            $href = self::e($basePath->prepend(
                '/servers/' . $id . '/edit',
            ));
            // Draft and pending listings are intentionally excluded from the
            // public detail route. Keep their title link inside management so
            // owners never land on a 404 from their own server dashboard.
            $primaryHref = self::e($basePath->prepend(
                $server->listingState === 'published' ? '/servers/' . $id : '/servers/' . $id . '/edit',
            ));
            $statsHref = self::e($basePath->prepend('/servers/' . $id . '/stats'));
            $rows .= '<article class="minecraft-myservers-row"><div class="minecraft-myservers-identity">'
                . '<span class="minecraft-myservers-icon" aria-hidden="true">' . self::e(strtoupper(substr($server->edition, 0, 2))) . '</span>'
                . '<div><a href="' . $primaryHref . '"><strong>' . self::e($server->name) . '</strong></a>'
                . '<span>' . self::e($server->address()) . '</span></div></div>'
                . '<div class="minecraft-myservers-meta"><span class="minecraft-myservers-state">'
                . self::e(self::listingStateLabel($server->listingState)) . '</span><span>'
                . self::e($server->verificationState === 'verified' ? 'Doğrulanmış' : ($server->verificationState === 'pending' ? 'Doğrulama bekliyor' : 'Doğrulanmamış'))
                . '</span><span>' . self::e(self::players($server)) . ' oyuncu</span><span>'
                . self::e($server->versionLabel !== '' ? $server->versionLabel : 'Sürüm belirtilmedi') . '</span>'
                . '<a class="fx-btn fx-btn--quiet" href="' . $statsHref . '">İstatistikler</a>'
                . '<a class="fx-btn" href="' . $href . '">Yönet</a></div></article>';
        }
        if ($rows === '') {
            $rows = '<div class="surface-empty"><strong>Yönetilebilir sunucu yok.</strong>'
                . '<span>Hesabına bağlı veya yönetme yetkin bulunan kayıtlar bu alanda görünür.</span></div>';
        }

        $claimRows = self::claimManagementRows($claims, $claimantNames, $basePath, false, '');
        $create = $canCreate
            ? '<details class="surface-panel minecraft-myservers-create"><summary><span><strong>Yeni sunucu ekle</strong><small>Dizin için yeni bir sunucu kaydı oluştur.</small></span><b aria-hidden="true">＋</b></summary>'
                . self::createForm($csrf, $basePath) . '</details>'
            : '';
        $body = '<section class="minecraft-server-page minecraft-manage-page discovery-page minecraft-myservers">'
            . '<nav class="breadcrumb" aria-label="İçerik yolu"><a href="' . self::e($basePath->prepend('/')) . '">Ana Sayfa</a><span aria-hidden="true">›</span><a href="' . self::e($basePath->prepend('/servers')) . '">Sunucular</a><span aria-hidden="true">›</span><span>Yönetim</span></nav>'
            . '<header class="server-directory-hero minecraft-myservers-hero"><div class="server-directory-hero-copy"><span class="forum-home-eyebrow">MINECRAFT SUNUCU PANELİ</span>'
            . '<h1>Sunucularım</h1><p>Sunucu kayıtlarını, görünürlüklerini ve doğrulama durumlarını tek yerden takip et.</p></div>'
            . '<div class="minecraft-myservers-hero-stats" aria-label="Sunucu özeti">'
            . '<div><strong>' . count($servers) . '</strong><span>Yönetilen</span></div><div><strong>' . $published . '</strong><span>Yayında</span></div>'
            . '<div><strong>' . $pending . '</strong><span>Doğrulama bekliyor</span></div><div><strong>' . $online . '</strong><span>Çevrimiçi</span></div></div></header>'
            . '<div class="minecraft-myservers-layout"><div class="minecraft-myservers-main">'
            . $create
            . '<section class="surface-panel minecraft-manage-list"><header><div><h2>Yönetimindeki sunucular</h2><p>Her kayıt için gerçek yayın ve doğrulama durumu gösterilir.</p></div><span>' . count($servers) . ' kayıt</span></header>' . $rows . '</section>';
        if ($claimRows !== '') {
            $body .= '<section class="surface-panel minecraft-claim-review-list"><h2>Bekleyen sahiplik talepleri</h2>'
                . $claimRows . '</section>';
        }
        $body .= '</div><aside class="minecraft-myservers-aside"><section class="surface-panel"><h2>Başlangıç rehberi</h2><ol><li>Sunucu bilgilerini güncel tut.</li><li>Yayın durumunu ve doğrulama işaretini kontrol et.</li><li>İstatistikler bölümünden kayıtlı ölçümleri incele.</li></ol></section><section class="surface-panel"><h2>Yardım</h2><p>Sunucunun sana ait olduğunu doğrulamak veya yetki sorununu çözmek için topluluk yöneticileriyle iletişime geç.</p><a href="' . self::e($basePath->prepend('/help')) . '">Yardım merkezine git →</a></section></aside></div></section>';

        return ProfileHtml::page(
            'Sunucu Yönetimi', $body, $basePath, authenticated:true,
            breadcrumbs:new BreadcrumbTrail([]), viewerId:$viewerId, staffAuthorizer:$staffAuthorizer,
        );
    }

    /**
     * @param list<MinecraftServerClaim> $claims
     * @param array<string,string> $claimantNames
     * @param list<MinecraftServerUpdate> $updates
     */
    public static function manage(
        MinecraftServer $server,
        array $claims,
        array $claimantNames,
        array $updates,
        string $csrf,
        BasePath $basePath,
        bool $canReviewClaims,
        bool $updated,
        bool $canManageTeam,
        bool $canManageVoteIntegration,
        bool $canManageOwnership,
        bool $created = false,
        ?string $viewerId = null,
        ?PermissionAuthorizer $staffAuthorizer = null,
    ): string {
        $action = self::e($basePath->prepend(
            '/servers/' . rawurlencode($server->serverId->value()) . '/manage',
        ));
        $editAction = self::e($basePath->prepend(
            '/servers/' . rawurlencode($server->serverId->value()) . '/edit',
        ));
        $transferAction = self::e($basePath->prepend(
            '/servers/' . rawurlencode($server->serverId->value()) . '/transfer',
        ));
        $notice = $created
            ? '<div class="surface-notice" role="status">Sunucu kaydı oluşturuldu. Taslak olarak kaydedildi; bilgileri tamamlayıp yayınlayabilirsin.</div>'
            : ($updated
                ? '<div class="surface-notice" role="status">Sunucu yönetim değişikliği kaydedildi.</div>'
                : '');
        $stateOptions = self::option('draft', 'Taslak', $server->listingState)
            . self::option('published', 'Yayında', $server->listingState);
        if ($canReviewClaims || $server->listingState === 'suspended') {
            $stateOptions .= self::option('suspended', 'Askıya alındı', $server->listingState);
        }
        $serverBase = '/servers/' . rawurlencode($server->serverId->value());
        $headActions = '<div class="minecraft-manage-head-actions">'
            . '<a class="fx-btn" href="' . self::e($basePath->prepend($serverBase)) . '">Public görünüm</a>'
            . '<a class="fx-btn" href="' . self::e($basePath->prepend($serverBase . '/team')) . '">'
            . ($canManageTeam ? 'Ekibi yönet' : 'Ekip') . '</a>';
        if ($canManageVoteIntegration) {
            $headActions .= '<a class="fx-btn" href="'
                . self::e($basePath->prepend($serverBase . '/vote-settings')) . '">Oy entegrasyonu</a>';
        }
        if ($canManageOwnership) {
            $headActions .= '<a class="fx-btn" href="'
                . self::e($basePath->prepend($serverBase . '/transfer')) . '">Sahiplik</a>';
        }
        $headActions .= '</div>';

        $body = '<section class="minecraft-server-page minecraft-manage-page discovery-page">'
            . '<header class="surface-head"><div><a class="surface-back-link" href="'
            . self::e($basePath->prepend('/servers/manage')) . '">← Sunucu yönetimi</a>'
            . '<span class="forum-eyebrow">MINECRAFT · YÖNETİM</span><h1>' . self::e($server->name) . '</h1>'
            . '<p>Listeleme bilgileri, yayın durumu ve sahiplik işlemleri sunucu tarafı yetkileriyle korunur.</p></div>'
            . $headActions . '</header>' . $notice
            . '<form class="surface-panel minecraft-manage-form" action="' . $editAction . '" method="post">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<input type="hidden" name="action" value="save"><h2>Sunucu bilgileri</h2>'
            . '<div class="minecraft-manage-fields">'
            . self::field('Sunucu adı', 'name', $server->name, 120)
            . self::field('Kısa açıklama', 'summary', $server->summary, 240)
            . self::field('Sunucu adresi', 'host', $server->host, 255)
            . self::field('Port', 'port', (string) $server->port, 5, 'number')
            . self::field('Sürüm etiketi', 'version_label', $server->versionLabel, 64)
            . self::field('Oyun modu', 'game_mode', $server->gameMode, 64)
            . self::field('Web sitesi', 'website_url', $server->websiteUrl ?? '', 1000, 'url')
            . self::field('Discord', 'discord_url', $server->discordUrl ?? '', 1000, 'url')
            . '<label><span>Edition</span><select name="edition">'
            . self::option('java', 'Java', $server->edition)
            . self::option('bedrock', 'Bedrock', $server->edition)
            . self::option('crossplay', 'Crossplay', $server->edition)
            . '</select></label>'
            . '<label><span>Liste durumu</span><select name="listing_state">' . $stateOptions . '</select></label>'
            . '<label class="minecraft-manage-wide"><span>Açıklama</span><textarea name="description" maxlength="20000" rows="10">'
            . self::e($server->description) . '</textarea></label></div>'
            . '<div class="minecraft-manage-actions"><button class="fx-btn fx-btn--primary" type="submit">Değişiklikleri kaydet</button></div>'
            . '</form>';

        $updateRows = self::updateManagementRows($updates, $action, $csrf);
        $body .= '<section class="surface-panel minecraft-update-management"><div class="minecraft-update-management-head">'
            . '<div><h2>Sunucu güncellemeleri</h2><p>Yayınlanan notlar public güncelleme akışında görünür.</p></div>'
            . '<a class="fx-btn" href="' . self::e($basePath->prepend(
                '/servers/' . rawurlencode($server->serverId->value()) . '/updates',
            )) . '">Public akış</a></div>'
            . '<form class="minecraft-update-compose" action="' . $action . '" method="post">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<input type="hidden" name="action" value="publish_update">'
            . '<label><span>Başlık</span><input name="update_title" maxlength="160" required></label>'
            . '<label><span>Güncelleme notu</span><textarea name="update_body" maxlength="10000" rows="6" required></textarea></label>'
            . '<button class="fx-btn fx-btn--primary" type="submit">Güncellemeyi yayınla</button></form>'
            . '<div class="minecraft-update-management-list">' . $updateRows . '</div></section>';

        if ($server->ownerUserId !== null && $canManageOwnership) {
            $body .= '<section class="surface-panel minecraft-ownership-panel"><div><h2>Sahiplik</h2>'
                . '<p>Transfer yalnızca aktif bir hesaba yapılır. Bırakma işlemi kaydı sahipsiz duruma döndürür.</p></div>'
                . '<div class="minecraft-ownership-actions"><form action="' . $transferAction . '" method="post">'
                . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                . '<input type="hidden" name="action" value="transfer">'
                . '<label><span>Yeni sahip kullanıcı adı</span><input name="target_username" maxlength="64" required></label>'
                . '<button class="fx-btn" type="submit">Sahipliği aktar</button></form>'
                . '<form action="' . $transferAction . '" method="post">'
                . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                . '<input type="hidden" name="action" value="release">'
                . '<button class="fx-btn fx-btn--danger" type="submit">Sahipliği bırak</button></form></div></section>';
        }

        if ($canReviewClaims) {
            $claimRows = self::claimManagementRows($claims, $claimantNames, $basePath, true, $csrf);
            $body .= '<section class="surface-panel minecraft-claim-review-list"><h2>Sahiplik talepleri</h2>'
                . ($claimRows !== '' ? $claimRows : '<div class="surface-empty"><strong>Talep yok.</strong>'
                . '<span>Bu sunucu için incelenecek sahiplik talebi bulunmuyor.</span></div>') . '</section>';
        }
        $body .= '</section>';

        return ProfileHtml::page(
            'Sunucu Yönetimi · ' . $server->name, $body, $basePath, authenticated:true,
            viewerId:$viewerId, staffAuthorizer:$staffAuthorizer,
        );
    }

    /**
     * @param list<MinecraftServerTeamMember> $team
     * @param array<string,string> $usernames
     */
    public static function team(
        MinecraftServer $server,
        array $team,
        array $usernames,
        ?string $ownerName,
        bool $canManage,
        ?string $csrf,
        BasePath $basePath,
        bool $authenticated,
        bool $updated,
        bool $canManageVoteIntegration,
        ?string $viewerId = null,
        ?PermissionAuthorizer $staffAuthorizer = null,
    ): string {
        $serverBase = '/servers/' . rawurlencode($server->serverId->value());
        $action = self::e($basePath->prepend($serverBase . '/team'));
        $ownerProfile = $ownerName === null || $ownerName === ''
            ? self::e($ownerName ?? 'Sahip atanmamış')
            : '<a data-member-hovercard-trigger data-member-username="' . self::e($ownerName) . '" href="'
                . self::e(ProfileHtml::memberPath($basePath, $ownerName)) . '">'
                . self::e($ownerName) . '</a>';
        $rows = '<article class="minecraft-team-member is-owner">'
            . self::teamAvatar($ownerName, $ownerName ?? $server->name, $basePath)
            . '<div><div class="minecraft-team-title"><strong>' . $ownerProfile . '</strong><span>Sunucu sahibi</span></div>'
            . '<p>Sahiplik; ekip rolünden ayrıdır ve yalnız sahiplik yaşam döngüsü üzerinden değişir.</p></div></article>';

        foreach ($team as $member) {
            $name = $usernames[$member->userId->value()] ?? 'Hesap kullanılamıyor';
            $roleLabel = $member->roleKey === 'manager' ? 'Yönetici' : 'Ekip üyesi';
            $title = $member->publicTitle ?? $roleLabel;
            $profile = $name === 'Hesap kullanılamıyor'
                ? self::e($name)
                : '<a data-member-hovercard-trigger data-member-username="' . self::e($name) . '" href="'
                    . self::e(ProfileHtml::memberPath($basePath, $name)) . '">'
                    . self::e($name) . '</a>';
            $remove = '';
            if ($canManage && $csrf !== null) {
                $remove = '<form action="' . $action . '" method="post">'
                    . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                    . '<input type="hidden" name="action" value="remove_member">'
                    . '<input type="hidden" name="user_id" value="' . self::e($member->userId->value()) . '">'
                    . '<button class="fx-btn fx-btn--danger" type="submit">Ekipten çıkar</button></form>';
            }
            $rows .= '<article class="minecraft-team-member is-' . self::e($member->roleKey) . '">'
                . self::teamAvatar($name === 'Hesap kullanılamıyor' ? null : $name, $name, $basePath)
                . '<div><div class="minecraft-team-title"><strong>' . $profile . '</strong><span>'
                . self::e($roleLabel) . '</span></div><p>' . self::e($title) . '</p></div>' . $remove . '</article>';
        }

        $managePanel = '';
        if ($canManage && $csrf !== null) {
            $managePanel = '<section class="surface-panel minecraft-team-manage"><div><h2>Ekip üyesi ekle veya güncelle</h2>'
                . '<p>Aynı kullanıcıyı tekrar kaydetmek rol ve görünen unvanı günceller.</p></div>'
                . '<form action="' . $action . '" method="post">'
                . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                . '<input type="hidden" name="action" value="save_member">'
                . '<label><span>Kullanıcı adı</span><input name="username" maxlength="64" required></label>'
                . '<label><span>Rol</span><select name="role_key">'
                . '<option value="manager">Yönetici</option><option value="member">Ekip üyesi</option></select></label>'
                . '<label><span>Public unvan</span><input name="public_title" maxlength="64" placeholder="Örn. Teknik sorumlu"></label>'
                . '<button class="fx-btn fx-btn--primary" type="submit">Ekip kaydını kaydet</button></form>'
                . '<p class="surface-help">Yönetici rolü mevcut manage_own izniyle sunucu bilgileri ve güncellemeleri yönetebilir; '
                . 'sahiplik, ekip ve entegrasyon anahtarlarını yönetemez.</p></section>';
        }

        $headActions = '<div class="minecraft-team-head-actions"><a class="fx-btn" href="'
            . self::e($basePath->prepend($serverBase)) . '">Sunucuya dön</a>';
        if ($canManageVoteIntegration) {
            $headActions .= '<a class="fx-btn" href="' . self::e($basePath->prepend($serverBase . '/vote-settings'))
                . '">Oy entegrasyonu</a>';
        }
        $headActions .= '</div>';

        $body = '<section class="minecraft-server-page minecraft-team-page discovery-page">'
            . '<header class="surface-head"><div><span class="forum-eyebrow">MINECRAFT · EKİP</span><h1>'
            . self::e($server->name) . ' Ekibi</h1><p>Sunucu sahibi ve atanmış ekip üyeleri.</p></div>'
            . $headActions . '</header>'
            . ($updated ? '<div class="surface-notice" role="status">Ekip kaydı güncellendi.</div>' : '')
            . $managePanel
            . '<section class="surface-panel minecraft-team-list"><h2>Ekip</h2>' . $rows . '</section></section>';

        return ProfileHtml::page(
            'Ekip · ' . $server->name, $body, $basePath, authenticated:$authenticated,
            viewerId:$viewerId, staffAuthorizer:$staffAuthorizer,
        );
    }

    private static function teamAvatar(?string $username, string $fallback, BasePath $basePath): string
    {
        $initial = self::e(self::initial($fallback));
        if ($username === null || $username === '') {
            return '<span class="minecraft-team-avatar" aria-hidden="true">' . $initial . '</span>';
        }

        $avatarUrl = self::e(ProfileHtml::memberPath($basePath, $username) . '/avatar');
        return '<span class="minecraft-team-avatar minecraft-team-avatar--image" aria-hidden="true">'
            . '<img data-member-avatar-image src="' . $avatarUrl . '" alt="" loading="lazy" decoding="async">'
            . '<span data-avatar-fallback>' . $initial . '</span></span>';
    }

    public static function voteSettings(
        MinecraftServer $server,
        ?MinecraftServerVoteIntegration $integration,
        string $csrf,
        BasePath $basePath,
        ?string $oneTimeToken,
        bool $updated,
        ?string $viewerId = null,
        ?PermissionAuthorizer $staffAuthorizer = null,
    ): string {
        $serverBase = '/servers/' . rawurlencode($server->serverId->value());
        $action = self::e($basePath->prepend($serverBase . '/vote-settings'));
        $feedPath = $basePath->prepend($serverBase . '/vote-feed');
        $hasToken = $integration?->hasToken() ?? false;
        $enabled = $integration?->enabled ?? false;
        $status = $enabled ? 'Etkin' : 'Kapalı';
        $tokenPrefix = $integration?->tokenPrefix === null ? 'Henüz oluşturulmadı' : $integration->tokenPrefix . '…';
        $rotatedAt = $integration?->lastRotatedAt?->format('d.m.Y H:i') ?? '—';

        $secretPanel = '';
        if ($oneTimeToken !== null) {
            $secretPanel = '<section class="surface-panel minecraft-vote-secret" role="status"><div>'
                . '<span class="forum-eyebrow">YALNIZCA BİR KEZ GÖSTERİLİR</span><h2>Yeni integration token</h2>'
                . '<p>Bu token veritabanında plaintext olarak tutulmaz. Şimdi güvenli bir yere kaydet.</p></div>'
                . '<code>' . self::e($oneTimeToken) . '</code></section>';
        }

        $toggle = '';
        if ($hasToken) {
            $toggle = '<form class="minecraft-vote-settings-toggle" action="' . $action . '" method="post">'
                . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                . '<input type="hidden" name="action" value="toggle">'
                . '<label><input type="checkbox" name="enabled" value="1"' . ($enabled ? ' checked' : '') . '>'
                . '<span>Vote feed endpoint’ini etkinleştir</span></label>'
                . '<button class="fx-btn fx-btn--primary" type="submit">Durumu kaydet</button></form>';
        }

        $body = '<section class="minecraft-server-page minecraft-vote-settings-page discovery-page">'
            . '<header class="surface-head"><div><a class="surface-back-link" href="'
            . self::e($basePath->prepend($serverBase . '/edit')) . '">← Sunucu yönetimi</a>'
            . '<span class="forum-eyebrow">MINECRAFT · OY ENTEGRASYONU</span><h1>' . self::e($server->name)
            . '</h1><p>Web oylarını sunucu tarafı entegrasyonuna güvenli bearer token ile aktar.</p></div>'
            . '<a class="fx-btn" href="' . self::e($basePath->prepend($serverBase . '/team')) . '">Ekip</a></header>'
            . ($updated ? '<div class="surface-notice" role="status">Oy entegrasyonu durumu güncellendi.</div>' : '')
            . $secretPanel
            . '<section class="surface-panel minecraft-vote-settings-summary"><h2>Entegrasyon durumu</h2><dl>'
            . self::fact('Durum', $status)
            . self::fact('Token', $tokenPrefix)
            . self::fact('Son token yenileme', $rotatedAt)
            . '</dl></section>'
            . '<section class="surface-panel minecraft-vote-settings-endpoint"><div><h2>Vote feed endpoint</h2>'
            . '<p>İsteklerde <code>Authorization: Bearer TOKEN</code> başlığı kullanılır. Son oylar newest-first döner; '
            . 'her kayıt benzersiz <code>vote_id</code> içerir.</p></div>'
            . '<code>GET ' . self::e($feedPath) . '?limit=100</code></section>'
            . '<section class="surface-panel minecraft-vote-settings-actions">' . $toggle
            . '<form action="' . $action . '" method="post">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<input type="hidden" name="action" value="rotate_token">'
            . '<button class="fx-btn' . ($hasToken ? ' fx-btn--danger' : ' fx-btn--primary') . '" type="submit">'
            . ($hasToken ? 'Tokenı yenile' : 'Token oluştur') . '</button></form>'
            . '<p class="surface-help">Token yenilemek eski tokenı anında geçersiz kılar. Token olmadan endpoint etkinleştirilemez.</p>'
            . '</section></section>';

        return ProfileHtml::page(
            'Oy Entegrasyonu · ' . $server->name, $body, $basePath, authenticated:true,
            viewerId:$viewerId, staffAuthorizer:$staffAuthorizer,
        );
    }

    /** @param list<MinecraftServerClaim> $claims */
    public static function claim(
        MinecraftServer $server,
        array $claims,
        string $csrf,
        BasePath $basePath,
        bool $submitted,
        ?string $viewerId = null,
        ?PermissionAuthorizer $staffAuthorizer = null,
    ): string {
        $action = self::e($basePath->prepend(
            '/servers/' . rawurlencode($server->serverId->value()) . '/verify',
        ));
        $history = '';
        foreach ($claims as $claim) {
            $history .= '<article class="minecraft-claim-history-row"><div><strong>'
                . self::e(self::claimStateLabel($claim->state)) . '</strong><span>'
                . self::e($claim->createdAt->format('d.m.Y H:i')) . '</span></div><p>'
                . self::e($claim->proofNote) . '</p>'
                . ($claim->reviewNote === null ? '' : '<small>İnceleme notu: ' . self::e($claim->reviewNote) . '</small>')
                . '</article>';
        }
        if ($history === '') {
            $history = '<div class="surface-empty"><strong>Daha önce talep göndermedin.</strong>'
                . '<span>Sunucuyla ilişkini açıklayan doğrulanabilir bilgi ekle.</span></div>';
        }

        $body = '<section class="minecraft-server-page minecraft-claim-page discovery-page">'
            . '<header class="surface-head"><div><a class="surface-back-link" href="'
            . self::e($basePath->prepend('/servers/' . rawurlencode($server->serverId->value()))) . '">← '
            . self::e($server->name) . '</a><span class="forum-eyebrow">MINECRAFT · SAHİPLİK</span>'
            . '<h1>Sahipliği talep et</h1><p>Talep otomatik sahiplik vermez; yetkili incelemesinden sonra sonuçlandırılır.</p></div></header>'
            . ($submitted ? '<div class="surface-notice" role="status">Sahiplik talebin incelemeye gönderildi.</div>' : '')
            . '<form class="surface-panel minecraft-claim-form" action="' . $action . '" method="post">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<h2>Doğrulama bilgisi</h2><label><span>Sunucuyla ilişkini ve doğrulanabilir kanıtı açıkla</span>'
            . '<textarea name="proof_note" minlength="20" maxlength="1000" rows="7" required></textarea></label>'
            . '<p class="surface-help">Hassas parola veya özel anahtar gönderme. Yetkilinin sahipliği doğrulayabileceği güvenli bilgiyi paylaş.</p>'
            . '<button class="fx-btn fx-btn--primary" type="submit">Talebi gönder</button></form>'
            . '<section class="surface-panel minecraft-claim-history"><h2>Talep geçmişin</h2>' . $history . '</section></section>';

        return ProfileHtml::page(
            'Sunucu Sahipliği · ' . $server->name, $body, $basePath, authenticated:true,
            viewerId:$viewerId, staffAuthorizer:$staffAuthorizer,
        );
    }

    /** @param list<MinecraftServerUpdate> $updates */
    private static function updateManagementRows(array $updates, string $action, string $csrf): string
    {
        if ($updates === []) {
            return '<div class="surface-empty"><strong>Henüz güncelleme yok.</strong>'
                . '<span>İlk güncelleme notunu üstteki formdan yayınlayabilirsin.</span></div>';
        }
        $rows = '';
        foreach ($updates as $update) {
            $targetState = $update->published() ? 'hidden' : 'published';
            $buttonLabel = $update->published() ? 'Gizle' : 'Yayınla';
            $stateLabel = $update->published() ? 'Yayında' : 'Gizli';
            $rows .= '<article class="minecraft-update-manage-row"><div><div><strong>' . self::e($update->title)
                . '</strong><span>' . self::e($stateLabel) . '</span></div><p>'
                . self::e(self::excerpt($update->body, 180)) . '</p><small>'
                . self::e($update->createdAt->format('d.m.Y H:i')) . '</small></div>'
                . '<form action="' . $action . '" method="post">'
                . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                . '<input type="hidden" name="action" value="update_state">'
                . '<input type="hidden" name="update_id" value="' . self::e($update->updateId->value()) . '">'
                . '<input type="hidden" name="update_state" value="' . self::e($targetState) . '">'
                . '<button class="fx-btn" type="submit">' . self::e($buttonLabel) . '</button></form></article>';
        }
        return $rows;
    }

    /**
     * @param list<MinecraftServerClaim> $claims
     * @param array<string,string> $claimantNames
     */
    private static function claimManagementRows(
        array $claims,
        array $claimantNames,
        BasePath $basePath,
        bool $withActions,
        string $csrf,
    ): string {
        $rows = '';
        foreach ($claims as $claim) {
            if (!$withActions && $claim->state !== 'pending') {
                continue;
            }
            $serverHref = self::e($basePath->prepend(
                '/servers/' . rawurlencode($claim->serverId->value()) . '/manage',
            ));
            $name = $claimantNames[$claim->claimantUserId->value()] ?? $claim->claimantUserId->value();
            $rows .= '<article class="minecraft-claim-review-row"><div class="minecraft-claim-review-copy"><div><strong>'
                . self::e($name) . '</strong><span>' . self::e(self::claimStateLabel($claim->state)) . '</span></div>'
                . '<p>' . self::e($claim->proofNote) . '</p><small>' . self::e($claim->createdAt->format('d.m.Y H:i'))
                . '</small></div>';
            if ($withActions && $claim->state === 'pending') {
                $rows .= '<form action="' . $serverHref . '" method="post" class="minecraft-claim-review-actions">'
                    . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                    . '<input type="hidden" name="action" value="claim_review">'
                    . '<input type="hidden" name="claim_id" value="' . self::e($claim->claimId->value()) . '">'
                    . '<label><span>İnceleme notu</span><input name="review_note" maxlength="1000"></label>'
                    . '<button class="fx-btn fx-btn--primary" name="decision" value="approve" type="submit">Onayla</button>'
                    . '<button class="fx-btn fx-btn--danger" name="decision" value="reject" type="submit">Reddet</button></form>';
            } elseif (!$withActions) {
                $rows .= '<a class="fx-btn" href="' . $serverHref . '">İncele</a>';
            }
            $rows .= '</article>';
        }
        return $rows;
    }

    private static function field(
        string $label,
        string $name,
        string $value,
        int $maxlength,
        string $type = 'text',
    ): string {
        $extra = $type === 'number' ? ' min="1" max="65535"' : '';
        return '<label><span>' . self::e($label) . '</span><input type="' . self::e($type) . '" name="'
            . self::e($name) . '" maxlength="' . $maxlength . '" value="' . self::e($value) . '"' . $extra . '></label>';
    }

    private static function createForm(string $csrf, BasePath $basePath): string
    {
        $body = '<section class="surface-panel minecraft-create-form"><div class="minecraft-update-management-head">'
            . '<div><h2>Topluluğuna sunucu ekle</h2><p>Kayıt önce taslak olarak oluşturulur. Yayına almadan önce bilgileri kontrol edebilirsin.</p></div>'
            . '</div><form action="' . self::e($basePath->prepend('/servers/manage')) . '" method="post">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<input type="hidden" name="action" value="create"><div class="minecraft-manage-fields">'
            . '<label><span>Sunucu adı</span><input name="name" maxlength="120" required autocomplete="organization"></label>'
            . '<label><span>Sunucu adresi</span><input name="host" maxlength="255" required autocomplete="url" placeholder="play.ornek.net"></label>'
            . '<label><span>Port</span><input type="number" name="port" min="1" max="65535" value="25565" required inputmode="numeric"></label>'
            . '<label><span>Edition</span><select name="edition"><option value="java">Java</option><option value="bedrock">Bedrock</option><option value="crossplay">Crossplay</option></select></label>'
            . '<label><span>Kısa açıklama</span><input name="summary" maxlength="240"></label>'
            . '<label><span>Sürüm</span><input name="version_label" maxlength="64" placeholder="Örn. 1.21"></label>'
            . '<label><span>Oyun modu</span><input name="game_mode" maxlength="64" placeholder="Örn. Survival"></label>'
            . '<label><span>Web sitesi</span><input type="url" name="website_url" maxlength="1000" autocomplete="url"></label>'
            . '<label><span>Discord davet bağlantısı</span><input type="url" name="discord_url" maxlength="1000" placeholder="https://discord.gg/..."></label>'
            . '<label class="minecraft-manage-wide"><span>Sunucu hakkında</span><textarea name="description" maxlength="20000" rows="5"></textarea></label>'
            . '</div><div class="minecraft-manage-actions"><button class="fx-btn" type="button" data-server-connection-test>Bağlantıyı test et</button>'
            . '<span class="minecraft-connection-result" data-server-connection-result role="status" aria-live="polite"></span>'
            . '<button class="fx-btn fx-btn--primary" type="submit">Taslak sunucu oluştur</button></div></form></section>';
        return $body;
    }

    private static function option(string $value, string $label, string $current): string
    {
        return '<option value="' . self::e($value) . '"' . ($value === $current ? ' selected' : '') . '>'
            . self::e($label) . '</option>';
    }

    private static function listingStateLabel(string $state): string
    {
        return match ($state) {
            'published' => 'Yayında',
            'suspended' => 'Askıda',
            default => 'Taslak',
        };
    }

    private static function claimStateLabel(string $state): string
    {
        return match ($state) {
            'approved' => 'Onaylandı',
            'rejected' => 'Reddedildi',
            'cancelled' => 'İptal edildi',
            default => 'İncelemede',
        };
    }

    private static function seasonRow(MinecraftServerSeason $season): string
    {
        $state = match ($season->state) {
            'active' => 'Aktif',
            'upcoming' => 'Yaklaşan',
            default => 'Tamamlandı',
        };
        return '<article class="minecraft-season-row is-' . self::e($season->state) . '"><div>'
            . '<div class="minecraft-season-title"><strong>' . self::e($season->name)
            . '</strong><span>' . self::e($state) . '</span></div>'
            . '<p>' . self::e($season->summary) . '</p></div><div class="minecraft-season-meta">'
            . '<span>' . self::e($season->startsAt->format('d.m.Y')) . ' – '
            . self::e($season->endsAt->format('d.m.Y')) . '</span>'
            . '<strong>' . $season->serverCount . ' sunucu</strong></div></article>';
    }

    private static function seasonTab(
        string $label,
        ?string $value,
        ?string $active,
        BasePath $basePath,
    ): string {
        $path = '/servers/seasons' . ($value === null ? '' : '?state=' . rawurlencode($value));
        return '<a href="' . self::e($basePath->prepend($path)) . '"'
            . ($active === $value ? ' aria-current="page"' : '') . '>' . self::e($label) . '</a>';
    }

    private static function seasonPagination(
        int $page,
        bool $hasMore,
        ?string $state,
        BasePath $basePath,
    ): string {
        if ($page === 1 && !$hasMore) {
            return '';
        }
        $html = '<nav class="surface-pagination" aria-label="Sezon sayfaları">';
        if ($page > 1) {
            $html .= '<a href="' . self::e(self::seasonPageUrl($page - 1, $state, $basePath)) . '">← Önceki</a>';
        }
        $html .= '<span aria-current="page">Sayfa ' . $page . '</span>';
        if ($hasMore) {
            $html .= '<a href="' . self::e(self::seasonPageUrl($page + 1, $state, $basePath)) . '">Sonraki →</a>';
        }
        return $html . '</nav>';
    }

    private static function seasonPageUrl(int $page, ?string $state, BasePath $basePath): string
    {
        $params = ['page'=>$page];
        if ($state !== null) {
            $params['state'] = $state;
        }
        return $basePath->prepend('/servers/seasons?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
    }

    private static function updatePagination(
        MinecraftServer $server,
        int $page,
        bool $hasMore,
        BasePath $basePath,
    ): string {
        if ($page === 1 && !$hasMore) {
            return '';
        }
        $base = '/servers/' . rawurlencode($server->serverId->value()) . '/updates?page=';
        $html = '<nav class="surface-pagination" aria-label="Sunucu güncellemeleri sayfaları">';
        if ($page > 1) {
            $html .= '<a href="' . self::e($basePath->prepend($base . ($page - 1))) . '">← Önceki</a>';
        }
        $html .= '<span aria-current="page">Sayfa ' . $page . '</span>';
        if ($hasMore) {
            $html .= '<a href="' . self::e($basePath->prepend($base . ($page + 1))) . '">Sonraki →</a>';
        }
        return $html . '</nav>';
    }

    private static function statCard(string $label, string $value): string
    {
        return '<article class="surface-panel minecraft-stat-card"><span>' . self::e($label)
            . '</span><strong>' . self::e($value) . '</strong></article>';
    }

    private static function shortDay(string $day): string
    {
        $parts = explode('-', $day);
        return count($parts) === 3 ? $parts[2] . '.' . $parts[1] : $day;
    }

    private static function excerpt(string $value, int $limit): string
    {
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
        return mb_strlen($value) <= $limit ? $value : mb_substr($value, 0, $limit - 1) . '…';
    }

    private static function directoryRow(MinecraftServer $server, BasePath $basePath): string
    {
        $href = self::e($basePath->prepend('/servers/' . rawurlencode($server->serverId->value())));
        $statusClass = ' is-' . $server->reachability;
        $scene = ((int) sprintf('%u', crc32($server->serverId->value()))) % 4;
        $verified = $server->verified() ? '<span class="server-directory-verified">✓ Doğrulandı</span>' : '';
        $mode = $server->gameMode !== '' ? $server->gameMode : 'Topluluk';
        $players = $server->reachability === 'online' ? self::players($server) : '—';
        return '<article class="server-directory-card' . $statusClass . '"><div class="server-directory-art server-directory-art--'
            . self::e($server->edition) . ' server-directory-art--scene-' . $scene . '" aria-hidden="true"><span>' . self::e(self::initial($server->name)) . '</span>'
            . '<small>' . self::e(strtoupper($server->edition)) . '</small></div><div class="server-directory-card-content">'
            . '<div class="server-directory-card-title"><div><h3><a href="' . $href . '">' . self::e($server->name) . '</a></h3>'
            . '<p>' . self::e($server->summary !== '' ? $server->summary : 'Topluluk sunucusunu keşfet ve ayrıntılarına göz at.') . '</p></div>'
            . '<span class="server-directory-status"><i aria-hidden="true"></i>' . self::e(self::statusLabel($server)) . '</span></div>'
            . '<div class="server-directory-tags-inline"><span>' . self::e($mode) . '</span><span>'
            . self::e($server->versionLabel !== '' ? $server->versionLabel : 'Sürüm belirtilmedi') . '</span>' . $verified . '</div>'
            . '<div class="server-directory-card-bottom"><span class="server-directory-address"><small>Sunucu adresi</small><code>'
            . self::e($server->address()) . '</code></span><div class="server-directory-card-metrics"><span><strong>'
            . self::e($players) . '</strong><small>Oyuncu</small></span><span><strong>' . self::e(self::statusLabel($server))
            . '</strong><small>Durum</small></span></div><a class="server-directory-detail-link" href="' . $href . '">Detaylar <span aria-hidden="true">→</span></a></div>'
            . '</div></article>';
    }

    private static function tab(
        string $label,
        ?string $value,
        ?string $active,
        ?string $query,
        string $sort,
        BasePath $basePath,
        int $count,
    ): string {
        $params = [];
        if ($value !== null) {
            $params['edition'] = $value;
        }
        if ($query !== null) {
            $params['q'] = $query;
        }
        if ($sort !== 'recommended') {
            $params['sort'] = $sort;
        }
        $path = '/servers' . ($params === [] ? '' : '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
        $current = $active === $value ? ' aria-current="page"' : '';
        return '<a href="' . self::e($basePath->prepend($path)) . '"' . $current . '><span>' . self::e($label)
            . '</span><b>' . $count . '</b></a>';
    }

    private static function sideCategory(
        string $label,
        ?string $value,
        ?string $active,
        ?string $query,
        string $sort,
        BasePath $basePath,
        int $count,
        string $icon,
    ): string {
        $params = [];
        if ($value !== null) $params['edition'] = $value;
        if ($query !== null) $params['q'] = $query;
        if ($sort !== 'recommended') $params['sort'] = $sort;
        $url = $basePath->prepend('/servers' . ($params === [] ? '' : '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986)));
        $iconMarkup = match ($icon) {
            'java' => '<svg viewBox="0 0 24 24"><path d="M12 3 20 7.5v9L12 21l-8-4.5v-9L12 3Z"/><path d="m4.5 7.8 7.5 4.3 7.5-4.3M12 12.2V21"/></svg>',
            'bedrock' => '<svg viewBox="0 0 24 24"><path d="m12 3 8 4.5v9L12 21l-8-4.5v-9L12 3Z"/><path d="m12 12 8-4.5M12 12v9m0-9L4 7.5"/><path d="m8 5.2 8 4.6"/></svg>',
            'crossplay' => '<svg viewBox="0 0 24 24"><path d="M5 6h8a3 3 0 0 1 3 3v1M19 18h-8a3 3 0 0 1-3-3v-1"/><path d="m13 7 3 3 3-3M11 17l-3-3-3 3"/><circle cx="18.5" cy="14.5" r="2.5"/><path d="M18.5 13.5v2m-1-1h2"/></svg>',
            default => '<svg viewBox="0 0 24 24"><rect x="3.5" y="4" width="17" height="6" rx="1.5"/><rect x="3.5" y="14" width="17" height="6" rx="1.5"/><path d="M7 7h.01M7 17h.01M11 7h6m-6 10h6"/></svg>',
        };
        return '<a href="' . self::e($url) . '"' . ($active === $value ? ' aria-current="page"' : '') . '>'
            . '<span class="server-directory-category-icon" aria-hidden="true">' . $iconMarkup . '</span>'
            . '<span>' . self::e($label) . '</span><b>' . $count . '</b></a>';
    }

    private static function queryPath(string $query, ?string $edition, string $sort, BasePath $basePath): string
    {
        $params = ['q' => $query];
        if ($edition !== null) $params['edition'] = $edition;
        if ($sort !== 'recommended') $params['sort'] = $sort;
        return $basePath->prepend('/servers?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
    }

    private static function pagination(
        int $page,
        bool $hasMore,
        ?string $query,
        ?string $edition,
        string $sort,
        BasePath $basePath,
    ): string {
        if ($page === 1 && !$hasMore) {
            return '';
        }
        $html = '<nav class="surface-pagination" aria-label="Sunucu sayfaları">';
        if ($page > 1) {
            $html .= '<a href="' . self::e(self::pageUrl($page - 1, $query, $edition, $sort, $basePath)) . '">← Önceki</a>';
        }
        $html .= '<span aria-current="page">Sayfa ' . $page . '</span>';
        if ($hasMore) {
            $html .= '<a href="' . self::e(self::pageUrl($page + 1, $query, $edition, $sort, $basePath)) . '">Sonraki →</a>';
        }
        return $html . '</nav>';
    }

    private static function pageUrl(int $page, ?string $query, ?string $edition, string $sort, BasePath $basePath): string
    {
        $params = ['page'=>$page];
        if ($edition !== null) {
            $params['edition'] = $edition;
        }
        if ($sort !== 'recommended') {
            $params['sort'] = $sort;
        }
        if ($query !== null) {
            $params['q'] = $query;
        }
        return $basePath->prepend('/servers?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
    }

    private static function statusLabel(MinecraftServer $server): string
    {
        return match ($server->reachability) {
            'online' => 'Çevrimiçi',
            'offline' => 'Çevrimdışı',
            default => 'Durum bilinmiyor',
        };
    }

    private static function players(MinecraftServer $server): string
    {
        if ($server->onlinePlayers === null || $server->maxPlayers === null) {
            return '—';
        }
        return $server->onlinePlayers . ' / ' . $server->maxPlayers;
    }

    private static function fact(string $label, string $value): string
    {
        return '<div><dt>' . self::e($label) . '</dt><dd>' . self::e($value) . '</dd></div>';
    }

    private static function safeExternal(?string $url): ?string
    {
        if ($url === null || strlen($url) > 1000 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        return in_array($scheme, ['http','https'], true) ? $url : null;
    }

    private static function initial(string $value): string
    {
        $value = trim($value);
        return $value === '' ? '?' : mb_strtoupper(mb_substr($value, 0, 1));
    }

    private static function e(string $value): string
    {
        return ProfileHtml::escape($value);
    }
}
