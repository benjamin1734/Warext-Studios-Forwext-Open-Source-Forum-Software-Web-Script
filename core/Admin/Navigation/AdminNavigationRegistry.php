<?php

declare(strict_types=1);

namespace Forwext\Core\Admin\Navigation;

use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Domain\Entity\EntityId;
use InvalidArgumentException;

final readonly class AdminNavigationRegistry
{
    /** @var list<AdminNavigationItem> */
    private array $items;

    /** @param list<AdminNavigationItem> $items */
    public function __construct(
        private PermissionAuthorizer $authorizer,
        array $items,
    ) {
        $keys = [];
        foreach ($items as $item) {
            if (!$item instanceof AdminNavigationItem) {
                throw new InvalidArgumentException('Admin navigation registry contains an invalid item.');
            }
            if (isset($keys[$item->key])) {
                throw new InvalidArgumentException('Admin navigation item keys must be unique.');
            }
            $keys[$item->key] = true;
        }
        usort(
            $items,
            static fn (AdminNavigationItem $left, AdminNavigationItem $right): int => [
                $left->section->sortOrder(),
                $left->label,
                $left->key,
            ] <=> [
                $right->section->sortOrder(),
                $right->label,
                $right->key,
            ],
        );
        $this->items = array_values($items);
    }

    public static function withCoreDefaults(PermissionAuthorizer $authorizer): self
    {
        return new self($authorizer, [
            new AdminNavigationItem(
                'admin.users',
                'Kullanıcı Yönetimi',
                'Kullanıcı arama, hesap geçmişi ve doğrudan grup/rol atamaları.',
                AdminNavigationSection::UsersAccess,
                '/admin/users',
                ['acp.users.manage'],
                ['user', 'kullanıcı', 'account', 'group', 'role', 'history'],
            ),
            new AdminNavigationItem(
                'admin.access',
                'Gruplar, Roller ve Yetkiler',
                'Üye grupları, ekip rolleri, profil rozetleri ve yetki denetimi.',
                AdminNavigationSection::UsersAccess,
                '/admin/access',
                ['acp.permissions.manage'],
                ['group', 'role', 'banner', 'permission', 'analyzer', 'yetki'],
            ),
            new AdminNavigationItem(
                'admin.forums',
                'Forum Yapısı',
                'Kategori, forum, sayfa ve bağlantıları düzenle; forum ayarlarını yönet.',
                AdminNavigationSection::ForumContent,
                '/admin/forums',
                ['acp.forums.manage'],
                ['forum', 'node', 'category', 'visibility', 'approval'],
            ),
            new AdminNavigationItem(
                'admin.tags',
                'Etiketler ve SEO',
                'Forum etiketlerini ekle ve düzenle; arama sonucu başlıklarını, açıklamaları ve rehber içeriklerini yönet.',
                AdminNavigationSection::ForumContent,
                '/admin/tags',
                ['acp.forums.manage'],
                ['tag', 'etiket', 'seo', 'arama motoru', 'index'],
            ),
            new AdminNavigationItem(
                'admin.content',
                'İçerik Yönetimi',
                'Konuları ve mesajları incele; onay bekleyen içerikleri ve güncellik durumunu yönet.',
                AdminNavigationSection::ForumContent,
                '/admin/content',
                ['acp.content.view'],
                ['content', 'thread', 'post', 'approval', 'freshness'],
            ),
            new AdminNavigationItem(
                'admin.content.manager',
                'Kullanıcı içerik yöneticisi',
                'İzin kapsamındaki konu ve mesaj işlemlerini önizle, kuyruğa al ve takip et.',
                AdminNavigationSection::ForumContent,
                '/content-manager',
                ['content_manager.execute'],
                ['bulk', 'toplu işlem', 'content manager', 'içerik yöneticisi'],
            ),
            new AdminNavigationItem(
                'admin.faq',
                'SSS ve yardım içeriği',
                'Yardım merkezi kategorilerini, makaleleri ve destek taslaklarını yönet.',
                AdminNavigationSection::ForumContent,
                '/faq/manage',
                ['faq.manage'],
                ['faq', 'sss', 'yardım merkezi', 'bilgi tabanı', 'destek taslakları'],
            ),
            new AdminNavigationItem(
                'admin.moderation',
                'Moderasyon Özeti',
                'Rapor, uyarı ve denetim sayılarını görüntüle; işlemleri ilgili moderasyon ekranlarında aç.',
                AdminNavigationSection::Moderation,
                '/admin/moderation',
                ['acp.moderation.view'],
                ['report', 'approval', 'warning', 'ban', 'audit', 'oversight', 'abuse', 'görev', 'özet', 'summary'],
            ),
            new AdminNavigationItem(
                'admin.moderation.workspace',
                'Moderasyon çalışma alanı',
                'Raporları, onay kuyruğunu ve moderasyon görevlerini tek çalışma alanında aç.',
                AdminNavigationSection::Moderation,
                '/moderation',
                ['moderation.access'],
                ['moderasyon', 'rapor', 'görev', 'iş kuyruğu'],
            ),
            new AdminNavigationItem(
                'admin.moderation.approvals',
                'Onay kuyruğu',
                'Onay bekleyen konu ve içerikleri incele.',
                AdminNavigationSection::Moderation,
                '/moderation/approval',
                ['moderation.manage'],
                ['onay', 'approval', 'kuyruk', 'bekleyen içerik'],
                ['moderation.access'],
            ),
            new AdminNavigationItem(
                'admin.moderation.freshness',
                'Konu güncellik incelemeleri',
                'Güncellik eşiğine ulaşan konuları ve bakım kuyruğunu incele.',
                AdminNavigationSection::Moderation,
                '/moderation/freshness',
                ['forum.thread.freshness.review'],
                ['freshness', 'stale', 'konu güncelliği', 'bakım kuyruğu'],
            ),
            new AdminNavigationItem(
                'admin.moderation.freshness.policy',
                'Konu güncellik politikaları',
                'Forum bazında otomatik güncellik ve moderatör inceleme eşiklerini ayarla.',
                AdminNavigationSection::Moderation,
                '/moderation/freshness/policy',
                ['forum.thread.freshness.manage_policy'],
                ['freshness policy', 'güncellik politikası', 'stale eşikleri'],
            ),
            new AdminNavigationItem(
                'admin.moderation.discipline',
                'Uyarılar ve kısıtlamalar',
                'Üyelere ait uyarı, kısıtlama ve yasaklama kayıtlarını yönet.',
                AdminNavigationSection::Moderation,
                '/moderation/discipline',
                ['moderation.discipline.view'],
                ['disiplin', 'uyarı', 'yasak', 'kısıtlama'],
                ['moderation.access'],
            ),
            new AdminNavigationItem(
                'admin.moderation.abuse',
                'Spam ve kötüye kullanım',
                'Otomatik koruma kurallarını ve kötüye kullanım olaylarını incele.',
                AdminNavigationSection::Moderation,
                '/moderation/abuse',
                ['moderation.abuse.view'],
                ['spam', 'anti-abuse', 'kötüye kullanım', 'koruma'],
                ['moderation.access'],
            ),
            new AdminNavigationItem(
                'admin.moderation.audit',
                'Moderasyon denetim kayıtları',
                'Yetkili işlemlerinin denetim akışını görüntüle.',
                AdminNavigationSection::Moderation,
                '/moderation/audit',
                ['audit.view'],
                ['audit', 'denetim', 'işlem geçmişi'],
            ),
            new AdminNavigationItem(
                'admin.moderation.oversight',
                'Bağımsız moderasyon denetimi',
                'Denetim vakalarını ve inceleme bayraklarını yönet.',
                AdminNavigationSection::Moderation,
                '/moderation/oversight',
                ['audit.view'],
                ['bağımsız denetim', 'oversight', 'vaka', 'inceleme'],
            ),
            new AdminNavigationItem(
                'admin.support',
                'Destek Talepleri',
                'Açık destek taleplerini, sorumlu atamalarını ve yanıt sürelerini takip et.',
                AdminNavigationSection::Support,
                '/admin/support',
                ['support.ticket.view_all'],
                ['ticket', 'destek', 'sla', 'talep', 'assignment'],
                ['acp.access', 'support.ticket.management_team'],
            ),
            new AdminNavigationItem(
                'admin.bugs',
                'Hata Bildirimleri',
                'Hata kayıtlarını sınıflandır, sorumlu ata ve tekrar eden bildirimleri birleştir.',
                AdminNavigationSection::Support,
                '/bugs/staff',
                ['bug.report.view_all'],
                ['bug', 'hata', 'duplicate', 'severity', 'report'],
            ),
            new AdminNavigationItem(
                'admin.marketplace.categories',
                'Pazar yeri kategorileri',
                'İlan kategorilerini, alt kategorileri ve ek alanları yapılandır.',
                AdminNavigationSection::Commerce,
                '/admin/marketplace/categories',
                ['marketplace.category.manage'],
                ['marketplace', 'kategori', 'category', 'custom field'],
            ),
            new AdminNavigationItem(
                'admin.payments',
                'Ödemeler',
                'Ödeme denemelerini ve sağlayıcı durumunu izle; yetkili iadeleri yönet.',
                AdminNavigationSection::Commerce,
                '/admin/payments',
                ['payment.manage'],
                ['payment', 'ödeme', 'refund', 'provider'],
            ),
            new AdminNavigationItem(
                'admin.forum-store',
                'Forum Mağazası',
                'Forwext ürün kataloğunu ve üyelik dışı sipariş taleplerini Marketplace’ten ayrı yönet.',
                AdminNavigationSection::Commerce,
                '/admin/store',
                ['store.manage'],
                ['forum mağazası', 'forwext store', 'ürün kataloğu', 'reklam ürünü', 'süresiz ürün'],
            ),
            new AdminNavigationItem(
                'admin.subscriptions',
                'Abonelikler ve Üyelik Yükseltmeleri',
                'Üyelik planlarını, sürelerini, rol bağlantılarını, yenileme ve bitiş tarihlerini yönet.',
                AdminNavigationSection::Commerce,
                '/admin/subscriptions',
                ['subscription.manage_all'],
                ['subscription', 'abonelik', 'upgrade', 'plan', 'renewal', 'expiry'],
            ),
            new AdminNavigationItem(
                'admin.advertising',
                'Reklamlar ve Duyurular',
                'Reklam alanlarını, hedeflemeyi, kampanyaları ve duyuru performansını yönet.',
                AdminNavigationSection::Commerce,
                '/admin/advertising',
                ['ads.manage', 'notice.manage'],
                ['advertising', 'reklam', 'notice', 'placement', 'campaign'],
            ),
            new AdminNavigationItem(
                'admin.analytics',
                'Forum İstatistikleri',
                'Forum büyümesi, aktif kullanıcılar, içerik ve ana forum metrikleri.',
                AdminNavigationSection::Analytics,
                '/admin/analytics',
                ['analytics.view_site', 'analytics.view_forum'],
                ['analytics', 'dau', 'mau', 'growth', 'forum'],
            ),
            new AdminNavigationItem(
                'admin.analytics.content',
                'İçerik ve Etkileşim',
                'İçerik performansını, tepkileri ve arama kullanımını incele.',
                AdminNavigationSection::Analytics,
                '/admin/analytics/content',
                ['analytics.view_site', 'analytics.view_content'],
                ['content', 'engagement', 'search', 'reaction'],
            ),
            new AdminNavigationItem(
                'admin.analytics.operations',
                'Operasyon Analizleri',
                'Moderasyon, destek ve hata süreçlerinin operasyonel metrikleri.',
                AdminNavigationSection::Analytics,
                '/admin/analytics/operations',
                ['analytics.view_site', 'analytics.view_operations'],
                ['operations', 'moderation', 'support', 'bug', 'sla'],
            ),
            new AdminNavigationItem(
                'admin.analytics.commerce',
                'Ticaret Analizleri',
                'Pazar yeri, gelir, yönlendirme ve kampanya dönüşüm verilerini incele.',
                AdminNavigationSection::Analytics,
                '/admin/analytics/commerce',
                ['analytics.view_site', 'analytics.view_commerce'],
                ['commerce', 'revenue', 'gmv', 'marketplace', 'referral'],
            ),
            new AdminNavigationItem(
                'admin.analytics.reports',
                'Rapor Oluşturucu',
                'Filtrelenebilir ve kaydedilebilir istatistik raporları hazırla.',
                AdminNavigationSection::Analytics,
                '/admin/analytics/reports',
                ['analytics.view_site', 'analytics.report.use'],
                ['report', 'rapor', 'export', 'saved report'],
            ),
            new AdminNavigationItem(
                'admin.navigation',
                'Gezinme menüsü yönetimi',
                'Ana menü bağlantılarını, sıralamayı, hedef kitleyi, görünürlüğü ve özel bağlantıları yönet.',
                AdminNavigationSection::Appearance,
                '/admin/navigation',
                ['acp.navigation.manage'],
                ['navigation', 'navigasyon', 'menu', 'menü', 'link', 'navbar'],
            ),
            new AdminNavigationItem(
                'admin.appearance',
                'Görünüm Stüdyosu',
                'Hazır tasarım ayarlarını ara, önizle ve görünümü adım adım düzenle.',
                AdminNavigationSection::Appearance,
                '/admin/appearance',
                ['appearance.manage'],
                ['appearance', 'görünüm', 'preset', 'preview', 'tema', 'layout'],
            ),
            new AdminNavigationItem(
                'admin.themes',
                'Tema, Şablon ve Dil',
                'Temaları, metinleri ve özel CSS/JavaScript kodlarını sürümleyerek düzenle.',
                AdminNavigationSection::Appearance,
                '/admin/appearance/themes',
                ['appearance.theme.manage'],
                ['theme', 'tema', 'template', 'şablon', 'language', 'phrase', 'css'],
            ),
            new AdminNavigationItem(
                'admin.appearance.background',
                'Arka plan görseli',
                'Site genelindeki arka plan görselini yükle, değiştir veya kaldır.',
                AdminNavigationSection::Appearance,
                '/admin/appearance/background',
                ['appearance.manage'],
                ['background', 'arka plan', 'görsel', 'kapak'],
            ),
            new AdminNavigationItem(
                'admin.layout',
                'Sayfa Düzeni Tasarımcısı',
                'Bileşenleri sayfa alanlarına yerleştir; cihaz ve hedef kitleye göre önizle.',
                AdminNavigationSection::Appearance,
                '/admin/appearance/layout',
                ['appearance.manage'],
                ['layout', 'widget', 'slot', 'sidebar', 'header', 'footer'],
            ),
            new AdminNavigationItem(
                'admin.modules',
                'Forwext Modülleri',
                'Modülleri etkinleştir, ayarlarını yönet ve kaldırırken verilerin nasıl ele alınacağını seç.',
                AdminNavigationSection::System,
                '/admin/modules',
                ['module.manage'],
                ['module', 'modül', 'lifecycle', 'dependency', 'conflict', 'uninstall', 'scope'],
            ),
            new AdminNavigationItem(
                'admin.integrations',
                'Sistem ve Entegrasyonlar',
                'E-posta, OAuth, bot koruması, yapay zekâ, dosya saklama, önbellek, arama, API ve webhook ayarları.',
                AdminNavigationSection::System,
                '/admin/integrations',
                \Forwext\Core\Admin\Integration\SystemIntegrationAccessPolicy::navigationPermissions(),
                ['integration', 'entegrasyon', 'mail', 'smtp', 'oauth', 'turnstile', 'ai', 'storage', 's3', 'cache', 'redis', 'queue', 'search', 'realtime', 'api', 'webhook', 'secret'],
            ),
            new AdminNavigationItem(
                'admin.system.operations',
                'Sistem Operasyon Merkezi',
                'Sistem sağlığını, kayıtları, zamanlanmış işleri, bütünlük denetimini, yedekleri ve onarımı yönet.',
                AdminNavigationSection::System,
                '/admin/system/operations',
                [
                    'system.health.view',
                    'system.logs.view',
                    'system.jobs.manage',
                    'system.backup.manage',
                    'system.maintenance.manage',
                    'system.repair.manage',
                ],
                ['health', 'capability', 'log', 'job', 'queue', 'cron', 'integrity', 'backup', 'maintenance', 'repair'],
            ),
            new AdminNavigationItem(
                'admin.rewards',
                'Ödül Sağlayıcıları',
                'Ödül türlerini ve sağlayıcı bağlantılarını tanımla; başarısız işlemleri yeniden dene.',
                AdminNavigationSection::Commerce,
                '/admin/rewards',
                ['reward.manage'],
                ['reward', 'ödül', 'provider', 'grant', 'binding'],
            ),
            new AdminNavigationItem(
                'admin.referrals',
                'Referans kampanyaları',
                'Davet kampanyalarını, hak edişleri ve risk inceleme kuyruğunu yönet.',
                AdminNavigationSection::Commerce,
                '/referrals/manage',
                ['referral.manage'],
                ['referans', 'davet', 'campaign', 'anti-fraud', 'attribution'],
            ),
            new AdminNavigationItem(
                'admin.promotions',
                'Kullanıcı Terfileri',
                'Kurallara göre üyelik grubu yükseltmelerini ve ödül atamalarını otomatikleştir.',
                AdminNavigationSection::UsersAccess,
                '/admin/promotions',
                ['promotion.manage'],
                ['promotion', 'terfi', 'otomatik', 'rule', 'reward'],
            ),
            new AdminNavigationItem(
                'admin.trophies',
                'Kupalar, Rozetler ve Başarımlar',
                'Başarım kurallarını tanımla, değerlendir ve gerektiğinde üyeye elle ver.',
                AdminNavigationSection::Community,
                '/admin/trophies',
                ['trophy.manage', 'trophy.award'],
                ['trophy', 'rozet', 'başarım', 'achievement', 'award'],
            ),
            new AdminNavigationItem(
                'admin.easter-eggs',
                'Sürpriz İçerikler',
                'Sürpriz içeriklerin tetikleyicilerini, tarihlerini ve hangi üyelere görüneceğini ayarla.',
                AdminNavigationSection::Community,
                '/admin/easter-eggs',
                ['easteregg.manage'],
                ['easter egg', 'trigger', 'route', 'badge', 'animation'],
            ),
            new AdminNavigationItem(
                'admin.giveaways',
                'Çekiliş yönetimi',
                'Çekilişleri, katılım koşullarını, kazanan seçimini ve kanıt kayıtlarını yönet.',
                AdminNavigationSection::Community,
                '/giveaways/manage',
                ['giveaway.manage', 'giveaway.create'],
                ['çekiliş', 'giveaway', 'kazanan', 'ödül'],
            ),
        ]);
    }

    /** @param iterable<AdminNavigationItem> $extensionItems */
    public static function withExtensions(
        PermissionAuthorizer $authorizer,
        iterable $extensionItems,
    ): self {
        $core = self::withCoreDefaults($authorizer);
        $items = $core->items;
        foreach ($extensionItems as $item) {
            if (!$item instanceof AdminNavigationItem) {
                throw new InvalidArgumentException('Admin navigation extension contains an invalid item.');
            }
            $items[] = $item;
        }

        return new self($authorizer, $items);
    }

    /** @return list<AdminNavigationItem> */
    public function visible(EntityId $actor): array
    {
        return array_values(array_filter(
            $this->items,
            fn (AdminNavigationItem $item): bool => $this->isAccessible($actor, $item),
        ));
    }

    /** @return list<AdminNavigationItem> */
    public function visibleAdminItems(EntityId $actor): array
    {
        return array_values(array_filter(
            $this->items,
            fn (AdminNavigationItem $item): bool => $this->isAdminPath($item)
                && $this->isAccessible($actor, $item),
        ));
    }

    /** @return list<AdminNavigationItem> */
    public function search(EntityId $actor, string $query): array
    {
        return array_values(array_filter(
            $this->visible($actor),
            static fn (AdminNavigationItem $item): bool => $item->matches($query),
        ));
    }

    /** @return list<AdminNavigationItem> */
    public function searchAdminItems(EntityId $actor, string $query): array
    {
        return array_values(array_filter(
            $this->visibleAdminItems($actor),
            static fn (AdminNavigationItem $item): bool => $item->matches($query),
        ));
    }

    public function accessible(EntityId $actor, string $key): ?AdminNavigationItem
    {
        $item = $this->find($key);

        return $item !== null && $this->isAccessible($actor, $item) ? $item : null;
    }

    public function accessibleAdminItem(EntityId $actor, string $key): ?AdminNavigationItem
    {
        $item = $this->find($key);

        return $item !== null && $this->isAdminPath($item) && $this->isAccessible($actor, $item)
            ? $item
            : null;
    }

    public function find(string $key): ?AdminNavigationItem
    {
        foreach ($this->items as $item) {
            if ($item->key === $key) {
                return $item;
            }
        }

        return null;
    }

    /**
     * Resolves the most specific ACP navigation entry that owns a request path.
     * Child routes inherit the same feature permission as their parent page.
     */
    public function forPath(string $path): ?AdminNavigationItem
    {
        if ($path === '/admin/sidebar-navigation') {
            $path = '/admin/navigation';
        }
        if ($path === '/admin' || $path === '/admin/') {
            return null;
        }
        $match = null;
        foreach ($this->items as $item) {
            if ($path !== $item->path && !str_starts_with($path, rtrim($item->path, '/') . '/')) {
                continue;
            }
            if ($match === null || strlen($item->path) > strlen($match->path)) {
                $match = $item;
            }
        }

        return $match;
    }

    public function hasAccessibleItems(EntityId $actor): bool
    {
        foreach ($this->items as $item) {
            if ($this->isAccessible($actor, $item)) {
                return true;
            }
        }

        return false;
    }

    /** Returns true only when the actor can open at least one ACP module. */
    public function hasAccessibleAdminItems(EntityId $actor): bool
    {
        return $this->visibleAdminItems($actor) !== [];
    }

    public function allowsItem(EntityId $actor, AdminNavigationItem $item): bool
    {
        return $this->isAccessible($actor, $item);
    }

    private function isAccessible(EntityId $actor, AdminNavigationItem $item): bool
    {
        foreach ($item->requiredAllPermissions as $permission) {
            if (!$this->authorizer->allows($actor, PermissionKey::fromString($permission))) {
                return false;
            }
        }

        foreach ($item->requiredAnyPermissions as $permission) {
            if ($this->authorizer->allows($actor, PermissionKey::fromString($permission))) {
                return true;
            }
        }

        return false;
    }

    private function isAdminPath(AdminNavigationItem $item): bool
    {
        return str_starts_with($item->path, '/admin/');
    }
}

