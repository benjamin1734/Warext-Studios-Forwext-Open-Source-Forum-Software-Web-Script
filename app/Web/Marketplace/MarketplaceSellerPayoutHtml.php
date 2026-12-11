<?php

declare(strict_types=1);

namespace Forwext\App\Web\Marketplace;

use Forwext\Core\Routing\BasePath;

final class MarketplaceSellerPayoutHtml
{
    /** @param array{balances:list<array{currency:string,gross_minor:int,reserved_minor:int,available_minor:int}>,requests:list<array<string,mixed>>} $snapshot */
    public static function seller(array $snapshot,BasePath $basePath,string $csrf,string $key,bool $requested):string
    {
        $body='<section class="card marketplace-payout-page"><h1>Satıcı ödemelerim</h1>'
            .'<p class="muted">Satış gelirlerini, bekleyen ödeme taleplerini ve sonuçlanan transferleri görüntüle.</p>'
            .($requested?'<div class="search-alert market-success">Ödeme talebin güvenli şekilde kuyruğa eklendi.</div>':'')
            .'<section class="section"><h2>Kullanılabilir satış gelirleri</h2>';
        if($snapshot['balances']===[])$body.='<div class="empty">Henüz ödeme talebine uygun satış geliri yok.</div>';
        else foreach($snapshot['balances'] as $balance){
            $body.='<article class="search-hit"><h3>'.self::e($balance['currency']).' · '.self::money($balance['available_minor'],$balance['currency']).'</h3>'
                .'<p class="muted">Brüt satış/iade bakiyesi: '.self::money($balance['gross_minor'],$balance['currency'])
                .' · Bekleyen veya ödenmiş talepler: '.self::money($balance['reserved_minor'],$balance['currency']).'</p></article>';
        }
        $body.='</section><section class="section"><h2>Yeni ödeme talebi</h2>'
            .'<p class="muted">En düşük talep 50,00; en yüksek talep 500.000,00. Hedef bilgisi şifreli saklanır. Transferler bu ekrandan otomatik gönderilmez; yetkili ekip harici transferi tamamlar.</p>'
            .'<form class="marketplace-payout-form" method="post" action="'.self::e($basePath->prepend('/marketplace/payouts')).'">'
            .'<input type="hidden" name="_csrf" value="'.self::e($csrf).'"><input type="hidden" name="idempotency_key" value="'.self::e($key).'">'
            .'<label>Tutar<input name="amount" type="number" min="50" max="500000" step="0.01" required></label>'
            .'<label>Para birimi<select name="currency"><option>TRY</option><option>EUR</option><option>USD</option></select></label>'
            .'<label>Ödeme yöntemi<select name="method"><option value="paypal">PayPal</option><option value="bank_transfer">Banka transferi</option></select></label>'
            .'<label>Alıcı e-posta adresi / IBAN<input name="destination" maxlength="190" autocomplete="off" required></label>'
            .'<button class="fx-btn fx-btn--primary" type="submit">Ödeme talebi gönder</button></form>'
            .'</section><section class="section"><h2>Taleplerim</h2>';
        if($snapshot['requests']===[])$body.='<div class="empty">Henüz ödeme talebin yok.</div>';
        foreach($snapshot['requests'] as $request){
            $body.='<article class="search-hit"><div class="search-hit-type">'.self::e((string)$request['state']).'</div>'
                .'<h3>'.self::money((int)$request['amount_minor'],(string)$request['currency']).' · '
                .self::e((string)$request['method_key']).'</h3><p class="muted">'.self::e((string)$request['created_at_utc']).' UTC</p>'
                .($request['external_reference']===null?'':'<p class="muted">Transfer referansı: '.self::e((string)$request['external_reference']).'</p>')
                .($request['decision_note']===null?'':'<p class="muted">Not: '.self::e((string)$request['decision_note']).'</p>')
                .'</article>';
        }
        return $body.'</section></section>';
    }

    /** @param array{requests:list<array<string,mixed>>} $snapshot */
    public static function manage(array $snapshot,BasePath $basePath,string $csrf,bool $updated):string
    {
        $body='<section class="card marketplace-payout-admin"><h1>Satıcı ödeme talepleri</h1>'
            .'<p class="muted">Alıcı bilgileri yalnız ödeme yönetimi iznine sahip yetkililere gösterilir. Transferi banka/sağlayıcı panelinden yapıp referansı kaydet.</p>'
            .($updated?'<div class="search-alert market-success">Ödeme talebi güncellendi.</div>':'');
        if($snapshot['requests']===[])$body.='<div class="empty">Ödeme talebi yok.</div>';
        foreach($snapshot['requests'] as $request){
            $body.='<article class="search-hit"><div class="search-hit-type">'.self::e((string)$request['state']).'</div>'
                .'<h2>'.self::e((string)$request['username']).' · '.self::money((int)$request['amount_minor'],(string)$request['currency']).'</h2>'
                .'<p><strong>Yöntem:</strong> '.self::e((string)$request['method']).' · <strong>Alıcı:</strong> <code>'
                .self::e((string)$request['destination']).'</code></p><p class="muted">Talep: '.self::e((string)$request['created_at_utc']).' UTC'
                .' · ID: <code>'.self::e((string)$request['request_id']).'</code></p>';
            if((string)$request['state']==='pending'){
                $action=self::e($basePath->prepend('/admin/marketplace/payouts'));
                $body.='<form method="post" action="'.$action.'" class="market-payout-decision">'
                    .'<input type="hidden" name="_csrf" value="'.self::e($csrf).'">'
                    .'<input type="hidden" name="request_id" value="'.self::e((string)$request['request_id']).'">'
                    .'<label>Harici transfer referansı<input name="external_reference" maxlength="190"></label>'
                    .'<button class="fx-btn fx-btn-primary" name="action" value="paid">Haricen ödendi olarak kaydet</button>'
                    .'<label>Ret nedeni<input name="reason" maxlength="500"></label>'
                    .'<button class="fx-btn" name="action" value="reject">Talebi reddet</button></form>';
            }else{
                if($request['external_reference']!==null)$body.='<p class="muted">Transfer ref: '.self::e((string)$request['external_reference']).'</p>';
                if($request['decision_note']!==null)$body.='<p class="muted">Karar notu: '.self::e((string)$request['decision_note']).'</p>';
                $body.='<p class="muted">İşlem zamanı: '.self::e((string)$request['processed_at_utc']).' UTC</p>';
            }
            $body.='</article>';
        }
        return $body.'</section>';
    }

    private static function money(int $minor,string $currency):string{return number_format($minor/100,2,',','.').' '.$currency;}
    private static function e(string $value):string{return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
}
