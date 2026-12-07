<?php

declare(strict_types=1);

namespace Forwext\App\Web\Marketplace;

use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Marketplace\MarketplaceCartEntry;
use Forwext\Core\Marketplace\MarketplaceListing;
use Forwext\Core\Marketplace\MarketplaceOrder;
use Forwext\Core\Marketplace\MarketplaceOrderItem;
use Forwext\Core\Marketplace\MarketplaceOrderHistoryEntry;
use Forwext\Core\Marketplace\Delivery\MarketplaceDeliveryRecord;
use Forwext\Core\Marketplace\Delivery\MarketplaceDeliveryType;
use Forwext\Core\Routing\BasePath;

final class MarketplacePurchaseHtml
{
    public static function internalSale(
        MarketplaceListing $listing,bool $enabled,BasePath $basePath,string $csrf,bool $updated
    ):string{
        $action=self::e($basePath->prepend('/marketplace/manage/internal/'.$listing->listingId->value()));
        $body='<section class="module-manage-page discovery-page"><header class="surface-head module-manage-head"><div>'
            .'<span class="forum-eyebrow">DAHİLİ SATIŞ</span><h1>Dahili Satın Alım</h1><p>'.self::e($listing->title).'</p></div>'
            .'<a class="fx-btn" href="'.self::e($basePath->prepend('/marketplace/manage?listing='.$listing->listingId->value())).'">İlan yönetimi</a></header>'
            .($updated?'<div class="notification-settings-notice" role="status">Dahili satın alım ayarı kaydedildi.</div>':'')
            .'<section class="surface-panel marketplace-setting-panel">'
            .'<p>Bu seçenek açık olduğunda uygun kullanıcılar ilanı Forwext sepetine ekleyebilir. '
            .'Ödeme seçenekleri yönetim panelinde yapılandırılan etkin sağlayıcılara göre gösterilir.</p>'
            .'<form method="post" action="'.$action.'" class="search-form">'.self::csrf($csrf)
            .'<label><span>Durum</span><select name="enabled"><option value="0"'.($enabled?'':' selected').'>Kapalı</option>'
            .'<option value="1"'.($enabled?' selected':'').'>Aktif</option></select></label>'
            .'<div class="search-actions"><button type="submit">Kaydet</button></div></form>'
            .'</section></section>';
        return ProfileHtml::page('Dahili Satın Alım',$body,$basePath,authenticated:true);
    }

