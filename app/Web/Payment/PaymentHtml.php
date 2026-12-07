<?php

declare(strict_types=1);

namespace Forwext\App\Web\Payment;

use Forwext\App\Web\Admin\AdminAssetsHtml;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\App\Web\Profile\SiteLanguage;
use Forwext\Core\Payment\PaymentAttempt;
use Forwext\Core\Payment\PaymentAttemptState;
use Forwext\Core\Payment\PaymentRefund;
use Forwext\Core\Routing\BasePath;

final class PaymentHtml
{
    /**
     * @param array{attempts:list<PaymentAttempt>,refunds:array<string,list<PaymentRefund>>,providers:list<string>,can_refund:bool,reconciliation:array{issues:list<array{kind:string,order_number:string,order_id:string,attempt_id:?string,detail:string}>,issue_count:int,limited:bool}} $snapshot
     */
    public static function manage(array $snapshot,BasePath $basePath,string $csrf,bool $updated,bool $canManageProviders=false):string
    {
        $action=self::e($basePath->prepend('/admin/payments'));
        $english=SiteLanguage::currentFromGlobals()==='en';
        $providerLink=$canManageProviders
            ? '<a class="fx-btn fx-btn-primary" href="'.self::e($basePath->prepend('/admin/integrations?section=payments')).'">'.($english?'Configure payment providers':'Ödeme sağlayıcılarını yapılandır').'</a>'
            : '';
        $providerGuide='<section class="payment-provider-guide"><div><strong>'.($english?'Where to manage providers':'Sağlayıcıları nereden yöneteceksin?').'</strong>'
            .'<p class="muted">'.($english
                ? 'Provider credentials and test/live settings are managed under Admin panel → System and Integrations → Payments. Secrets are encrypted and never shown again after saving.'
                : 'Sağlayıcı anahtarları ile test/canlı ayarları Yönetim paneli → Sistem ve Entegrasyonlar → Ödemeler bölümünden yönetilir. Gizli anahtarlar şifrelenir ve kaydedildikten sonra yeniden gösterilmez.')
            .'</p></div></section>';
        $body='<section class="card payment-admin-workspace"><header class="payment-admin-head"><div><span class="payment-admin-kicker">'.($english?'COMMERCE · PAYMENTS':'TİCARET · ÖDEMELER').'</span><h1>'.($english?'Payment center':'Ödeme merkezi').'</h1>'
            .'<p class="muted">'.($english?'Review payments, refunds and provider readiness in one place.':'Ödemeleri, iadeleri ve sağlayıcı hazırlığını tek yerden izle.').'</p></div>'
            .'<nav>'.$providerLink.'<a class="fx-btn" href="'.self::e($basePath->prepend('/admin/marketplace/payouts')).'">'.($english?'Seller payouts':'Satıcı ödemeleri').'</a></nav></header>'
            .$providerGuide
            .($updated?'<div class="search-alert market-success">'.($english?'Payment action saved.':'Ödeme işlemi kaydedildi.').'</div>':'')
            .'<section class="section"><h2>'.($english?'Connected providers':'Bağlı sağlayıcılar').'</h2>';

        if($snapshot['providers']===[])$body.='<div class="empty">'.($english?'No payment provider is enabled. Configure one to accept wallet top-ups and marketplace payments.':'Henüz ödeme sağlayıcısı etkin değil. Cüzdan yüklemeleri ve pazar yeri ödemeleri için önce bir sağlayıcı yapılandır.').'</div>';
        foreach($snapshot['providers'] as $provider)$body.='<span class="market-badge">'.self::e($provider).'</span>';

        $body.='</section><section class="section"><h2>'.($english?'Local payment reconciliation':'Yerel ödeme mutabakatı').'</h2>'
            .'<p class="muted">'.($english?'Compares local orders, provider attempts, refunds and seller ledger entries. It does not query provider dashboards.':'Sipariş, sağlayıcı denemesi, iade ve satıcı defteri kayıtlarını karşılaştırır. Sağlayıcı panelinden yeni durum sorgulamaz.').'</p>';
        $report=$snapshot['reconciliation'];
        if($report['issue_count']===0){
            $body.='<div class="empty">'.($english?'No inconsistencies or pending refunds in local records.':'Yerel kayıtlarda tutarsızlık veya bekleyen iade yok.').'</div>';
        }else{
            $body.='<p><strong>'.(int)$report['issue_count'].($report['limited']?' +':'')
                .' kayıt incelenmeli.</strong></p>';
            foreach($report['issues'] as $issue){
                $body.='<article class="search-hit"><div class="search-hit-type">'.self::e(self::issueLabel($issue['kind'])).'</div>'
                    .'<h3>'.self::e($issue['order_number']).'</h3><p class="muted">'.self::e($issue['detail']).'</p>'
                    .'<p class="muted">Order: <code>'.self::e($issue['order_id']).'</code>'
                    .($issue['attempt_id']===null?'':' · Attempt: <code>'.self::e($issue['attempt_id']).'</code>')
                    .'</p></article>';
            }
            if($report['limited'])$body.='<p class="muted">İlk 100 kayıt gösteriliyor; daha fazla kayıt var.</p>';
        }

        $body.='</section><section class="section"><h2>'.($english?'Recent payment attempts':'Son ödeme denemeleri').'</h2>';
        if($snapshot['attempts']===[])$body.='<div class="empty">'.($english?'No payment attempts yet.':'Henüz ödeme denemesi yok.').'</div>';

        foreach($snapshot['attempts'] as $attempt){
            $body.='<article class="search-hit"><div class="search-hit-type">'.self::e($attempt->state->value).'</div>'
                .'<h3>'.self::e($attempt->providerKey).' · <code>'.self::e($attempt->attemptId->value()).'</code></h3>'
                .'<p class="muted">Order: <code>'.self::e($attempt->orderId->value()).'</code> · '
                .self::e(self::money($attempt->amountMinor,$attempt->currency)).' · '
                .self::e($attempt->updatedAt->format('Y-m-d H:i:s')).' UTC</p>'
                .($attempt->providerReference===null?'':'<p class="muted">Provider ref: <code>'.self::e($attempt->providerReference).'</code></p>');

            $refundBlocksNew=false;
            foreach($snapshot['refunds'][$attempt->attemptId->value()]??[] as $refund){
                if(in_array($refund->state,[\Forwext\Core\Payment\PaymentRefundState::Pending,\Forwext\Core\Payment\PaymentRefundState::Succeeded],true)){
                    $refundBlocksNew=true;
                }
                $body.='<p class="muted">Refund '.self::e($refund->state->value).' · '
                    .self::e(self::money($refund->amountMinor,$attempt->currency))
                    .($refund->providerRefundReference===null?'':' · <code>'.self::e($refund->providerRefundReference).'</code>').'</p>';
            }

            if($snapshot['can_refund']){
                if($attempt->state===PaymentAttemptState::Paid&&!$refundBlocksNew){
                    $body.=self::operation($action,$csrf,$attempt,'refund','Tam refund başlat');
                }elseif(in_array(
                    $attempt->state,
                    [PaymentAttemptState::Pending,PaymentAttemptState::RequiresAction,PaymentAttemptState::Authorized],
                    true
                )){
                    $body.=self::operation($action,$csrf,$attempt,'cancel','Ödeme denemesini iptal et');
                }
            }
            $body.='</article>';
        }

        $body.='</section></section>';
        return ProfileHtml::page('Ödeme işlemleri',$body,$basePath,breadcrumbs: AdminAssetsHtml::breadcrumbTrail('Ödeme işlemleri', 'Ticaret ve Gelir'), authenticated: true, headAssets: AdminAssetsHtml::headAssets($basePath));
    }

