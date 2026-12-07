<?php

declare(strict_types=1);

namespace Forwext\App\Web\Analytics;

use Forwext\App\Web\Admin\AdminAssetsHtml;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\Core\Analytics\Dashboard\ForumAnalyticsSnapshot;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Routing\BasePath;

final class ForumAnalyticsHtml
{
    public static function page(ForumAnalyticsSnapshot $snapshot, BasePath $basePath, string $viewerId, PermissionAuthorizer $authorizer): string
    {
        $base = self::e($basePath->prepend('/admin/analytics'));
        $content = self::e($basePath->prepend('/admin/analytics/content'));
        $operations = self::e($basePath->prepend('/admin/analytics/operations'));
        $commerce = self::e($basePath->prepend('/admin/analytics/commerce'));
        $reports = self::e($basePath->prepend('/admin/analytics/reports'));
        $body = AnalyticsAdminNavHtml::header(
            $basePath,
            'overview',
            'Forum analizleri',
            'Site geneli büyüme, aktif kullanıcı ve içerik üretim metrikleri. Saatler UTC tabanlıdır.',
            $snapshot->windowDays,
            '/admin/analytics',
        );

        $body .= '<div class="stats-grid acp-stack acp-stat-grid">'
            . self::stat('DAU', $snapshot->dau, 'Bugün benzersiz aktif hesap')
            . self::stat('MAU', $snapshot->mau, 'Son 30 gün benzersiz aktif hesap')
            . self::stat('Aktif hesap', $snapshot->activeAccounts, 'Durumu etkin olan hesaplar')
            . self::stat('Çevrimiçi', $snapshot->onlineNow, 'Son 5 dakikada etkin olanlar')
            . self::stat('24 saatte en yüksek çevrimiçi sayısı', $snapshot->onlinePeak24h, 'Beş dakikalık aralıklarla ölçülür')
            . self::stat('7 günde en yüksek çevrimiçi sayısı', $snapshot->onlinePeak7d, 'Beş dakikalık aralıklarla ölçülür')
            . self::stat('7 günlük geri dönüş', self::rate($snapshot->retention7), '7 gün önce etkin olup bugün yeniden etkin olanlar')
            . self::stat('30 günlük geri dönüş', self::rate($snapshot->retention30), '30 gün önce etkin olup bugün yeniden etkin olanlar')
            . '</div>';

        $body .= '<section class="card acp-stack acp-report-section"><h2>Büyüme</h2>'
            . '<div class="stats-grid">'
            . self::growth('Kayıtlar', $snapshot->registrationsWindow, $snapshot->registrationsPreviousWindow)
            . self::growth('Konular', $snapshot->threadsWindow, $snapshot->threadsPreviousWindow)
            . self::growth('Mesajlar', $snapshot->postsWindow, $snapshot->postsPreviousWindow)
            . self::stat('Bugünkü kayıt', $snapshot->registrationsToday, 'UTC gün')
            . self::stat('Toplam konu', $snapshot->threadsTotal, 'Görünür, silinmemiş, birleştirilmemiş')
            . self::stat('Toplam mesaj', $snapshot->postsTotal, 'Görünür ve silinmemiş içerik')
            . '</div></section>';

        $body .= '<section class="card acp-stack acp-table-wrap acp-report-section"><h2>Günlük trend</h2>'
            . '<p class="muted">Kayıt/konu/mesaj sayıları authoritative domain tablolarından; aktif kullanıcı sayısı pseudonymous analytics eventlerinden hesaplanır.</p>'
            . '<table class="acp-data-table"><thead><tr>'
            . '<th class="acp-text-start">Gün (UTC)</th><th>Kayıt</th><th>Konu</th><th>Mesaj</th><th>Aktif kullanıcı</th>'
            . '</tr></thead><tbody>';
        foreach ($snapshot->daily as $row) {
            $body .= '<tr><td>'.self::e($row->day->format('Y-m-d')).'</td>'
                . '<td class="acp-text-center">'.self::n($row->registrations).'</td>'
                . '<td class="acp-text-center">'.self::n($row->threads).'</td>'
                . '<td class="acp-text-center">'.self::n($row->posts).'</td>'
                . '<td class="acp-text-center">'.self::n($row->activeUsers).'</td></tr>';
        }
        $body .= '</tbody></table></section>';

        $body .= '<section class="card acp-stack acp-report-section acp-report-notes"><h2>Veri sınırları</h2>'
            . '<p class="muted">DAU/MAU, peak ve aktivite retention metrikleri ham kullanıcı kimliği yerine installation-specific HMAC actor hash kullanır. '
            . 'Kayıt, konu ve mesaj sayıları analytics event kaybından etkilenmemesi için doğrudan domain tablolarından okunur. '
            . 'Bu ekran site-geneli BI izni olmadan açılamaz.</p>'
            . '<p class="muted">Üretildi: '.self::e($snapshot->generatedAt->format('Y-m-d H:i:s')).' UTC</p></section>';

        return ProfileHtml::page('Forum analizleri', $body, $basePath, breadcrumbs: AdminAssetsHtml::breadcrumbTrail('Forum analizleri', 'Analiz ve Raporlama'), authenticated: true, viewerId: $viewerId, headAssets: AdminAssetsHtml::headAssets($basePath), staffAuthorizer: $authorizer);
    }

    private static function growth(string $label, int $current, int $previous): string
    {
        $growth = ForumAnalyticsSnapshot::growthPercent($current, $previous);
        $text = $growth === null ? 'Yeni baz' : number_format($growth, 1, ',', '.') . '%';
        return self::stat($label, self::n($current), 'Önceki eşit dönem: '.self::n($previous).' · değişim '.$text);
    }

    private static function stat(string $label, int|string $value, string $hint): string
    {
        $display = is_int($value) ? self::n($value) : $value;
        return '<div class="card stat"><span class="muted">'.self::e($label).'</span>'
            . '<strong>'.self::e($display).'</strong><small class="muted">'.self::e($hint).'</small></div>';
    }

    private static function rate(?float $rate): string
    {
        return $rate === null ? '—' : number_format($rate, 1, ',', '.') . '%';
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
