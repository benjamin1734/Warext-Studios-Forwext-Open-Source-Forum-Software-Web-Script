<?php

declare(strict_types=1);

namespace Forwext\App\Web\Analytics;

use Forwext\App\Web\Admin\AdminAssetsHtml;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\Core\Analytics\Commerce\CommerceAnalyticsSnapshot;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Routing\BasePath;

final class CommerceAnalyticsHtml
{
    public static function page(CommerceAnalyticsSnapshot $snapshot, BasePath $basePath, string $viewerId, PermissionAuthorizer $authorizer): string
    {
        $base = self::e($basePath->prepend('/admin/analytics/commerce'));
        $overview = self::e($basePath->prepend('/admin/analytics'));
        $content = self::e($basePath->prepend('/admin/analytics/content'));
        $operations = self::e($basePath->prepend('/admin/analytics/operations'));
        $reports = self::e($basePath->prepend('/admin/analytics/reports'));

        $body = AnalyticsAdminNavHtml::header(
            $basePath,
            'commerce',
            'Pazar yeri, gelir, yönlendirme ve çekiliş analizleri',
            'Pazar yeri satış hunisi, ödeme akışı, dış bağlantı yönlendirmeleri, referans dönüşümleri ve çekiliş katılımı. Tüm dönemler UTC\'ye göredir.',
            $snapshot->windowDays,
            '/admin/analytics/commerce',
        );

        $body .= self::moneyTable($snapshot);
        $body .= self::advertisingTable($snapshot);

        $body .= '<section class="card acp-stack"><h2>Referans bağlantıları</h2><div class="stats-grid">'
            . self::stat('Bağlantı tıklaması', $snapshot->referralClicks, 'Seçilen dönemdeki tıklamalar')
            . self::stat('İlişkilendirilen hesap', $snapshot->referralAttributed, 'Dönemde ilişkilendirilen kayıtlar')
            . self::stat('İnceleme bekleyen', $snapshot->referralReview, 'Kontrolü devam eden kayıtlar')
            . self::stat('Onaylanan', $snapshot->referralQualified, 'Koşulları karşılayan kayıtlar')
            . self::stat('Reddedilen', $snapshot->referralRejected, 'Koşulları karşılamayan kayıtlar')
            . self::stat('Ödül birimi', $snapshot->referralRewardUnits, 'Dönemde verilen ödül birimleri')
            . self::stat('Tıklamadan ilişkilendirmeye', self::rate($snapshot->referralAttributionConversion), 'Dönüşüm oranı')
            . self::stat('İlişkilendirmeden onaya', self::rate($snapshot->referralQualifiedConversion), 'Onaylanan kayıtların oranı')
            . '</div></section>';

        $body .= self::referralTable($snapshot);

        $body .= '<section class="card acp-stack"><h2>Çekiliş katılımı</h2><div class="stats-grid">'
            . self::stat('Yeni çekiliş', $snapshot->giveawaysCreated, 'Seçilen dönemde açılan çekilişler')
            . self::stat('Katılımcı', $snapshot->giveawayParticipants, 'Tekil katılımcı sayısı')
            . self::stat('Katılım sayısı', $snapshot->giveawayEntries, 'Toplam çekiliş hakkı')
            . self::stat('Çekiliş işlemi', $snapshot->giveawayDraws, 'Çekiliş ve yeniden çekiliş sayısı')
            . '</div></section>';

        $body .= self::giveawayTable($snapshot);

        $body .= '<section class="card acp-stack"><h2>Veri sınırları</h2>'
            . '<p class="muted">Para değerleri farklı para birimleri arasında toplanmaz. Pazar yeri brüt işlem hacmi (GMV), sipariş geçmişindeki '
            . 'ilk başarılı ödeme ile ilişkilendirilen sipariş tutarıdır. İade satırı, dönemde başarıyla tamamlanan iadeleri gösterir; '
            . 'net ödeme akışı GMV eksi iadeler olarak hesaplanır ve eski satışlara yapılan iadeler nedeniyle negatif olabilir. Bu değer platform kârı değildir.</p>'
            . '<p class="muted">Reklam geliri kesinleşmiş ödeme değildir; kampanyalarda tanımlı gösterim ve tıklamalardan hesaplanan tahmini değerdir. '
            . 'Dış bağlantı tıklama oranı, ilan görüntüleme kaydı tutulmaya başlandığından sonraki verileri kullanır; eski trafik sonradan eklenmez.</p>'
            . '<p class="muted">Referans bağlantısı analizleri IP adresi veya cihaz parmak izi kullanmaz; yalnız kampanya, durum, tıklama ve ödül bilgilerini işler. '
            . 'Çekiliş analizleri ağ veya cihaz parmak izi kullanmaz.</p>'
            . '<p class="muted">Üretildi: '.self::e($snapshot->generatedAt->format('Y-m-d H:i:s')).' UTC</p></section>';

        return ProfileHtml::page(
            'Pazar yeri, gelir, yönlendirme ve çekiliş analizleri',
            $body,
            $basePath,
            breadcrumbs: AdminAssetsHtml::breadcrumbTrail('Pazar yeri, gelir, yönlendirme ve çekiliş analizleri', 'Analiz ve Raporlama'),
            authenticated: true,
            viewerId: $viewerId,
            headAssets: AdminAssetsHtml::headAssets($basePath),
            staffAuthorizer: $authorizer,
        );
    }

