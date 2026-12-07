<?php

declare(strict_types=1);

namespace Forwext\App\Web\Profile;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Domain\User\UserRepository;
use Forwext\Core\Domain\User\UserStatus;
use Forwext\Core\Domain\User\Username;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Marketplace\MarketplaceListingQuery;
use Forwext\Core\Marketplace\MarketplaceListingSort;
use Forwext\Core\Marketplace\MarketplaceService;
use Forwext\Core\Portfolio\PortfolioService;
use Forwext\Core\Profile\Music\ProfileMusicService;
use Forwext\Core\Profile\Music\ProfileMusicSourceType;
use Forwext\Core\Profile\ProfileAccessPolicy;
use Forwext\Core\Profile\ProfileDirectoryReader;
use Forwext\Core\Profile\ProfileException;
use Forwext\Core\Profile\ProfileService;
use Forwext\Core\Profile\ProfileTab;
use Forwext\Core\Profile\ProfileTabVisibilityPolicy;
use Forwext\Core\Profile\SocialLink;
use Forwext\Core\Profile\UserProfile;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Routing\Router;
use Forwext\Core\Social\Interaction\SocialInteractionException;
use Forwext\Core\Social\Interaction\SocialInteractionRepository;
use Forwext\Core\Trophy\TrophyHistoryAction;
use Forwext\Core\Trophy\TrophyService;
use InvalidArgumentException;