    /** @param list<MarketplaceCartEntry> $entries */
    public static function cart(array $entries,BasePath $basePath,string $csrf):string
    {
        $body='<section class="market-commerce-page market-cart-page discovery-page"><header class="surface-head market-commerce-head"><div>'
            .'<span class="forum-eyebrow">MARKETPLACE · ALIŞVERİŞ</span><h1>Sepetim</h1>'
            .'<p>Seçtiğin ilanları gözden geçir ve siparişe devam et.</p></div>'
            .'<a class="market-cart-continue" href="'.self::e($basePath->prepend('/marketplace')).'"><span aria-hidden="true">←</span> Alışverişe devam et</a></header>';

        if($entries===[]){
            $body.='<section class="surface-panel market-cart-empty"><span class="market-cart-empty-icon" aria-hidden="true">▱</span>'
                .'<h2>Sepetin şu an boş</h2><p>Beğendiğin ilanları Marketplace’ten eklediğinde burada görebilirsin.</p>'
                .'<a class="fx-btn fx-btn--primary" href="'.self::e($basePath->prepend('/marketplace')).'">İlanları keşfet</a></section></section>';
            return ProfileHtml::page('Marketplace Sepeti',$body,$basePath,authenticated:true);
        }

        $ready=true;$purchasableCount=0;$totals=[];
        $body.='<div class="market-cart-layout"><section class="surface-panel market-cart-items-panel" aria-labelledby="market-cart-items-title">'
            .'<header class="market-cart-items-head"><div><h2 id="market-cart-items-title">Sepetindeki ilanlar</h2>'
            .'<p>'.count($entries).' ilan · Her ilan bir ürün kaydıdır.</p></div><span class="market-cart-count">'.count($entries).'</span></header>'
            .'<div class="market-cart-list">';

        foreach($entries as $entry){
            $listing=$entry->listing;
            $title=$listing?->title??'İlan artık görüntülenemiyor';
            $price=$listing===null?'—':self::money($listing->price->minorUnits,$listing->price->currency);
            $available=$entry->purchasable&&$listing!==null;
            if(!$available)$ready=false;
            else{$purchasableCount++;$currency=$listing->price->currency;$totals[$currency]=($totals[$currency]??0)+$listing->price->minorUnits;}
            $media=$listing?->media[0]??null;
            $image=$media===null
                ?'<span class="market-cart-placeholder" aria-hidden="true">▧</span>'
                :'<img data-market-cover-image src="'.self::e($basePath->prepend('/marketplace/media/'.$media->mediaId->value())).'" alt="'.self::e($media->altText!==''?$media->altText:$title).'">'
                    .'<span class="market-cart-placeholder market-cart-image-fallback" data-market-cover-fallback hidden aria-hidden="true">▧</span>';
            $detail=$listing===null?'':$basePath->prepend('/marketplace/listings/'.$listing->listingId->value());
            $imageLink=$listing===null
                ?'<span class="market-cart-image market-cart-image--missing">'.$image.'</span>'
                :'<a class="market-cart-image" href="'.self::e($detail).'">'.$image.'</a>';
            $body.='<article class="market-cart-row'.($available?'':' is-unavailable').'">'
                .$imageLink
                .'<div class="market-cart-copy"><span class="market-cart-state'.($available?'':' is-unavailable').'">'
                .($available?'Satın alınabilir':'İşlem gerekiyor').'</span>'
                .($listing===null?'<strong>'.self::e($title).'</strong>':'<a class="market-cart-title" href="'.self::e($detail).'">'.self::e($title).'</a>')
                .($available?'<small>Marketplace ilanı · Tek ürün</small>':'<small class="market-cart-unavailable-reason">'
                    .self::e($entry->unavailableReason??'Bu ilan şu an satın alınamıyor. Devam etmek için sepetinden çıkar.').'</small>')
                .'</div><strong class="market-cart-price">'.self::e($price).'</strong>'
                .'<form method="post" action="'.self::e($basePath->prepend('/marketplace/cart/'.$entry->listingId->value()))
                .'" class="market-cart-remove">'.self::csrf($csrf)
                .'<input type="hidden" name="action" value="remove"><button class="market-cart-remove-button" type="submit" aria-label="'
                .self::e($title).' ilanını sepetten çıkar"><span aria-hidden="true">×</span><span class="market-cart-remove-label">Kaldır</span></button></form></article>';
        }

        $body.='</div><footer class="market-cart-items-foot"><a href="'.self::e($basePath->prepend('/marketplace')).'">← Marketplace’e dön</a>'
            .'<span>Sepetteki ilanlar hesabına bağlı olarak saklanır.</span></footer></section>'
            .'<aside class="market-cart-sidebar" aria-label="Sipariş özeti"><section class="surface-panel market-cart-summary">'
            .'<h2>Sipariş özeti</h2><div class="market-cart-summary-row"><span>Sepetteki ilan</span><strong>'.count($entries).'</strong></div>'
            .'<div class="market-cart-summary-row"><span>Satın alınabilir</span><strong>'.$purchasableCount.'</strong></div>';
        foreach($totals as $currency=>$minor){
            $body.='<div class="market-cart-summary-row market-cart-subtotal"><span>Ara toplam · '.self::e($currency).'</span><strong>'
                .self::e(self::money($minor,$currency)).'</strong></div>';
        }
        $body.='<p class="market-cart-summary-note">Ara toplam yalnız satın alınabilir ilanları içerir. Kargo ve indirim tutarları bu sepette hesaplanmıyor.</p>';
        if($ready){
            $body.='<a class="fx-btn fx-btn--primary market-cart-checkout" href="'.self::e($basePath->prepend('/marketplace/checkout'))
                .'">Siparişi tamamla <span aria-hidden="true">→</span></a>';
        }else{
            $body.='<p class="market-cart-blocked" role="status">Siparişe geçmeden önce satın alınamayan ilanları sepetinden çıkar.</p>';
        }
        $body.='</section><section class="surface-panel market-cart-next-step"><h2>Sonraki adım</h2>'
            .'<p>Checkout ekranında fatura bilgilerini gözden geçirip sipariş kaydını oluşturabilirsin.</p>'
            .'<a href="'.self::e($basePath->prepend('/marketplace/orders')).'">Sipariş takibi hakkında bilgi →</a></section></aside></div></section>';
        return ProfileHtml::page('Marketplace Sepeti',$body,$basePath,authenticated:true);
    }