    private static function moneyTable(CommerceAnalyticsSnapshot $snapshot): string
    {
        $body = '<section class="card acp-stack acp-table-wrap"><h2>Pazar yeri satış hacmi ve ödeme akışı</h2>'
            . '<table class="acp-data-table"><thead><tr>'
            . '<th class="acp-text-start">Para birimi</th><th>Ödenen sipariş</th><th>GMV</th><th>İade</th><th>Net ödeme akışı</th>'
            . '</tr></thead><tbody>';
        if ($snapshot->marketplaceMoney === []) {
            $body .= '<tr><td colspan="5" class="muted">Para akışı verisi yok.</td></tr>';
        }
        foreach ($snapshot->marketplaceMoney as $row) {
            $body .= '<tr><td>'.self::e($row['currency']).'</td>'
                . '<td>'.self::n($row['paid_orders']).'</td>'
                . '<td>'.self::money($row['gmv_minor'], $row['currency']).'</td>'
                . '<td>'.self::money($row['refund_minor'], $row['currency']).'</td>'
                . '<td>'.self::money($row['net_payment_flow_minor'], $row['currency']).'</td></tr>';
        }
        return $body.'</tbody></table></section>';
    }

    private static function advertisingTable(CommerceAnalyticsSnapshot $snapshot): string
    {
        $body = '<section class="card acp-stack acp-table-wrap"><h2>Advertising estimated revenue</h2>'
            . '<table class="acp-data-table"><thead><tr>'
            . '<th class="acp-text-start">Currency</th><th>Impression</th><th>Click</th><th>CTR</th><th>Estimated revenue</th>'
            . '</tr></thead><tbody>';
        if ($snapshot->advertisingRevenue === []) {
            $body .= '<tr><td colspan="5" class="muted">Advertising event verisi yok.</td></tr>';
        }
        foreach ($snapshot->advertisingRevenue as $row) {
            $body .= '<tr><td>'.self::e($row['currency']).'</td>'
                . '<td>'.self::n($row['impressions']).'</td><td>'.self::n($row['clicks']).'</td>'
                . '<td>'.self::rate($row['ctr']).'</td>'
                . '<td>'.self::money($row['estimated_revenue_minor'], $row['currency']).'</td></tr>';
        }
        return $body.'</tbody></table></section>';
    }

    private static function referralTable(CommerceAnalyticsSnapshot $snapshot): string
    {
        $body = '<section class="card acp-stack acp-table-wrap"><h2>Referral campaign conversion</h2>'
            . '<table class="acp-data-table"><thead><tr>'
            . '<th class="acp-text-start">Campaign</th><th>Click</th><th>Attributed</th><th>Review</th><th>Qualified</th>'
            . '<th>Rejected</th><th>Reward units</th><th>Click→Attr.</th><th>Attr.→Qualified</th>'
            . '</tr></thead><tbody>';
        if ($snapshot->referralCampaigns === []) {
            $body .= '<tr><td colspan="9" class="muted">Referral campaign verisi yok.</td></tr>';
        }
        foreach ($snapshot->referralCampaigns as $row) {
            $body .= '<tr><td>'.self::e($row['name'].' · '.$row['campaign_key']).'</td>'
                . '<td>'.self::n($row['clicks']).'</td><td>'.self::n($row['attributed']).'</td>'
                . '<td>'.self::n($row['review']).'</td><td>'.self::n($row['qualified']).'</td>'
                . '<td>'.self::n($row['rejected']).'</td><td>'.self::n($row['reward_units']).'</td>'
                . '<td>'.self::rate($row['click_to_attribution']).'</td>'
                . '<td>'.self::rate($row['attribution_to_qualified']).'</td></tr>';
        }
        return $body.'</tbody></table></section>';
    }

    private static function giveawayTable(CommerceAnalyticsSnapshot $snapshot): string
    {
        $body = '<section class="card acp-stack acp-table-wrap"><h2>Çekiliş sonuçları</h2>'
            . '<table class="acp-data-table"><thead><tr>'
            . '<th class="acp-text-start">Çekiliş</th><th>Durum</th><th>Katılımcı</th><th>Katılım sayısı</th><th>Çekiliş işlemi</th>'
            . '</tr></thead><tbody>';
        if ($snapshot->giveaways === []) {
            $body .= '<tr><td colspan="5" class="muted">Çekiliş katılım verisi yok.</td></tr>';
        }
        foreach ($snapshot->giveaways as $row) {
            $body .= '<tr><td>'.self::e($row['title']).'</td><td>'.self::e($row['state']).'</td>'
                . '<td>'.self::n($row['participants']).'</td><td>'.self::n($row['entries']).'</td>'
                . '<td>'.self::n($row['draws']).'</td></tr>';
        }
        return $body.'</tbody></table></section>';
    }

    private static function stat(string $label, int|string $value, string $hint): string
    {
        $display = is_int($value) ? self::n($value) : $value;
        return '<div class="card stat"><span class="muted">'.self::e($label).'</span>'
            . '<strong>'.self::e($display).'</strong><small class="muted">'.self::e($hint).'</small></div>';
    }

    private static function money(int $minor, string $currency): string
    {
        $negative = $minor < 0;
        $absolute = abs($minor);
        $value = number_format($absolute / 100, 2, ',', '.');
        return self::e(($negative ? '-' : '').$value.' '.$currency);
    }

    private static function rate(?float $rate): string
    {
        return $rate === null ? '—' : self::e(number_format($rate, 1, ',', '.').'%');
    }

    private static function n(int $value): string
    {
        return number_format($value, 0, ',', '.');
    }

    private static function e(string $value): string
    {
        return ProfileHtml::escape($value);
    }
}