final readonly class ProfileViewHandler implements RequestHandlerInterface
{
    /** @var array<string, string> */
    private const SOCIAL_LABELS = [
        'discord' => 'Discord',
        'facebook' => 'Facebook',
        'github' => 'GitHub',
        'instagram' => 'Instagram',
        'linkedin' => 'LinkedIn',
        'mastodon' => 'Mastodon',
        'twitch' => 'Twitch',
        'x' => 'X',
        'youtube' => 'YouTube',
    ];

    public function __construct(
        private UserRepository $users,
        private ProfileService $profiles,
        private ProfileAccessPolicy $accessPolicy,
        private ProfileViewerResolver $viewers,
        private BasePath $basePath,
        private ?ProfileMusicService $music = null,
        private ?PortfolioService $portfolio = null,
        private ?TrophyService $trophies = null,
        private ?MarketplaceService $marketplace = null,
        private ?SocialInteractionRepository $relationships = null,
        private ?ProfileActivityWallRenderer $activityWall = null,
        private ?ProfileDirectoryReader $directory = null,
        private ?PermissionAuthorizer $staffAuthorizer = null,
        private ?ProfileRecentActivityRenderer $recentActivity = null,
    ) {
    }

    public function handle(Request $request): Response
    {
        $username = $this->routeUsername($request);
        if ($username === null) {
            return Response::text('Not Found', 404);
        }

        $user = $this->users->findByUsername($username);
        if ($user === null || $user->status() !== UserStatus::Active) {
            return Response::text('Not Found', 404);
        }

        $viewerId = $this->viewers->resolve($request);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $profile = $this->profiles->visibleProfile($user->id(), $viewerId, $now);
        if ($profile === null) {
            return Response::text('Not Found', 404);
        }

        $displayName = $user->username()->display();
        $memberPath = ProfileHtml::memberPath($this->basePath, $displayName);
        $canSeeMedia = $this->accessPolicy->canViewSection(
            $profile,
            $profile->mediaVisibility,
            $viewerId,
        );
        // Let the avatar endpoint apply the current visibility rule. A stale
        // profile projection must not suppress a valid avatar request.
        $avatar = '<span class="profile-avatar-frame"><img class="avatar" data-member-avatar-image src="'
            . ProfileHtml::escape($memberPath . '/avatar') . '" alt="" loading="eager" decoding="async">'
            . '<span class="avatar profile-avatar-fallback" data-avatar-fallback aria-hidden="true">'
            . ProfileHtml::initial($displayName) . '</span></span>';
        $avatar = '<a class="profile-avatar-link" href="' . ProfileHtml::escape($memberPath)
            . '" aria-label="' . ProfileHtml::escape($displayName) . ' profil kartını aç">' . $avatar . '</a>';
        $banner = $canSeeMedia && $profile->bannerPath !== null
            ? '<img class="banner" src="' . ProfileHtml::escape($memberPath . '/banner') . '" alt="">'
            : '<div class="banner" aria-hidden="true"></div>';

        $visibleTabs = $this->visibleSupportedTabs($profile, $viewerId);
        $accountSummary = $this->directory?->accountSummary($user->id()) ?? [
            'post_count' => 0,
            'thread_count' => 0,
            'follower_count' => 0,
            'following_count' => 0,
            'reaction_count' => 0,
            'reaction_score' => 0,
            'trophy_count' => 0,
        ];
        $activityTab = null;
        foreach ($profile->tabs as $tab) {
            if ($tab->key === 'activity') {
                $activityTab = $tab;
                break;
            }
        }
        $canViewActivityTab = $activityTab instanceof ProfileTab
            && ProfileTabVisibilityPolicy::allows($profile, $activityTab, $viewerId, $this->accessPolicy);
        $activityWall = $viewerId !== null && $canViewActivityTab && $this->activityWall !== null
            ? $this->activityWall->render($viewerId, $profile->userId)
            : '';
        $recentActivity = $viewerId !== null && $this->recentActivity !== null
            ? $this->recentActivity->render($viewerId, $profile->userId, $displayName)
            : '';
        $tabNav = '';
        $tabKeys = [];
        foreach ($visibleTabs as $tab) {
            $tabKeys[] = $tab->key;
            $label = match ($tab->key) {
                'overview' => 'Genel Bakış',
                'portfolio' => 'Portfolyo',
                'achievements' => 'Başarımlar',
                'marketplace' => 'Marketplace',
                default => 'Hakkımda',
            };
            $panelId = 'profile-panel-' . $tab->key;
            $tabNav .= '<a id="profile-tab-' . ProfileHtml::escape($tab->key) . '" href="#' . ProfileHtml::escape($panelId) . '" data-profile-tab="'
                . ProfileHtml::escape($tab->key) . '" aria-controls="' . ProfileHtml::escape($panelId) . '">'
                . $label . '</a>';
        }
        if ($activityWall !== '') {
            $tabKeys[] = 'activity';
            $tabNav .= '<a id="profile-tab-activity" href="#profile-panel-activity" data-profile-tab="activity" '
                . 'aria-controls="profile-panel-activity">Profil Akışı</a>';
        }
        if ($viewerId !== null) {
            $tabNav .= '<a class="profile-route-tab" href="' . ProfileHtml::escape($memberPath . '/content/threads') . '">Konular</a>'
                . '<a class="profile-route-tab" href="' . ProfileHtml::escape($memberPath . '/content/posts') . '">Mesajlar</a>';
        }
        $tabNav = $tabNav === ''
            ? ''
            : '<nav class="tabs profile-tabs" aria-label="Profil sekmeleri">' . $tabNav . '</nav>';

        $sectionContents = [];
        foreach ($visibleTabs as $tab) {
            if ($tab->key === 'overview') {
                $sectionContents[$tab->key] = $this->overviewSection(
                    $profile,
                    $viewerId,
                );
            } elseif ($tab->key === 'portfolio') {
                $sectionContents[$tab->key] = $this->portfolioSection($profile, $viewerId);
            } elseif ($tab->key === 'achievements') {
                $sectionContents[$tab->key] = $this->trophySection($profile->userId, $viewerId);
            } elseif ($tab->key === 'marketplace') {
                $sectionContents[$tab->key] = $this->marketplaceSection($profile->userId, $viewerId);
            } elseif ($tab->key === 'about') {
                $sectionContents[$tab->key] = $this->aboutSection($profile, $viewerId);
            }
        }
        if ($activityWall !== '') {
            $sectionContents['activity'] = $activityWall;
        }
        if (isset($sectionContents['overview'])) {
            $sectionContents['overview'] .= $recentActivity;
        }
        $sections = '';
        foreach ($tabKeys as $tabKey) {
            $panelContent = $sectionContents[$tabKey] ?? '';
            if ($panelContent === '') {
                continue;
            }
            $panelId = 'profile-panel-' . $tabKey;
            $sections .= '<section class="profile-tab-panel" id="' . ProfileHtml::escape($panelId)
                . '" data-profile-panel="' . ProfileHtml::escape($tabKey) . '" aria-labelledby="profile-tab-'
                . ProfileHtml::escape($tabKey) . '">' . $panelContent . '</section>';
        }
        if ($sections === '') {
            $sections = '<div class="empty">Bu profil için görüntülenebilir bölüm bulunmuyor.</div>';
        }

        $safeName = ProfileHtml::escape($displayName);
        $roleBanners = $this->profileRoleBanners(
            $this->directory?->memberProfileRoleBanners($user->id()) ?? [],
        );
        $profileSettings = $this->accessPolicy->canEdit($user->id(), $viewerId)
            ? '<div class="profile-settings-actions"><a class="profile-settings-link profile-avatar-upload-link" href="' . ProfileHtml::escape($this->basePath->prepend('/account/profile')) . '">' . ($profile->avatarPath === null ? 'Profil fotoğrafı ekle' : 'Profil fotoğrafını değiştir') . '</a><a class="profile-settings-link" href="'
                . ProfileHtml::escape($this->basePath->prepend('/account/profile'))
                . '">Profil ve gizlilik</a><a class="profile-settings-link" href="'
                . ProfileHtml::escape($this->basePath->prepend('/account/profile-url'))
                . '">Özel profil URL’si</a></div>'
            : '';
        $directMessageAction = $viewerId !== null && !$viewerId->equals($user->id())
            ? '<a class="fx-btn fx-btn--primary profile-message-action" href="'
                . ProfileHtml::escape($this->basePath->prepend(
                    '/account/conversations?to=' . rawurlencode($displayName) . '#new-conversation',
                )) . '">Mesaj Gönder</a>'
            : '';
        $relationshipControls = $this->relationshipControls($viewerId, $user->id(), $directMessageAction);
        if ($relationshipControls === '') {
            $relationshipControls = $directMessageAction;
        }
        $profileHeadActions = $relationshipControls === ''
            ? ''
            : '<div class="profile-head-actions">' . $relationshipControls . '</div>';
        $music = $this->musicPlayer($user->id(), $viewerId, $now, $memberPath);
        $profileMetricRows = [
            ['Mesajlar', max(0, (int) ($accountSummary['post_count'] ?? 0))],
            ['Konular', max(0, (int) ($accountSummary['thread_count'] ?? 0))],
            ['Takipçiler', max(0, (int) ($accountSummary['follower_count'] ?? 0))],
            ['Takip edilen', max(0, (int) ($accountSummary['following_count'] ?? 0))],
            ['Tepkiler', max(0, (int) ($accountSummary['reaction_count'] ?? 0))],
            ['Puan', max(0, (int) ($accountSummary['reaction_score'] ?? 0))],
            ['Madalyalar', max(0, (int) ($accountSummary['trophy_count'] ?? 0))],
        ];
        $profileHeroStats = '<dl class="profile-hero-stats" aria-label="Profil istatistikleri">';
        foreach ($profileMetricRows as [$label, $value]) {
            $profileHeroStats .= '<div><dt>' . ProfileHtml::escape($label) . '</dt><dd>'
                . number_format($value, 0, ',', '.') . '</dd></div>';
        }
        $profileHeroStats .= '</dl>';
        $socialRail = $this->socialLinks($profile, $viewerId);
        $profileAside = '';
        $achievementPreview = in_array('achievements', $tabKeys, true)
            ? $this->trophyPreview($profile->userId)
            : '';
        if ($socialRail !== '' || $achievementPreview !== '') {
            $profileAside = '<aside class="profile-side-rail" aria-label="Üye bilgileri">';
            if ($socialRail !== '') {
                $profileAside .= '<section class="profile-side-card"><header><h2>Bağlantılar</h2></header>'
                    . '<div class="profile-side-links">' . $socialRail . '</div></section>';
            }
            $profileAside .= $achievementPreview . '</aside>';
        }
        $body = '<article class="profile profile-reference-shell" data-forwext-background-scope="profile" data-forwext-background-id="'
            . ProfileHtml::escape($profile->userId->value()) . '">' . $banner
            . '<div class="profilebody"><div class="profilehead">'
            . $avatar . '<div class="identity profile-identity"><h1><a class="profile-name-hovercard" href="'
            . ProfileHtml::escape($memberPath) . '">' . $safeName . '</a></h1>' . $roleBanners . '<div class="profile-identity-meta"><span>Forwext üyesi</span><span>Katılım · '
            . ProfileHtml::escape($user->createdAt()->format('d.m.Y')) . '</span></div>' . $profileSettings . '</div>'
            . $profileHeadActions . '</div>'
            . $music . $profileHeroStats . $tabNav . '<div class="profile-content profile-content-grid'
            . ($profileAside === '' ? ' profile-content-grid--single' : '') . '"><div class="profile-main-column">'
            . $sections . '</div>' . $profileAside . '</div>'
            . '</div></article>';

        return Response::html(ProfileHtml::page(
            $displayName,
            $body,
            $this->basePath,
            authenticated: $viewerId !== null,
            viewerId: $viewerId?->value(),
            staffAuthorizer: $this->staffAuthorizer,
        ))->withHeader('Cache-Control', $viewerId === null ? 'public, max-age=30' : 'private, no-store');
    }

    private function routeUsername(Request $request): ?Username
    {
        $parameters = $request->attribute(Router::ATTRIBUTE_ROUTE_PARAMETERS, []);
        $value = is_array($parameters) ? ($parameters['username'] ?? null) : null;
        if (!is_string($value)) {
            return null;
        }

        try {
            return Username::fromString($value);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /** @param list<array{name:string,kind:string,banner_text:?string,text_color:?string,banner_color:?string,gradient_from:?string,gradient_to:?string,gradient_angle:int,icon:?string,pattern:string,animation:string,show_mobile:bool}> $roles */
    private function profileRoleBanners(array $roles): string
    {
        return ProfileRoleBannerHtml::render($roles, $this->basePath);
    }

    /** @return list<ProfileTab> */
    private function visibleSupportedTabs(UserProfile $profile, ?EntityId $viewerId): array
    {
        $tabs = array_values(array_filter(
            $profile->tabs,
            fn (ProfileTab $tab): bool => in_array(
                $tab->key,
                ['overview', 'portfolio', 'achievements', 'marketplace', 'about'],
                true,
            ) && ProfileTabVisibilityPolicy::allows($profile, $tab, $viewerId, $this->accessPolicy),
        ));
        usort(
            $tabs,
            static fn (ProfileTab $left, ProfileTab $right): int => $left->sortOrder <=> $right->sortOrder,
        );
        return $tabs;
    }

    private function overviewSection(
        UserProfile $profile,
        ?EntityId $viewerId,
    ): string {
        $content = '';
        if ($this->accessPolicy->canViewSection($profile, $profile->aboutVisibility, $viewerId)
            && $profile->about !== '') {
            $content .= '<div class="profile-overview-about">' . ProfileHtml::escape($profile->about) . '</div>';
        }

        $facts = '';
        if ($profile->location !== '' && $this->accessPolicy->canViewSection($profile, $profile->locationVisibility, $viewerId)) {
            $facts .= '<div><dt>Konum</dt><dd>' . ProfileHtml::escape($profile->location) . '</dd></div>';
        }
        if ($profile->interests !== '' && $this->accessPolicy->canViewSection($profile, $profile->interestsVisibility, $viewerId)) {
            $facts .= '<div><dt>İlgi alanları</dt><dd>' . ProfileHtml::escape($profile->interests) . '</dd></div>';
        }
        if ($facts !== '') {
            $content .= '<dl class="profile-overview-facts">' . $facts . '</dl>';
        }
        if ($content === '') {
            $content = '<p class="profile-overview-empty">Bu üye henüz profil bilgisi paylaşmamış.</p>';
        }

        return '<section class="profile-section" id="overview"><header><h2>Genel Bakış</h2></header>'
            . '<div class="profile-section-body">' . $content . '</div></section>';
    }

    private function portfolioSection(UserProfile $profile, ?EntityId $viewerId): string
    {
        if ($this->portfolio === null) {
            return '';
        }

        try {
            $projects = $this->portfolio->projects($viewerId, $profile->userId, false, 12);
        } catch (PermissionDeniedException|InvalidArgumentException) {
            return '';
        }

        $content = '';
        foreach ($projects as $project) {
            $href = $this->basePath->prepend('/portfolio/' . rawurlencode($project->projectId->value()));
            $content .= '<article class="profile-content-row"><div class="profile-content-kicker">'
                . ProfileHtml::escape($project->categoryKey)
                . ($project->featured ? ' · ' . (SiteLanguage::currentFromGlobals() === 'en' ? 'Featured' : 'Öne Çıkan') : '')
                . '</div><h3><a href="' . ProfileHtml::escape($href) . '">'
                . ProfileHtml::escape($project->title) . '</a></h3>'
                . ($project->summary === '' ? '' : '<p>' . ProfileHtml::escape($project->summary) . '</p>')
                . '</article>';
        }

        if ($content === '') {
            $content = '<p class="muted">Henüz yayımlanmış portfolyo projesi yok.</p>';
        }

        return '<section class="profile-section" id="portfolio"><header><h2>Portfolyo</h2></header><div class="profile-content-list">' . $content . '</div></section>';
    }

    private function trophySection(EntityId $userId, ?EntityId $viewerId): string
    {
        if($this->trophies===null)return '';

        try{
            $awards=$this->trophies->publicProfileAwards($userId,50);
        }catch(PermissionDeniedException|InvalidArgumentException){
            return '';
        }
        $history=[];
        if($viewerId!==null){
            try{$history=$this->trophies->profileHistory($viewerId,$userId,20);}
            catch(PermissionDeniedException|InvalidArgumentException){}
        }

        $cards='';
        foreach($awards as $item){
            $definition=$item['definition'];
            $grant=$item['grant'];
            $icon=$definition->iconPath===null?'':'<img class="trophy-icon" src="'
                .ProfileHtml::escape($this->basePath->prepend($definition->iconPath)).'" alt="">';
            $banner=$definition->bannerPath===null?'':'<img class="trophy-banner" src="'
                .ProfileHtml::escape($this->basePath->prepend($definition->bannerPath)).'" alt="">';
            $cards.='<article class="trophy-card">'.$banner.'<div class="trophy-card-body">'.$icon
                .'<div><div class="search-hit-type">'.ProfileHtml::escape($definition->kind->value)
                .' · Öncelik '.$definition->priority.'</div><h3>'.ProfileHtml::escape($definition->name).'</h3>'
                .($definition->description===''?'':'<p>'.ProfileHtml::escape($definition->description).'</p>')
                .'<p class="muted">Kazanım: '.ProfileHtml::escape($grant->awardedAt->format('Y-m-d H:i')).' UTC</p>'
                .'</div></div></article>';
        }
        if($cards==='')$cards='<p class="muted">Henüz görüntülenebilir kupa, rozet veya başarım yok.</p>';

        $timeline='';
        foreach($history as $item){
            $definition=$item['definition'];
            $event=$item['history'];
            $action=$event->action===TrophyHistoryAction::Awarded?'Kazanıldı':'Geri alındı';
            $timeline.='<li><strong>'.ProfileHtml::escape($definition->name).'</strong> · '
                .$action.' · '.ProfileHtml::escape($event->occurredAt->format('Y-m-d H:i')).' UTC</li>';
        }
        if($timeline!=='')$timeline='<div class="profile-subsection"><h3>Başarım geçmişi</h3><ul class="trophy-history">'.$timeline.'</ul></div>';

        return '<section class="profile-section" id="achievements"><header><h2>Kupa, Rozet ve Başarımlar</h2></header>'
            .'<div class="profile-section-body"><div class="trophy-grid">'.$cards.'</div>'.$timeline.'</div></section>';
    }

    private function trophyPreview(EntityId $userId): string
    {
        if ($this->trophies === null) {
            return '';
        }
        try {
            $awards = $this->trophies->publicProfileAwards($userId, 6);
        } catch (InvalidArgumentException) {
            return '';
        }
        if ($awards === []) {
            return '';
        }

        $items = '';
        foreach ($awards as $item) {
            $definition = $item['definition'];
            $grant = $item['grant'];
            $icon = $definition->iconPath === null
                ? '<span class="profile-badge-preview-icon" aria-hidden="true">✦</span>'
                : '<img class="profile-badge-preview-icon" loading="lazy" decoding="async" src="'
                    . ProfileHtml::escape($this->basePath->prepend($definition->iconPath)) . '" alt="">';
            $items .= '<a class="profile-badge-preview-item" href="#profile-panel-achievements">' . $icon
                . '<span><strong>' . ProfileHtml::escape($definition->name) . '</strong><small>'
                . ProfileHtml::escape($grant->awardedAt->format('d.m.Y')) . '</small></span></a>';
        }
        return '<section class="profile-side-card profile-badge-preview"><header><h2>Rozetler</h2>'
            . '<a href="#profile-panel-achievements">Tümünü gör <span aria-hidden="true">→</span></a></header>'
            . '<div class="profile-badge-preview-grid">' . $items . '</div></section>';
    }

    private function marketplaceSection(EntityId $userId,?EntityId $viewerId):string
    {
        if($this->marketplace===null)return '';
        try{
            $cards=$this->marketplace->browse(
                $viewerId,
                new MarketplaceListingQuery(sellerUserId:$userId,sort:MarketplaceListingSort::Featured),
                12,0
            );
        }catch(PermissionDeniedException|InvalidArgumentException){
            return '';
        }
        $content='';
        foreach($cards as $card){
            $content.='<article class="profile-content-row"><div class="profile-content-kicker">'
                .ProfileHtml::escape($card->categoryName).($card->featured?' · Öne Çıkan':'')
                .'</div><h3><a href="'.ProfileHtml::escape($this->basePath->prepend('/marketplace/listings/'.$card->listingId->value())).'">'
                .ProfileHtml::escape($card->title).'</a></h3><p class="muted">'
                .ProfileHtml::escape(number_format($card->price->minorUnits/100,2,',','.').' '.$card->price->currency)
                .'</p></article>';
        }
        if($content==='')$content='<p class="muted">Henüz herkese açık Marketplace ilanı yok.</p>';
        return '<section class="profile-section" id="marketplace"><header><h2>Marketplace</h2></header>'
            .'<div class="profile-content-list">'.$content.'</div></section>';
    }

    private function aboutSection(UserProfile $profile, ?EntityId $viewerId): string
    {
        if (!$this->accessPolicy->canViewSection($profile, $profile->aboutVisibility, $viewerId)) {
            return '';
        }

        $about = $profile->about === ''
            ? '<span class="muted">Henüz bir hakkımda metni eklenmemiş.</span>'
            : ProfileHtml::escape($profile->about);
        $signature = $profile->signature === ''
            ? ''
            : '<div class="profile-signature"><span class="profile-signature-label">İmza</span>'
                . ProfileHtml::escape($profile->signature) . '</div>';

        return '<section class="profile-section" id="about"><header><h2>Hakkımda</h2></header>'
            . '<div class="profile-section-body"><div class="about">' . $about . '</div>' . $signature . '</div></section>';
    }

    private function socialLinks(UserProfile $profile, ?EntityId $viewerId): string
    {
        $links = '';
        foreach ($profile->socialLinks as $link) {
            if (!$link instanceof SocialLink
                || !$this->accessPolicy->canViewSection($profile, $link->visibility, $viewerId)
            ) {
                continue;
            }
            $label = self::SOCIAL_LABELS[$link->key] ?? $link->key;
            $links .= '<a href="' . ProfileHtml::escape($link->url)
                . '" target="_blank" rel="nofollow noopener noreferrer">'
                . ProfileHtml::escape($label) . '</a>';
        }
        return $links;
    }

    private function relationshipControls(
        ?EntityId $viewerId,
        EntityId $profileUserId,
        string $directMessageAction = '',
    ): string
    {
        if ($viewerId === null || $this->relationships === null || $viewerId->value() === $profileUserId->value()) {
            return '';
        }

        try {
            $following = $this->relationships->isFollowing($viewerId, $profileUserId);
            $ignoring = $this->relationships->isIgnoring($viewerId, $profileUserId);
        } catch (SocialInteractionException|InvalidArgumentException) {
            return '';
        }

        return '<div class="profile-relationship-actions" data-user-relationship data-user-id="'
            . ProfileHtml::escape($profileUserId->value()) . '" data-following="' . ($following ? '1' : '0')
            . '" data-ignoring="' . ($ignoring ? '1' : '0') . '">'
            . '<button class="fx-btn" type="button" data-follow-toggle></button>'
            . $directMessageAction
            . '<button class="fx-btn" type="button" data-ignore-toggle></button>'
            . '<span class="relationship-status" data-relationship-status role="status" aria-live="polite"></span>'
            . '</div>';
    }

    private function musicPlayer(
        EntityId $userId,
        ?EntityId $viewerId,
        DateTimeImmutable $now,
        string $memberPath,
    ): string {
        if ($this->music === null) {
            return '';
        }

        $settings = $this->music->visiblePlayback($userId, $viewerId, $now);
        if ($settings === null) {
            return '';
        }

        if ($settings->sourceType === ProfileMusicSourceType::Upload) {
            $source = $memberPath . '/music';
        } else {
            try {
                $source = $this->music->externalUrl($userId, $viewerId, $now);
            } catch (ProfileException) {
                return '';
            }
        }
        if ($source === null) {
            return '';
        }

        $title = $settings->title === '' ? 'Profil müziği' : $settings->title;
        $autoplay = $settings->autoplay && $this->music->autoplayAllowed($userId);
        $loop = $settings->loop ? ' loop' : '';

        return '<section class="profilemusic" data-profile-music data-volume="' . $settings->volume
            . '" data-muted="' . ($settings->muted ? '1' : '0')
            . '" data-autoplay="' . ($autoplay ? '1' : '0') . '">'
            . '<div class="profilemusic-title">' . ProfileHtml::escape($title) . '</div>'
            . '<audio controls preload="metadata"' . $loop . ' src="' . ProfileHtml::escape($source)
            . '" aria-label="Profil müziği"></audio></section>';
    }
}