    /** @param list<MarketplaceCartEntry> $entries */
    public static function checkout(array $entries,BasePath $basePath,string $csrf,string $checkoutKey):string
    {
        $totalByCurrency=[];
        $items='';
        $itemCount=0;

        foreach($entries as $entry){
            if(!$entry->purchasable||$entry->listing===null)continue;
            $listing=$entry->listing;
            $totalByCurrency[$listing->price->currency]=($totalByCurrency[$listing->price->currency]??0)+$listing->price->minorUnits;
            $itemCount++;
            $media=$listing->media[0]??null;
            $thumb=$media===null
                ?'<span class="market-checkout-thumb-placeholder" aria-hidden="true">▧</span>'
                :'<img data-market-cover-image src="'.self::e($basePath->prepend('/marketplace/media/'.$media->mediaId->value())).'" alt="">'
                    .'<span class="market-checkout-thumb-fallback" data-market-cover-fallback hidden aria-hidden="true">▧</span>';
            $items.='<article class="market-checkout-item">'
                .'<span class="market-checkout-thumb">'.$thumb.'</span>'
                .'<span class="market-checkout-item-copy"><strong>'.self::e($listing->title).'</strong>'
                .'<small>Marketplace ilanı · 1 adet</small></span><strong class="market-checkout-item-price">'
                .self::e(self::money($listing->price->minorUnits,$listing->price->currency)).'</strong></article>';
        }

        $totals=[];
        foreach($totalByCurrency as $currency=>$minor){
            $totals[]=self::money($minor,$currency);
        }

        $action=self::e($basePath->prepend('/marketplace/checkout'));
        $body='<section class="market-commerce-page market-checkout-page discovery-page">'
            .'<header class="surface-head market-commerce-head market-checkout-head"><div>'
            .'<span class="forum-eyebrow">MARKETPLACE · SİPARİŞ AKIŞI</span><h1>Fatura bilgileri</h1>'
            .'<p>Siparişini oluşturmak için fatura bilgilerini kontrol et.</p></div>'
            .'<a class="market-cart-continue" href="'.self::e($basePath->prepend('/marketplace/cart')).'"><span aria-hidden="true">←</span> Sepete dön</a></header>'
            .'<ol class="market-checkout-steps" aria-label="Sipariş adımları">'
            .'<li class="is-complete"><span aria-hidden="true">✓</span><span>Sepet</span></li>'
            .'<li class="is-current" aria-current="step"><span>2</span><span>Fatura</span></li>'
            .'<li><span>3</span><span>Sipariş ve ödeme</span></li></ol>'
            .'<div class="market-checkout-layout"><section class="market-checkout-main">'
            .'<section class="surface-panel market-checkout-form-panel" aria-labelledby="market-checkout-billing-title">'
            .'<header class="market-checkout-section-head"><span class="market-checkout-section-icon" aria-hidden="true">01</span>'
            .'<div><h2 id="market-checkout-billing-title">Fatura bilgileri</h2><p>Sipariş kaydında kullanılacak iletişim ve fatura bilgileri.</p></div></header>'
            .'<form method="post" action="'.$action.'" class="search-form market-checkout-form">'
            .self::csrf($csrf)
            .'<input type="hidden" name="checkout_key" value="'.self::e($checkoutKey).'">'
            .'<label><span>Ad / unvan <b aria-hidden="true">*</b></span><input name="billing_name" maxlength="160" autocomplete="name" required></label>'
            .'<label><span>E-posta adresi <b aria-hidden="true">*</b></span><input type="email" name="billing_email" maxlength="254" autocomplete="email" required></label>'
            .'<label><span>Ülke kodu <b aria-hidden="true">*</b></span><input name="billing_country" maxlength="2" value="TR" placeholder="TR" autocomplete="country" aria-describedby="market-country-hint" required><small id="market-country-hint">İki harfli ülke kodu kullanılır (ör. TR).</small></label>'
            .'<label><span>Telefon <small>(ödeme sağlayıcısı isteyebilir)</small></span><input name="billing_phone" maxlength="32" autocomplete="tel" inputmode="tel"></label>'
            .'<label><span>Şehir <small>(ödeme sağlayıcısı isteyebilir)</small></span><input name="billing_city" maxlength="100" autocomplete="address-level2"></label>'
            .'<label><span>Posta kodu <small>(isteğe bağlı)</small></span><input name="billing_zip" maxlength="24" autocomplete="postal-code"></label>'
            .'<label><span>Vergi / kimlik numarası <small>(isteğe bağlı)</small></span><input name="billing_tax_id" maxlength="64" autocomplete="off"></label>'
            .'<label class="search-wide"><span>Fatura adresi <small>(isteğe bağlı)</small></span><textarea name="billing_address" maxlength="1000" rows="3" autocomplete="street-address"></textarea></label>'
            .'<div class="market-checkout-form-foot search-wide"><p><span aria-hidden="true">ⓘ</span> Bu adım sipariş kaydı oluşturur. Ödeme seçenekleri, sipariş oluşturulduktan sonra sipariş detayında gösterilir.</p>'
            .'<button class="fx-btn fx-btn--primary" type="submit">Siparişi oluştur <span aria-hidden="true">→</span></button></div>'
            .'</form></section></section><aside class="market-checkout-sidebar" aria-label="Sipariş özeti">'
            .'<section class="surface-panel market-checkout-summary"><header><div><span>ÖZET</span><h2>Sipariş özeti</h2></div>'
            .'<span class="market-checkout-count">'.$itemCount.' ilan</span></header>'
            .'<div class="market-checkout-items">'.$items.'</div><div class="market-checkout-totals">'
            .'<div class="market-checkout-total-row"><span>Ürün sayısı</span><strong>'.$itemCount.'</strong></div>';
        foreach($totals as $total){
            $body.='<div class="market-checkout-total-row"><span>Ara toplam</span><strong>'.self::e($total).'</strong></div>';
        }
        $body.='<p class="market-checkout-summary-note">Tutarlar para birimine göre ayrı gösterilir. Bu ekranda kargo, indirim veya ek ücret hesaplanmaz.</p>'
            .'</div></section><a class="market-checkout-back-link" href="'.self::e($basePath->prepend('/marketplace/cart')).'">← Sepetteki ilanları düzenle</a>'
            .'</aside></div></section>';

        return ProfileHtml::page('Marketplace Checkout',$body,$basePath,authenticated:true);
    }

