<?php

declare(strict_types=1);

namespace Forwext\App\Web\Marketplace;

use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\Core\Routing\BasePath;

final class MarketplaceWalletHtml
{
    /** @param list<array{currency:string,balance_minor:int,updated_at_utc:string}> $balances
     *  @param list<array{entry_id:string,currency:string,amount_minor:int,balance_after_minor:int,entry_type:string,source_type:string,source_reference:?string,description:string,created_at_utc:string}> $entries */
    public static function page(array $balances,array $entries,array $providers,string $csrf,string $idempotencyKey,BasePath $basePath):string
    {
        $body='<section class="market-wallet-page discovery-page"><header class="surface-head">'
            .'<div><span class="forum-eyebrow">MARKETPLACE · HESAP</span><h1>Cüzdanım</h1>'
            .'<p>Bakiyelerini ve cüzdan hareketlerini görüntüle.</p></div>'
            .'<div class="market-wallet-actions"><a class="fx-btn" href="'.self::e($basePath->prepend('/marketplace/orders')).'">Siparişlerim</a>'
            .'<a class="fx-btn" href="'.self::e($basePath->prepend('/marketplace/payouts')).'">Satıcı ödemelerim</a></div></header>'
            .'<section class="surface-panel market-wallet-topup"><h2>Bakiye yükle</h2>'
            .'<p>Ödeme sağlayıcısı onay verdikten sonra tutar cüzdanına eklenir.</p>';
        if($providers===[]){
            $body.='<p class="market-wallet-empty">Şu anda çevrimiçi cüzdan yükleme sağlayıcısı yapılandırılmamış.</p>';
        }else{
            $body.='<form method="post" action="'.self::e($basePath->prepend('/marketplace/wallet')).'">'
                .'<input type="hidden" name="_csrf" value="'.self::e($csrf).'">'
                .'<input type="hidden" name="idempotency_key" value="'.self::e($idempotencyKey).'">'
                .'<label>Tutar<input name="amount" type="number" min="5" max="500000" step="0.01" required></label>'
                .'<label>Para birimi<select name="currency"><option value="TRY">TRY</option><option value="EUR">EUR</option><option value="USD">USD</option></select></label>'
                .'<label>Ödeme yöntemi<select name="provider">';
            foreach($providers as $provider){
                $body.='<option value="'.self::e($provider).'">'.self::e(match($provider){'stripe'=>'Stripe','paypal'=>'PayPal',default=>$provider}).'</option>';
            }
            $body.='</select></label><button class="fx-btn fx-btn-primary" type="submit">Ödemeye devam et</button></form>';
        }
        $body.='</section>'
            .'<section class="surface-panel market-wallet-balances"><h2>Bakiyeler</h2>';
        if($balances===[]){
            $body.='<p class="market-wallet-empty">Henüz cüzdan bakiyen veya hareketin yok.</p>';
        }else{
            $body.='<div class="market-wallet-balance-list">';
            foreach($balances as $balance){
                $body.='<article><span>'.self::e($balance['currency']).'</span><strong>'.self::money($balance['balance_minor'],$balance['currency']).'</strong></article>';
            }
            $body.='</div>';
        }
        $body.='</section><section class="surface-panel market-wallet-history"><header><div><h2>Hareket geçmişi</h2>'
            .'<p>Son 100 cüzdan hareketi.</p></div><span>'.count($entries).'</span></header>';
        if($entries===[]){
            $body.='<p class="market-wallet-empty">Cüzdan hareketleri burada listelenecek.</p>';
        }else{
            $body.='<div class="market-wallet-entry-list">';
            foreach($entries as $entry){
                $positive=$entry['amount_minor']>0;
                $date=self::date($entry['created_at_utc']);
                $body.='<article><div><strong>'.self::e($entry['description']).'</strong><small>'
                    .self::e($entry['currency'].' · '.$date).'</small></div><div class="market-wallet-entry-amount">'
                    .'<b class="'.($positive?'is-credit':'is-debit').'">'.($positive?'+':'−')
                    .self::money(abs($entry['amount_minor']),$entry['currency']).'</b>'
                    .'<small>Bakiye: '.self::money($entry['balance_after_minor'],$entry['currency']).'</small></div></article>';
            }
            $body.='</div>';
        }
        $body.='</section><p class="market-wallet-notice">Yüklemeler yalnızca ödeme sağlayıcısının imzalı sunucu bildirimi doğrulandıktan sonra bakiyeye eklenir. Para çekme özelliği henüz sunulmuyor.</p></section>';
        return ProfileHtml::page('Cüzdanım',$body,$basePath,authenticated:true);
    }

    private static function money(int $minor,string $currency):string
    {
        return number_format($minor/100,2,',','.').' '.$currency;
    }

    private static function date(string $value):string
    {
        try{return (new \DateTimeImmutable($value,new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('d.m.Y H:i');}
        catch(\Throwable){return $value;}
    }

    private static function e(string $value):string
    {
        return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }
}