    private static function operation(
        string $action,string $csrf,PaymentAttempt $attempt,string $operation,string $label
    ):string{
        return '<form method="post" action="'.$action.'" class="market-actions">'.self::csrf($csrf)
            .'<input type="hidden" name="action" value="'.self::e($operation).'">'
            .'<input type="hidden" name="attempt_id" value="'.self::e($attempt->attemptId->value()).'">'
            .'<input type="hidden" name="idempotency_key" value="'.bin2hex(random_bytes(16)).'">'
            .'<button type="submit">'.self::e($label).'</button></form>';
    }

    private static function csrf(string $token):string
    {
        return '<input type="hidden" name="_csrf" value="'.self::e($token).'">';
    }

    private static function money(int $minor,string $currency):string
    {
        return number_format($minor/100,2,',','.').' '.$currency;
    }

    private static function issueLabel(string $kind):string
    {
        return match($kind){
            'attempt_order_state'=>'Ödeme denemesi ile sipariş durumu uyuşmuyor',
            'missing_paid_attempt'=>'Başarılı ödeme denemesi olmayan ödenmiş sipariş',
            'missing_refunded_attempt'=>'İade denemesi olmayan iade edilmiş sipariş',
            'refund_pending'=>'Sağlayıcı iadesi beklemede',
            'refund_amount_mismatch'=>'Başarılı iade toplamı sipariş tutarıyla uyuşmuyor',
            'seller_ledger_mismatch'=>'Satıcı satış defteri kaydı eksik veya farklı',
            'seller_refund_mismatch'=>'Satıcı iade defteri kaydı eksik veya farklı',
            default=>'Ödeme kaydı incelenmeli',
        };
    }

    private static function e(string $value):string{return ProfileHtml::escape($value);}
}