    /** @param list<MarketplaceOrder> $orders */
    /** @param list<array{currency:string,amount_minor:int}> $sellerBalances
     *  @param list<array{entry_id:string,order_id:string,entry_type:string,amount_minor:int,currency:string,created_at_utc:string}> $sellerEntries
     */
    public static function orders(
        array $orders,EntityId $actor,BasePath $basePath,bool $created,string $filter='all',
        array $sellerBalances=[],array $sellerEntries=[]
    ):string
    {
        $filter=in_array($filter,['all','active','completed','cancelled'],true)?$filter:'all';
        $activeCount=0;$completedCount=0;$cancelledCount=0;
        foreach($orders as $order){
            if(in_array($order->state->value,['pending','confirmed'],true))$activeCount++;
            elseif($order->state->value==='completed')$completedCount++;
            elseif($order->state->value==='cancelled')$cancelledCount++;
        }
        $visibleOrders=array_values(array_filter($orders,static fn(MarketplaceOrder $order):bool=>match($filter){
            'active'=>in_array($order->state->value,['pending','confirmed'],true),
            'completed'=>$order->state->value==='completed',
            'cancelled'=>$order->state->value==='cancelled',
            default=>true,
        }));
        $visibleCount=count($visibleOrders);
        $ordersUrl=$basePath->prepend('/marketplace/orders');
        $tab=static function(string $key,string $label,int $count)use($filter,$ordersUrl):string{
            $url=$ordersUrl.($key==='all'?'':'?'.http_build_query(['filter'=>$key]));
            return '<a class="market-orders-tab'.($filter===$key?' is-active':'').'" href="'.self::e($url).'"'
                .($filter===$key?' aria-current="page"':'').'><span>'.self::e($label).'</span><b>'.$count.'</b></a>';
        };
        $body='<section class="market-commerce-page market-orders-page discovery-page"><header class="surface-head market-commerce-head market-orders-head"><div>'
            .'<span class="forum-eyebrow">MARKETPLACE · HESABIM</span><h1>Siparişlerim</h1>'
            .'<p>Marketplace alış ve satış işlemlerinin durumunu buradan takip et.</p></div>'
            .'<a class="fx-btn" href="'.self::e($basePath->prepend('/marketplace')).'">Marketplace’i keşfet <span aria-hidden="true">→</span></a></header>'
            .($created?'<div class="notification-settings-notice" role="status">Sipariş kaydı oluşturuldu. Ödeme adımını tamamlamak için sipariş detayını aç.</div>':'')
            .'<nav class="market-orders-tabs" aria-label="Sipariş durumuna göre filtrele">'
            .$tab('all','Tümü',count($orders)).$tab('active','Devam eden',$activeCount)
            .$tab('completed','Tamamlanan',$completedCount).$tab('cancelled','İptal edilen',$cancelledCount).'</nav>'
            .'<div class="market-orders-layout"><section class="surface-panel market-commerce-panel market-orders-panel" aria-labelledby="market-orders-list-title">'
            .'<header><div><h2 id="market-orders-list-title">'.self::e(match($filter){'active'=>'Devam eden siparişler','completed'=>'Tamamlanan siparişler','cancelled'=>'İptal edilen siparişler',default=>'Tüm siparişler'}).'</h2>'
            .'<p>Sipariş numarası, işlem türü ve güncel durum.</p></div><span>'.$visibleCount.' kayıt</span></header><div class="market-order-list">';

        if($visibleOrders===[]){
            $emptyTitle=$filter==='all'?'Henüz sipariş yok.':'Bu durumda sipariş bulunmuyor.';
            $emptyCopy=$filter==='all'?'Marketplace’te bir alışveriş yaptığında siparişin burada görünür.':'Diğer sipariş durumlarını üstteki filtrelerden görüntüleyebilirsin.';
            $body.='<div class="surface-empty market-orders-empty"><span class="market-orders-empty-icon" aria-hidden="true">▤</span><strong>'
                .self::e($emptyTitle).'</strong><span>'.self::e($emptyCopy).'</span>'
                .($filter==='all'?'<a class="fx-btn fx-btn--primary" href="'.self::e($basePath->prepend('/marketplace')).'">Marketplace’i keşfet</a>':'').'</div>';
        }else{
            foreach($visibleOrders as $order){
                $side=$order->buyerUserId->equals($actor)?'Alış':($order->sellerUserId->equals($actor)?'Satış':'Yönetim');
                $state=$order->state->value;
                $stateLabel=match($state){'pending'=>'İşlemde','confirmed'=>'Onaylandı','completed'=>'Tamamlandı','cancelled'=>'İptal edildi',default=>'Durum bilinmiyor'};
                $stateClass=match($state){'pending'=>'is-pending','confirmed'=>'is-confirmed','completed'=>'is-completed','cancelled'=>'is-cancelled',default=>'is-unknown'};
                $paymentLabel=match($order->paymentState->value){'pending'=>'Ödeme bekliyor','authorized'=>'Ödeme onaylandı','paid'=>'Ödendi','failed'=>'Ödeme başarısız','cancelled'=>'Ödeme iptal edildi','refunded'=>'İade edildi',default=>'Ödeme durumu bilinmiyor'};
                $date=$order->createdAt->setTimezone(new \DateTimeZone('Europe/Istanbul'))->format('d.m.Y · H:i');
                $body.='<a class="market-order-row" href="'.self::e($basePath->prepend('/marketplace/orders/'.$order->orderId->value())).'">'
                    .'<span class="market-order-id"><strong>'.self::e($order->orderNumber).'</strong><small>'.self::e($date).'</small></span>'
                    .'<span class="market-order-kind"><i aria-hidden="true">'.($side==='Alış'?'↙':($side==='Satış'?'↗':'◆')).'</i><span><strong>'.self::e($side).'</strong><small>Marketplace siparişi</small></span></span>'
                    .'<span class="market-order-price"><strong>'.self::e(self::money($order->totalMinor,$order->currency)).'</strong><small>'.self::e($paymentLabel).'</small></span>'
                    .'<span class="market-order-status '.$stateClass.'">'.self::e($stateLabel).'</span>'
                    .'<span class="market-order-open">Siparişi görüntüle <b aria-hidden="true">→</b></span></a>';
            }
        }

        $body.='</div></section><aside class="market-orders-sidebar" aria-label="Sipariş yardımı">'
            .'<section class="surface-panel market-orders-help"><header><span aria-hidden="true">?</span><h2>Yardıma mı ihtiyacın var?</h2></header>'
            .'<a href="'.self::e($basePath->prepend('/faq')).'"><span>Sipariş durumları ve ödeme</span><b aria-hidden="true">›</b></a>'
            .'<a href="'.self::e($basePath->prepend('/faq')).'"><span>İptal ve iade hakkında</span><b aria-hidden="true">›</b></a>'
            .'<a href="'.self::e($basePath->prepend('/support/new')).'"><span>Sipariş desteği al</span><b aria-hidden="true">›</b></a></section>'
            .'<section class="surface-panel market-orders-help market-orders-shortcuts"><header><span aria-hidden="true">✦</span><h2>Hızlı işlemler</h2></header>'
            .'<a href="'.self::e($basePath->prepend('/marketplace')).'"><span>Marketplace’i keşfet</span><b aria-hidden="true">→</b></a>'
            .'<a href="'.self::e($basePath->prepend('/marketplace/cart')).'"><span>Sepetimi görüntüle</span><b aria-hidden="true">→</b></a></section>'
            .'<section class="surface-panel market-seller-ledger" aria-labelledby="market-seller-ledger-title">'
            .'<header><div><span class="forum-eyebrow">SATICI HESABI</span><h2 id="market-seller-ledger-title">Satıcı defteri</h2></div></header>';
        if($sellerBalances===[]){
            $body.='<p class="market-seller-ledger-empty">Henüz satıcı muhasebe hareketi yok.</p>';
        }else{
            $body.='<ul class="market-seller-ledger-balances">';
            foreach($sellerBalances as $balance){
                $body.='<li><span>'.self::e($balance['currency']).'</span><strong>'.self::e(self::money($balance['amount_minor'],$balance['currency'])).'</strong></li>';
            }
            $body.='</ul><p class="market-seller-ledger-note">Brüt sipariş muhasebe kaydıdır; çekilebilir bakiye veya para transferi değildir.</p>'
                .'<div class="market-seller-ledger-entries">';
            foreach($sellerEntries as $entry){
                $label=$entry['entry_type']==='refund'?'İade düzeltmesi':'Satış kaydı';
                $orderUrl=$basePath->prepend('/marketplace/orders/'.$entry['order_id']);
                $body.='<a href="'.self::e($orderUrl).'"><span>'.self::e($label).'<small>'.self::e(substr($entry['order_id'],0,8)).'</small></span>'
                    .'<strong class="'.($entry['amount_minor']<0?'is-negative':'').'">'.self::e(self::money($entry['amount_minor'],$entry['currency'])).'</strong></a>';
            }
            $body.='</div>';
        }
        $body.='</section>'
            .'</aside></div></section>';
        return ProfileHtml::page('Marketplace Siparişleri',$body,$basePath,authenticated:true);
    }

    /**
     * @param list<MarketplaceOrderItem> $items
     * @param list<MarketplaceDeliveryRecord> $deliveries
     * @param list<MarketplaceOrderHistoryEntry> $history
     * @param list<string> $paymentProviders
     */
    public static function order(
        MarketplaceOrder $order,array $items,array $deliveries,array $history,EntityId $actor,string $buyer,string $seller,bool $canCancel,
        array $paymentProviders,?string $paymentIdempotencyKey,?string $paymentCancelKey,
        BasePath $basePath,string $csrf,bool $cancelled,?string $paymentStatus=null
    ):string{
        $reconciliation=($order->receiptMetadata['payment_reconciliation_required']??false)===true;
        $body='<section class="market-commerce-page discovery-page"><header class="surface-head market-commerce-head"><div>'
            .'<span class="forum-eyebrow">SİPARİŞ</span><h1>'.self::e($order->orderNumber).'</h1>'
            .'<p>Alıcı · '.self::e($buyer).' · Satıcı · '.self::e($seller).'</p></div>'
            .'<a class="fx-btn" href="'.self::e($basePath->prepend('/marketplace/orders')).'">Siparişlere dön</a></header>'
            .($cancelled?'<div class="notification-settings-notice" role="status">Sipariş iptal edildi.</div>':'')
            .($paymentStatus===null?'':'<div class="notification-settings-notice" role="status">Ödeme durumu · '.self::e($paymentStatus).'</div>')
            .($reconciliation?'<div class="auth-entry-error" role="alert">Ödeme sağlayıcısı ile sipariş durumu arasında uzlaştırma gerekiyor. Yetkili incelemesi veya refund gerekebilir.</div>':'')
            .'<section class="surface-panel market-order-summary"><div class="market-order-stats">'
            .self::summaryStat('Sipariş',self::orderStateLabel($order->state->value))
            .self::summaryStat('Ödeme',self::paymentStateLabel($order->paymentState->value))
            .self::summaryStat('Teslimat',self::deliveryStateLabel($order->deliveryState->value))
            .self::summaryStat('Toplam',self::money($order->totalMinor,$order->currency))
            .'</div><dl class="market-specs"><dt>Fatura adı</dt><dd>'.self::e($order->billing->name).'</dd>'
            .'<dt>Fatura e-postası</dt><dd>'.self::e($order->billing->email).'</dd>'
            .'<dt>Ülke</dt><dd>'.self::e($order->billing->countryCode).'</dd></dl></section>'
            .'<section class="surface-panel market-commerce-panel"><header><h2>Ürünler</h2><span>'.count($items)
            .'</span></header><div class="market-order-item-list">';

        $deliveryByItem=[];
        foreach($deliveries as $delivery){
            $deliveryByItem[$delivery->orderItemId->value()]=$delivery;
        }

        $isBuyer=$order->buyerUserId->equals($actor);
        $isSeller=$order->sellerUserId->equals($actor);

        foreach($items as $item){
            $delivery=$deliveryByItem[$item->itemId->value()]??null;
            $body.='<article class="market-order-item"><div class="market-order-item-copy"><strong>'
                .self::e($item->title).'</strong><small>'.self::e((string)$item->quantity).' × '
                .self::e(self::money($item->unitMinor,$item->currency));

            if($delivery!==null){
                $body.=' · teslimat '.self::e(self::deliveryTypeLabel($delivery->type->value))
                    .' / '.self::e(self::deliveryStateLabel($delivery->state->value));
            }
            $body.='</small></div>';

            if($delivery!==null){
                $base='/marketplace/orders/'.$order->orderId->value().'/delivery/'.$item->itemId->value().'/';

                if($isBuyer&&in_array($delivery->state->value,['ready','delivered'],true)){
                    if($delivery->type===MarketplaceDeliveryType::Download){
                        $body.='<a class="fx-btn" href="'.self::e($basePath->prepend($base.'download')).'">Dosyayı indir</a>';
                    }else{
                        $body.='<form method="post" action="'.self::e($basePath->prepend($base.'reveal')).'" class="market-order-inline-form">'
                            .self::csrf($csrf).'<button class="fx-btn" type="submit">Teslimat bilgisini göster</button></form>';
                    }
                }

                if($isSeller&&$delivery->type===MarketplaceDeliveryType::Manual&&$delivery->state->value==='pending'
                    &&$order->paymentState->value==='paid'
                ){
                    $body.='<form method="post" action="'.self::e($basePath->prepend($base.'fulfill')).'" class="search-form market-order-fulfill">'
                        .self::csrf($csrf).'<label class="search-wide"><span>Manuel teslimat</span>'
                        .'<textarea name="value" maxlength="16384" rows="5" required></textarea></label>'
                        .'<div class="search-actions"><button type="submit">Teslimatı hazırla</button></div></form>';
                }
            }

            $body.='</article>';
        }
        $body.='</div></section>';

        if($paymentProviders!==[]&&$paymentIdempotencyKey!==null){
            $options='';
            foreach($paymentProviders as $provider){
                $options.='<option value="'.self::e($provider).'">'.self::e($provider).'</option>';
            }

            $body.='<section class="surface-panel market-order-action-panel"><h2>Ödeme</h2>'
                .'<form method="post" action="'.self::e($basePath->prepend('/marketplace/orders/'.$order->orderId->value().'/payment')).'" class="search-form">'
                .self::csrf($csrf)
                .'<input type="hidden" name="idempotency_key" value="'.self::e($paymentIdempotencyKey).'">'
                .'<label><span>Ödeme sağlayıcısı</span><select name="provider_key" required>'.$options.'</select></label>'
                .'<label><span>iyzico kimlik numarası <small>(yalnızca iyzico için; ödeme isteğinde kullanılır)</small></span><input name="identity_number" maxlength="32" autocomplete="off" inputmode="numeric"></label>'
                .'<div class="search-actions"><button class="fx-btn fx-btn--primary" type="submit">Ödemeyi başlat</button></div></form></section>';
        }

        if($canCancel&&$paymentCancelKey!==null){
            $body.='<form method="post" action="'.self::e($basePath->prepend('/marketplace/orders/'.$order->orderId->value())).'" class="market-commerce-actions">'
                .self::csrf($csrf).'<input type="hidden" name="action" value="cancel">'
                .'<input type="hidden" name="payment_cancel_key" value="'.self::e($paymentCancelKey).'">'
                .'<button class="fx-btn" type="submit">Ödenmemiş siparişi iptal et</button></form>';
        }

        $support=$basePath->prepend('/support/new').'?'.http_build_query([
            'context_type'=>'marketplace_order',
            'context_id'=>$order->orderId->value(),
            'q'=>'Sipariş '.$order->orderNumber,
        ],'','&',PHP_QUERY_RFC3986);

        $body.='<section class="surface-panel market-order-action-panel"><h2>Destek / uyuşmazlık</h2>'
            .'<p><a class="fx-btn" href="'.self::e($support).'">Bu sipariş için destek talebi aç</a></p></section>'
            .'<section class="surface-panel market-commerce-panel"><header><h2>Sipariş geçmişi</h2><span>'
            .count($history).'</span></header><div class="market-order-history">';

        if($history===[]){
            $body.='<div class="surface-empty"><strong>Geçmiş kaydı yok.</strong><span>Durum değişiklikleri burada görünecek.</span></div>';
        }else{
            foreach($history as $entry){
                $body.='<article class="market-order-history-row"><strong>'.self::e(self::orderHistoryActionLabel($entry->action)).'</strong><small>'
                    .self::e($entry->createdAt->format('Y-m-d H:i:s')).' UTC · sipariş '
                    .self::e(self::orderStateLabel($entry->fromOrderState->value)).' → '.self::e(self::orderStateLabel($entry->toOrderState->value)).' · ödeme '
                    .self::e(self::paymentStateLabel($entry->fromPaymentState->value)).' → '.self::e(self::paymentStateLabel($entry->toPaymentState->value)).' · teslimat '
                    .self::e(self::deliveryStateLabel($entry->fromDeliveryState->value)).' → '.self::e(self::deliveryStateLabel($entry->toDeliveryState->value)).'</small></article>';
            }
        }

        $body.='</div></section></section>';
        return ProfileHtml::page($order->orderNumber,$body,$basePath,authenticated:true);
    }

    private static function summaryStat(string $label,string $value):string
    {
        return '<div><strong>'.self::e($value).'</strong><span>'.self::e($label).'</span></div>';
    }

    private static function orderStateLabel(string $state):string
    {
        return match($state){
            'pending'=>'İşlemde','confirmed'=>'Onaylandı','completed'=>'Tamamlandı','cancelled'=>'İptal edildi',
            default=>'Durum bilinmiyor',
        };
    }

    private static function paymentStateLabel(string $state):string
    {
        return match($state){
            'pending'=>'Bekliyor','authorized'=>'Yetkilendirildi','paid'=>'Ödendi','failed'=>'Başarısız',
            'cancelled'=>'İptal edildi','refunded'=>'İade edildi',default=>'Bilinmiyor',
        };
    }

    private static function deliveryStateLabel(string $state):string
    {
        return match($state){
            'pending'=>'Bekliyor','ready'=>'Hazır','delivered'=>'Teslim edildi','cancelled'=>'İptal edildi',
            default=>'Bilinmiyor',
        };
    }

    private static function deliveryTypeLabel(string $type):string
    {
        return match($type){
            'download'=>'İndirilebilir dosya','license'=>'Lisans','key'=>'Lisans anahtarı','manual'=>'Manuel teslimat',
            default=>'Teslimat',
        };
    }

    private static function orderHistoryActionLabel(string $action):string
    {
        return match($action){
            'order.created'=>'Sipariş oluşturuldu',
            'order.cancel'=>'Sipariş iptal edildi',
            'delivery.payment_settlement'=>'Ödeme sonrası teslimat güncellendi',
            'delivery.manual_ready'=>'Satıcı teslimatı hazırladı',
            'delivery.downloaded'=>'Dijital teslimat indirildi',
            default=>'Sipariş durumu güncellendi',
        };
    }

    private static function csrf(string $token):string
    {
        return '<input type="hidden" name="_csrf" value="'.self::e($token).'">';
    }

    private static function money(int $minor,string $currency):string
    {
        return number_format($minor/100,2,',','.').' '.$currency;
    }

    private static function e(string $value):string
    {
        return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }
}
