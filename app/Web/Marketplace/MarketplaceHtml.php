<?php

declare(strict_types=1);

namespace Forwext\App\Web\Marketplace;

use DateTimeZone;
use Forwext\App\Web\Forum\ForumCommunityHeroHtml;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Marketplace\MarketplaceCategory;
use Forwext\Core\Marketplace\MarketplaceCustomFieldDefinition;
use Forwext\Core\Marketplace\MarketplaceCustomFieldType;
use Forwext\Core\Marketplace\MarketplaceListing;
use Forwext\Core\Marketplace\MarketplaceListingCard;
use Forwext\Core\Marketplace\MarketplaceListingPromotion;
use Forwext\Core\Marketplace\MarketplaceListingQuery;
use Forwext\Core\Marketplace\MarketplaceListingState;
use Forwext\Core\Marketplace\MarketplaceOrder;
use Forwext\Core\Marketplace\MarketplacePaymentState;
use Forwext\Core\Marketplace\MarketplaceReview;
use Forwext\Core\Marketplace\MarketplaceReviewSummary;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbTrail;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbItem;

final class MarketplaceHtml
{
    /** @param list<MarketplaceListingCard> $cards @param list<MarketplaceCategory> $categories */
    public static function browse(
        array $cards,array $categories,MarketplaceListingQuery $query,string $view,int $page,int $total,
        BasePath $basePath,bool $authenticated,?string $viewerId=null,?PermissionAuthorizer $staffAuthorizer=null,
        bool $canCreateListing=false,int $pageSize=15
    ):string{
        $action=self::e($basePath->prepend('/marketplace'));
        $category='';
        foreach($categories as $c){
            $selected=$query->categoryId?->equals($c->categoryId)===true?' selected':'';
            $category.='<option value="'.self::e($c->slug).'"'.$selected.'>'.self::e($c->name).'</option>';
        }
        $queryParams=['view'=>$view,'sort'=>$query->sort->value,'per_page'=>$pageSize];
        if($query->text!==null&&$query->text!=='')$queryParams['q']=$query->text;
        if($query->currency!==null)$queryParams['currency']=$query->currency;
        if($query->minPriceMinor!==null)$queryParams['min']=self::decimal($query->minPriceMinor);
        if($query->maxPriceMinor!==null)$queryParams['max']=self::decimal($query->maxPriceMinor);
        if($query->tag!==null)$queryParams['tag']=$query->tag;
        if($query->featuredOnly)$queryParams['featured']='1';
        $allProductsHref=$action.'?'.http_build_query($queryParams,'','&',PHP_QUERY_RFC3986);
        $categoryLinks='<a class="marketplace-category-card"'.($query->categoryId===null?' aria-current="page"':'').' href="'.self::e($allProductsHref).'">'
            .'<span class="marketplace-category-icon" aria-hidden="true">✦</span><strong>Tüm ürünler</strong></a>';
        $topCategories=array_values(array_filter($categories,static fn(MarketplaceCategory $c):bool=>$c->parentCategoryId===null));
        $categoryChoices=$topCategories===[]?$categories:$topCategories;
        $visibleCategories=array_slice($categoryChoices,0,10);
        if($query->categoryId!==null){
            foreach($categories as $candidate){
                if(!$candidate->categoryId->equals($query->categoryId))continue;
                $alreadyVisible=false;
                foreach($visibleCategories as $visible){
                    if($visible->categoryId->equals($candidate->categoryId)){$alreadyVisible=true;break;}
                }
                if(!$alreadyVisible){
                    if(count($visibleCategories)>=10)array_pop($visibleCategories);
                    $visibleCategories[]=$candidate;
                }
                break;
            }
        }
        foreach($visibleCategories as $c){
            $selected=$query->categoryId?->equals($c->categoryId)===true;
            $initial=mb_strtoupper(mb_substr($c->name,0,1,'UTF-8'),'UTF-8');
            $categoryIcon=self::categoryIcon($c->icon,$initial);
            $categoryParams=$queryParams;
            $categoryParams['category']=$c->slug;
            $categoryHref=$action.'?'.http_build_query($categoryParams,'','&',PHP_QUERY_RFC3986);
            $categoryLinks.='<a class="marketplace-category-card"'.($selected?' aria-current="page"':'').' href="'.self::e($categoryHref).'"><span class="marketplace-category-icon" aria-hidden="true">'.$categoryIcon.'</span><strong>'
                .self::e($c->name).'</strong></a>';
        }
        $categoryStrip='<nav class="surface-panel marketplace-category-strip" aria-label="Marketplace kategorileri">'
            .'<strong>Kategoriler</strong><div class="market-category-links">'.$categoryLinks.'</div></nav>';
        $selectedSlug=self::selectedCategorySlug($categories,$query->categoryId);
        $pageSizeParams=$queryParams;
        unset($pageSizeParams['per_page']);
        if($selectedSlug!==null)$pageSizeParams['category']=$selectedSlug;
        $pageSizeHidden='';
        foreach($pageSizeParams as $name=>$value){
            $pageSizeHidden.='<input type="hidden" name="'.self::e((string)$name).'" value="'.self::e((string)$value).'">';
        }
        $pageSizeControl='<form method="get" action="'.$action.'" class="marketplace-page-size-form">'.$pageSizeHidden
            .'<label><span>Sayfa başına</span><select name="per_page" aria-label="Sayfa başına ürün sayısı">'
            .self::pageSizeOptions($pageSize).'</select></label><button type="submit">Uygula</button></form>';
        $quickSearchParams=$queryParams;
        if($selectedSlug!==null)$quickSearchParams['category']=$selectedSlug;
        $quickSearchHidden='';
        foreach($quickSearchParams as $name=>$value){
            if($name==='q')continue;
            $quickSearchHidden.='<input type="hidden" name="'.self::e((string)$name).'" value="'.self::e((string)$value).'">';
        }
        $quickSearch='<form method="get" action="'.$action.'" class="marketplace-quick-search">'
            .'<label class="sr-only" for="marketplace-quick-query">Ürün, kategori veya satıcı ara</label>'
            .'<input id="marketplace-quick-query" name="q" maxlength="200" value="'.self::e($query->text??'').'" placeholder="Ürün, kategori veya satıcı ara...">'
            .$quickSearchHidden
            .'<button type="submit">Ürün ara</button></form>';
        $trust='<div class="marketplace-trust-row" aria-label="Marketplace özellikleri">'
            .'<span><i aria-hidden="true">⌕</i><strong>Kolay keşif</strong><small>Kategori ve aramayla bul</small></span>'
            .'<span><i aria-hidden="true">◎</i><strong>Şeffaf satıcı profilleri</strong><small>Üye geçmişini ve ilanlarını incele</small></span>'
            .'<span><i aria-hidden="true">◇</i><strong>Gerçek değerlendirmeler</strong><small>Alıcı yorumlarını ve puanları gör</small></span></div>';
        $filtersActive=($query->tag!==null&&$query->tag!=='')||($query->currency!==null&&$query->currency!=='')
            ||$query->minPriceMinor!==null||$query->maxPriceMinor!==null||$query->featuredOnly
            ||$view!=='grid'||$query->sort->value!=='featured';
        $resultDensityClass=$view==='grid'&&$total>0&&$total<=2?' marketplace-results--sparse':'';
        // Shared carousel is contextual; marketplace actions sit beside the catalog below.
        $heroActions='';
        $hero=ForumCommunityHeroHtml::render(
            $basePath,
            'Aradığını toplulukta bul.',
            'Üye ilanlarını keşfet; ürün ayrıntılarını, satıcı profilini ve alıcı değerlendirmelerini birlikte incele.',
            [
                ['label'=>'Ürün sonucu','value'=>$total],
                ['label'=>'Kategori','value'=>count($categories)],
                ['label'=>'Sayfa','value'=>$page],
            ],
            true,
            $heroActions,
            [
                ['eyebrow'=>'TOPLULUK PAZARYERİ','title'=>'Aradığını toplulukta bul.','intro'=>'Üye ilanlarını keşfet; ürün ayrıntılarını, satıcı profilini ve alıcı değerlendirmelerini birlikte incele.','stats'=>[
                    ['label'=>'Ürün sonucu','value'=>$total],['label'=>'Kategori','value'=>count($categories)],['label'=>'Sayfa','value'=>$page],
                ]],
                ['eyebrow'=>'ARA · KARŞILAŞTIR · SEÇ','title'=>'İhtiyacına uygun ürünü keşfet.','intro'=>'Kategoriler ve filtrelerle aradığını bul; fiyatı, ilan ayrıntılarını ve satıcı geçmişini karşılaştır.','stats'=>[
                    ['label'=>'Eşleşen ilan','value'=>$total],['label'=>'Ürün kategorisi','value'=>count($categories)],['label'=>'Sayfa','value'=>$page],
                ]],
                ['eyebrow'=>'TOPLULUKTAN · GÜVENLE · KOLAYCA','title'=>'Satıcıları ve ürünleri birlikte incele.','intro'=>'Üye profillerini, gerçek değerlendirmeleri ve ürün bilgilerini tek yerde gözden geçir.','stats'=>[
                    ['label'=>'Listelenen ürün','value'=>$total],['label'=>'Aktif kategori','value'=>count($categories)],['label'=>'Sayfa','value'=>$page],
                ]],
            ],
        );
        $body='<section class="marketplace-page discovery-page">'.$hero
            .'<nav class="forum-discovery-breadcrumbs" aria-label="İçerik yolu"><a href="'.self::e($basePath->prepend('/')).'">Ana Sayfa</a><span aria-hidden="true">›</span><span aria-current="page">Marketplace</span></nav>'
            .'<div class="marketplace-page-actions" aria-label="Marketplace işlemleri">'
            .($authenticated?($canCreateListing?'<a class="fx-btn fx-btn--primary" href="'.self::e($basePath->prepend('/marketplace/manage?new=1#seller-new-listing')).'">İlan ver</a>':''):'<a class="fx-btn fx-btn--primary" href="'.self::e($basePath->prepend('/login')).'">Topluluğa katıl</a>')
            .'</div>'
            .'<section class="surface-panel marketplace-browse-tools">'.$quickSearch.$trust.'</section>'
            .'<div class="marketplace-catalog-layout"><aside class="marketplace-catalog-sidebar">'.$categoryStrip.'<details class="marketplace-advanced-filters"'.($filtersActive?' open':'').'>'
            .'<summary>Gelişmiş filtreler</summary><section class="surface-panel marketplace-filter"><form method="get" action="'.$action.'" class="search-form marketplace-filter-form">'
            .'<input type="hidden" name="q" value="'.self::e($query->text??'').'">'
            .'<input type="hidden" name="per_page" value="'.$pageSize.'">'
            .'<label><span>Kategori</span><select name="category"><option value="">Tümü</option>'.$category.'</select></label>'
            .'<label><span>Etiket</span><input name="tag" maxlength="64" value="'.self::e($query->tag??'').'"></label>'
            .'<label><span>Para birimi</span><input name="currency" maxlength="3" value="'.self::e($query->currency??'').'" placeholder="TRY"></label>'
            .'<label><span>Min. fiyat</span><input name="min" value="'.self::e(self::decimal($query->minPriceMinor)).'" placeholder="0.00"></label>'
            .'<label><span>Maks. fiyat</span><input name="max" value="'.self::e(self::decimal($query->maxPriceMinor)).'" placeholder="5000.00"></label>'
            .'<label><span>Sıralama</span><select name="sort">'
            .self::option('featured','Öne çıkanlar',$query->sort->value).self::option('newest','En yeni',$query->sort->value)
            .self::option('price_asc','Fiyat artan',$query->sort->value).self::option('price_desc','Fiyat azalan',$query->sort->value)
            .self::option('rating','Puan',$query->sort->value).'</select></label>'
            .'<label><span>Görünüm</span><select name="view">'.self::option('grid','Grid',$view).self::option('list','Liste',$view).'</select></label>'
            .'<label class="marketplace-featured-filter"><input type="checkbox" name="featured" value="1"'.($query->featuredOnly?' checked':'').'>'
            .'<span>Sadece öne çıkanlar</span></label>'
            .'<div class="search-actions"><button type="submit">Filtrele</button><a href="'.$action.'">Temizle</a></div></form></section></details></aside>'
            .'<section id="marketplace-products" class="surface-panel marketplace-results'.$resultDensityClass.'"><div class="market-result-head"><div>'
            .'<span class="forum-eyebrow">TOPLULUKTAN</span><h2>Ürünler</h2></div><span class="muted">'.number_format($total,0,',','.').' sonuç</span>'
            .$pageSizeControl.'</div>'
            .self::cards($cards,$basePath,$view).self::pagination(
                $basePath,$query,self::selectedCategorySlug($categories,$query->categoryId),$view,$page,$total,$pageSize
            ).'</section></div></section>';
        return ProfileHtml::page('Marketplace',$body,$basePath,breadcrumbs:new BreadcrumbTrail([]),authenticated:$authenticated,viewerId:$viewerId,staffAuthorizer:$staffAuthorizer);
    }

    /**
     * @param list<MarketplaceCustomFieldDefinition> $fields
     * @param list<MarketplaceListingCard> $relatedCards
     * @param list<MarketplaceReview> $reviews
     * @param array<string,string> $reviewAuthors
     */
    public static function detail(
        MarketplaceListing $listing,MarketplaceCategory $category,string $sellerUsername,?string $sellerAvatarUrl,array $relatedCards,
        int $sellerListingCount,array $fields,
        ?MarketplaceListingPromotion $promotion,array $reviews,array $reviewAuthors,MarketplaceReviewSummary $summary,
        bool $canReview,?MarketplaceReview $ownReview,?string $csrf,bool $canManage,bool $hasExternalSale,
        bool $hasInternalPurchase,bool $canPurchaseListing,BasePath $basePath,bool $reviewed,bool $authenticated,
        ?string $viewerId=null,?PermissionAuthorizer $staffAuthorizer=null
    ):string{
        $now=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
        $badges='';
        if($promotion?->pinnedAt($now))$badges.='<span class="market-badge">Sabit</span>';
        if($promotion?->featuredAt($now))$badges.='<span class="market-badge">Öne Çıkan</span>';
        if($listing->state->value==='sold')$badges.='<span class="market-badge">Satıldı</span>';

        $galleryItems='';
        foreach($listing->media as $index=>$media){
            $imageAlt=$media->altText!==''?$media->altText:$listing->title.' görseli';
            $galleryItems.='<figure class="market-detail-media'.($index===0?' is-primary':'').'">'
                .'<img data-market-cover-image'.($index===0?' fetchpriority="high"':' loading="lazy"')
                .' src="'.self::e($basePath->prepend('/marketplace/media/'.$media->mediaId->value()))
                .'" alt="'.self::e($imageAlt).'">'
                .'<span class="market-detail-media-fallback" data-market-cover-fallback hidden aria-hidden="true">'
                .'<span class="market-cover-symbol">◇</span><span>İlan görseli görüntülenemedi</span></span></figure>';
        }
        $gallery='<section class="surface-panel market-detail-gallery" aria-label="İlan görselleri">'
            .($galleryItems===''?'<div class="market-detail-gallery-empty"><span aria-hidden="true">▧</span>'
                .'<strong>Bu ilan için görsel eklenmemiş.</strong><small>İlan açıklamasındaki bilgileri inceleyebilirsiniz.</small></div>'
                :'<div class="market-detail-media-grid'.(count($listing->media)===1?' is-single':'').'">'.$galleryItems.'</div>').'</section>';

        $sellerProfile=ProfileHtml::memberPath($basePath,$sellerUsername);
        $sellerMarket=$basePath->prepend('/marketplace/sellers/'.rawurlencode($sellerUsername));

        $custom='';
        $byKey=[];foreach($fields as $f)$byKey[$f->key]=$f;
        foreach($listing->customValues as $key=>$value){
            $label=$byKey[$key]->label??$key;
            $custom.='<dt>'.self::e($label).'</dt><dd>'.self::e(self::value($value)).'</dd>';
        }

        $tags='';
        foreach($listing->tags as $tag){
            $tags.='<a href="'.self::e($basePath->prepend('/marketplace?tag='.rawurlencode($tag))).'">#'.self::e($tag).'</a>';
        }

        $reviewHtml='';
        foreach($reviews as $review){
            $author=$reviewAuthors[$review->reviewerUserId->value()]??'Silinmiş kullanıcı';
            $reviewHtml.='<article class="market-review"><div><strong>'.self::e($author).'</strong><span class="market-stars">'
                .self::e(self::stars($review->rating)).'</span></div><p>'.nl2br(self::e($review->body),false).'</p>'
                .'<small class="muted">'.self::e($review->updatedAt->format('Y-m-d H:i')).' UTC</small></article>';
        }
        if($reviewHtml===''){
            $reviewHtml='<div class="surface-empty"><strong>Henüz değerlendirme yok.</strong>'
                .'<span>İlk değerlendirme geldiğinde burada görünecek.</span></div>';
        }

        $reviewForm='';
        if($canReview&&$csrf!==null){
            $reviewForm='<form method="post" action="'.self::e($basePath->prepend('/marketplace/listings/'.$listing->listingId->value().'/review'))
                .'" class="search-form market-review-form">'.self::csrf($csrf)
                .'<label><span>Puan</span><select name="rating">';
            for($i=5;$i>=1;--$i){
                $reviewForm.='<option value="'.$i.'"'.(($ownReview?->rating??5)===$i?' selected':'').'>'.$i.'/5</option>';
            }
            $reviewForm.='</select></label><label class="search-wide"><span>Yorum</span>'
                .'<textarea name="body" maxlength="5000" rows="5" required>'.self::e($ownReview?->body??'').'</textarea></label>'
                .'<div class="search-actions"><button type="submit">'
                .($ownReview===null?'Değerlendir':'Değerlendirmeyi güncelle').'</button></div></form>';
        }

        $purchaseActions='';
        if($hasExternalSale){
            $purchaseActions.='<a class="fx-btn" href="'.self::e($basePath->prepend(
                '/marketplace/listings/'.$listing->listingId->value().'/external',
            )).'">Haricî siteden satın al</a>';
        }
        if($hasInternalPurchase&&$authenticated&&$canPurchaseListing&&$csrf!==null){
            $purchaseActions.='<form method="post" action="'.self::e($basePath->prepend(
                '/marketplace/cart/'.$listing->listingId->value(),
            )).'">'.self::csrf($csrf).'<input type="hidden" name="action" value="add">'
                .'<button class="fx-btn fx-btn--primary" type="submit">Sepete ekle</button></form>';
        }
        if($hasInternalPurchase&&!$authenticated){
            $purchaseActions.='<p class="market-purchase-unavailable">Forwext üzerinden satın almak için hesabınla giriş yap veya kayıt ol.</p>'
                .'<a class="fx-btn fx-btn--primary" href="'.self::e($basePath->prepend('/login')).'">Giriş yap</a>'
                .'<a class="fx-btn" href="'.self::e($basePath->prepend('/register')).'">Kayıt ol</a>';
        }
        if($canManage){
            $purchaseActions.='<a class="fx-btn" href="'.self::e($basePath->prepend(
                '/marketplace/manage?listing='.$listing->listingId->value(),
            )).'">İlanı yönet</a>';
        }

        $initial=mb_strtoupper(mb_substr($sellerUsername,0,1,'UTF-8'),'UTF-8');
        $sellerAvatar=$sellerAvatarUrl===null
            ? '<span class="market-seller-avatar" aria-hidden="true">'.self::e($initial).'</span>'
            : '<img class="market-seller-avatar market-seller-avatar--image" data-member-avatar-image src="'.self::e($sellerAvatarUrl).'" alt="" loading="lazy" decoding="async"><span class="market-seller-avatar market-seller-avatar--fallback" data-avatar-fallback aria-hidden="true">'.self::e($initial).'</span>';
        $related=$relatedCards===[]?''
            :'<section class="surface-panel market-related-panel"><header><h2>Benzer ürünler</h2>'
                .'<a href="'.self::e($basePath->prepend('/marketplace?category='.rawurlencode($category->slug))).'">Tümünü gör →</a></header>'
                .self::cards($relatedCards,$basePath,'grid').'</section>';
        $trustItems='';
        if($hasInternalPurchase)$trustItems.='<li><span aria-hidden="true">✓</span> Forwext üzerinden sipariş</li>';
        if($hasExternalSale)$trustItems.='<li><span aria-hidden="true">↗</span> Satıcının harici satış sayfası</li>';
        $trust=$trustItems===''?'':'<ul class="market-purchase-promises" aria-label="Satın alma seçenekleri">'.$trustItems.'</ul>';
        $tabs='<nav class="market-detail-tabs" aria-label="İlan ayrıntıları">'
            .'<a href="#listing-description">Açıklama</a>'
            .($custom===''?'':'<a href="#listing-specs">Özellikler</a>')
            .'<a href="#listing-reviews">Değerlendirmeler ('.number_format($summary->count,0,',','.').')</a></nav>';
        $details='<div class="market-detail-content">'
            .'<section id="listing-description" class="surface-panel market-detail-section"><h2>Ürün açıklaması</h2><div class="about">'
            .nl2br(self::e($listing->description),false).'</div></section>'
            .($custom===''?'':'<section id="listing-specs" class="surface-panel market-detail-section"><h2>Özellikler</h2>'
                .'<dl class="market-specs">'.$custom.'</dl></section>')
            .'<section id="listing-reviews" class="surface-panel market-detail-reviews"><header><div><h2>Değerlendirmeler</h2><p>'
            .self::e(self::rating($summary->average(),$summary->count)).'</p></div></header>'
            .'<div class="market-review-list">'.$reviewHtml.'</div>'.$reviewForm.'</section></div>';

        $body='<article class="market-detail-page discovery-page">'
            .($reviewed?'<div class="notification-settings-notice" role="status">Değerlendirmen kaydedildi.</div>':'')
            .'<div class="market-detail-layout"><div class="market-detail-main">'
            .'<div class="market-detail-overview">'.$gallery
            .'<section class="surface-panel market-detail-product">'
            .'<div class="market-detail-badges">'.($badges===''?'<span class="market-badge market-badge--category">'.self::e($category->name).'</span>':$badges.'<span class="market-badge market-badge--category">'.self::e($category->name).'</span>').'</div>'
            .'<h1>'.self::e($listing->title).'</h1>'
            .'<div class="market-detail-seller-inline"><a class="market-seller-avatar-link" href="'.self::e($sellerProfile).'" aria-label="'.self::e($sellerUsername).' profil kartını aç">'.$sellerAvatar.'</a>'
            .'<div><a href="'.self::e($sellerProfile).'">'.self::e($sellerUsername).'</a><span>'.number_format($sellerListingCount,0,',','.').' görünür ilan</span></div></div>'
            .'<a class="market-detail-rating" href="#listing-reviews"><span class="market-stars" aria-label="'.self::e(self::rating($summary->average(),$summary->count)).'">'
            .self::e(self::stars($summary->average()===null?0:(int)round($summary->average()))).'</span> '
            .self::e(self::rating($summary->average(),$summary->count)).'</a>'
            .'<div class="market-detail-price-line"><strong>'.self::e(self::money($listing->price->minorUnits,$listing->price->currency)).'</strong>'
            .'<span>İlan güncellemesi: '.self::e($listing->updatedAt->format('d.m.Y')).'</span></div>'
            .($tags===''?'':'<div class="market-detail-tags"><h2>Etiketler</h2><div class="market-tags">'.$tags.'</div></div>')
            .($purchaseActions===''?'<p class="market-purchase-unavailable">Bu ilan için şu anda satın alma seçeneği sunulmuyor.</p>'
                :'<div class="market-purchase-actions">'.$purchaseActions.'</div>').$trust
            .'</section></div>'.$tabs.$details.'</div>'
            .'<aside class="market-detail-rail" aria-label="Satıcı ve benzer ürünler">'
            .'<section class="surface-panel market-detail-seller-card"><header><h2>Satıcı bilgileri</h2>'
            .'<a href="'.self::e($sellerMarket).'">Tüm ilanları gör →</a></header>'
            .'<a class="market-seller-avatar-link" href="'.self::e($sellerProfile).'" aria-label="'.self::e($sellerUsername).' profil kartını aç">'.$sellerAvatar.'</a>'
            .'<a class="market-seller-name" href="'.self::e($sellerProfile).'">'.self::e($sellerUsername).'</a>'
            .'<span class="market-seller-rating">'.number_format($sellerListingCount,0,',','.').' herkese açık ilan</span>'
            .'<div class="market-seller-facts"><span><strong>'.self::e(self::rating($summary->average(),$summary->count)).'</strong><small>Bu ilanın puanı</small></span>'
            .'<span><strong>'.number_format($summary->count,0,',','.').'</strong><small>Değerlendirme</small></span></div>'
            .'<a class="fx-btn" href="'.self::e($sellerProfile).'">Forwext profilini görüntüle</a></section>'
            .$related.'</aside></div></article>';

        return ProfileHtml::page($listing->title,$body,$basePath,
            breadcrumbs:new BreadcrumbTrail([
                new BreadcrumbItem('Ana Sayfa','/'),
                new BreadcrumbItem('Marketplace','/marketplace'),
                new BreadcrumbItem($listing->title),
            ]),authenticated:$authenticated,viewerId:$viewerId,staffAuthorizer:$staffAuthorizer);
    }

    /** @param list<MarketplaceListingCard> $cards */
    public static function seller(
        string $username,array $cards,int $page,int $total,\DateTimeImmutable $joinedAt,?string $avatarUrl,
        string $about,string $location,BasePath $basePath,bool $authenticated,
        ?string $viewerId=null,?PermissionAuthorizer $staffAuthorizer=null
    ):string{
        $profile=ProfileHtml::memberPath($basePath,$username);
        $initial=mb_strtoupper(mb_substr($username,0,1,'UTF-8'),'UTF-8');
        $action=$basePath->prepend('/marketplace/sellers/'.rawurlencode($username));
        $shown=count($cards);
        $reviewCount=array_sum(array_map(static fn(MarketplaceListingCard $card):int=>$card->reviewCount,$cards));
        $ratingTotal=array_sum(array_map(static fn(MarketplaceListingCard $card):int=>$card->ratingTotal,$cards));
        $average=$reviewCount===0?null:$ratingTotal/$reviewCount;
        $avatar=$avatarUrl===null
            ? '<span class="market-seller-avatar" aria-hidden="true">'.self::e($initial).'</span>'
            : '<img class="market-seller-avatar market-seller-avatar--image" data-member-avatar-image src="'.self::e($avatarUrl).'" alt="" loading="lazy" decoding="async"><span class="market-seller-avatar market-seller-avatar--fallback" data-avatar-fallback aria-hidden="true">'.self::e($initial).'</span>';
        $avatar='<a class="market-seller-avatar-link" href="'.self::e(ProfileHtml::memberPath($basePath,$username))
            .'" aria-label="'.self::e($username).' profil kartını aç">'.$avatar.'</a>';
        $since=$joinedAt->format('d.m.Y');
        $messageHref=$basePath->prepend('/account/conversations?to='.rawurlencode($username).'#new-conversation');
        $categoryCounts=[];
        foreach($cards as $card)$categoryCounts[$card->categoryName]=($categoryCounts[$card->categoryName]??0)+1;
        arsort($categoryCounts,SORT_NUMERIC);
        $categoryRows='';
        foreach(array_slice($categoryCounts,0,5,true) as $name=>$count){
            $categoryRows.='<li><span>'.self::e((string)$name).'</span><strong>'.number_format($count,0,',','.').'</strong></li>';
        }
        if($categoryRows==='')$categoryRows='<li class="market-seller-category-empty">Bu sayfada kategori bilgisi yok.</li>';
        $aboutText=trim($about)===''?'Bu üye henüz kendisi hakkında bir tanıtım yazısı paylaşmadı.':$about;
        $body='<section class="market-seller-page discovery-page">'
            .'<header class="surface-head market-seller-hero" id="seller-about"><div class="market-seller-hero-main"><div class="market-seller-identity">'
            .$avatar.'<div><span class="forum-eyebrow">FORWEXT MARKETPLACE · SATICI</span>'
            .'<h1><a class="market-seller-heading-link" href="'.self::e($profile).'">'.self::e($username).'</a></h1><p class="market-seller-about">'.self::e($aboutText).'</p>'
            .'<div class="market-seller-meta"><span>◷ '.self::e($since).' tarihinde katıldı</span>'
            .($location!==''?'<span>⌖ '.self::e($location).'</span>':'').'</div></div></div>'
            .'<div class="market-seller-hero-actions"><a class="fx-btn" href="'.self::e($profile).'">Forum profili</a>'
            .($authenticated?'<a class="fx-btn fx-btn--primary" href="'.self::e($messageHref).'">Mesaj gönder</a>':'')
            .'</div></div>'
            .'<dl class="market-seller-stats"><div><dt>Herkese açık ilan</dt><dd>'.number_format($total,0,',','.').'</dd></div>'
            .'<div><dt>Değerlendirme</dt><dd>'.number_format($reviewCount,0,',','.').'</dd></div>'
            .'<div><dt>Görünen puan ortalaması</dt><dd>'.($average===null?'—':number_format($average,1,',','.')).'</dd></div></dl></header>'
            .'<div class="market-seller-layout"><div class="market-seller-main">'
            .'<nav class="market-seller-tabs" aria-label="Satıcı sayfası">'
            .'<a href="'.self::e($action).'" aria-current="page">Ürünler <span>'.number_format($total,0,',','.').'</span></a>'
            .'<a href="#seller-about">Hakkında</a><a href="#seller-reviews-summary">Değerlendirmeler <span>'.number_format($reviewCount,0,',','.').'</span></a></nav>'
            .'<section class="surface-panel marketplace-results"><div class="market-result-head"><div>'
            .'<span class="forum-eyebrow">SATICININ PAYLAŞTIKLARI</span><h2>Ürünler</h2></div>'
            .'<span class="muted">'.number_format($total,0,',','.').' ilan</span></div>'
            .($cards===[]?'<div class="surface-empty market-seller-empty"><strong>'
                .($total===0?'Henüz herkese açık ilan yok.':'Bu sayfada gösterilecek ilan yok.')
                .'</strong><span>'.($total===0?'Satıcı bir ilan paylaştığında burada görünecek.':'Başka bir sayfaya geçebilir veya Marketplace’e dönebilirsin.').'</span>'
                .'<a class="fx-btn" href="'.self::e($basePath->prepend('/marketplace')).'">Marketplace’e dön</a></div>'
                :self::cards($cards,$basePath,'grid'))
            .self::sellerPagination($basePath,$username,$page,$total).'</section></div>'
            .'<aside class="market-seller-sidebar" aria-label="Satıcı bilgileri">'
            .'<section class="surface-panel market-seller-side-card market-seller-contact"><h2>Satıcı profili</h2>'
            .$avatar.'<strong>'.self::e($username).'</strong><p>'.self::e($location!==''?$location:'Forwext topluluk üyesi').'</p>'
            .($authenticated?'<a class="fx-btn fx-btn--primary" href="'.self::e($messageHref).'">Mesaj gönder</a>':'')
            .'<a class="fx-btn" href="'.self::e($profile).'">Forum profilini görüntüle</a></section>'
            .'<section class="surface-panel market-seller-side-card" id="seller-reviews-summary"><h2>Görünen ilanların puanı</h2>'
            .'<div class="market-seller-rating-summary"><strong>'.($average===null?'—':number_format($average,1,',','.')).'</strong>'
            .'<span aria-label="'.($average===null?'Henüz değerlendirme yok':number_format($average,1,',','.').' / 5').'">'
            .($average===null?'Henüz puan yok':str_repeat('★',(int)round($average)).str_repeat('☆',5-(int)round($average))).'</span>'
            .'<small>'.number_format($reviewCount,0,',','.').' görünür değerlendirme · bu sayfadaki ilanlar</small></div></section>'
            .'<section class="surface-panel market-seller-side-card"><h2>Bu sayfadaki kategoriler</h2><ul class="market-seller-category-list">'
            .$categoryRows.'</ul></section></aside></div></section>';

        return ProfileHtml::page($username.' Marketplace',$body,$basePath,
            breadcrumbs:new BreadcrumbTrail([
                new BreadcrumbItem('Ana Sayfa','/'),
                new BreadcrumbItem('Marketplace','/marketplace'),
                new BreadcrumbItem('Satıcılar',$basePath->prepend('/marketplace')),
                new BreadcrumbItem($username),
            ]),authenticated:$authenticated,viewerId:$viewerId,staffAuthorizer:$staffAuthorizer);
    }

    /**
     * @param list<MarketplaceListing> $listings
     * @param list<MarketplaceCategory> $categories
     * @param list<MarketplaceCustomFieldDefinition> $fields
     * @param list<MarketplaceReview> $reviews
     * @param array<string,string> $reviewAuthors
     */
    /** @param list<MarketplaceOrder> $sellerOrders */
    public static function manage(
        array $listings,array $categories,?MarketplaceListing $selected,?EntityId $newCategoryId,array $fields,
        ?MarketplaceListingPromotion $promotion,array $reviews,array $reviewAuthors,
        bool $canCreate,bool $canManageAll,bool $canFeature,bool $canModerateReviews,bool $canExternalSale,
        bool $canInternalSale,BasePath $basePath,string $csrf,bool $updated,string $viewerId,
        PermissionAuthorizer $staffAuthorizer,string $stateFilter='all',string $searchQuery='',array $sellerOrders=[]
    ):string{
        $action=self::e($basePath->prepend('/marketplace/manage'));
        $searchQuery=trim($searchQuery);
        $categoryNames=[];
        foreach($categories as $category)$categoryNames[$category->categoryId->value()]=$category->name;
        $states=['all'=>'Tümü', 'active'=>'Yayında', 'pending'=>'İncelemede', 'draft'=>'Taslak', 'paused'=>'Duraklatıldı', 'sold'=>'Satıldı', 'closed'=>'Kapatıldı', 'archived'=>'Arşiv'];
        if(!array_key_exists($stateFilter,$states))$stateFilter='all';
        $counts=array_fill_keys(array_keys($states),0);$counts['all']=count($listings);
        foreach($listings as $listing)if(isset($counts[$listing->state->value]))$counts[$listing->state->value]++;
        $revenue=[];$paidOrders=0;
        foreach($sellerOrders as $order){
            if(!$order instanceof MarketplaceOrder||$order->paymentState!==MarketplacePaymentState::Paid)continue;
            $revenue[$order->currency]=($revenue[$order->currency]??0)+$order->totalMinor;$paidOrders++;
        }
        ksort($revenue);
        $revenueLabel=$revenue===[]?'0,00 TRY':implode(' · ',array_map(static fn(string $currency,int $amount):string=>self::money($amount,$currency),array_keys($revenue),array_values($revenue)));
        $adminMode=$canManageAll;
        $visibleListings=$stateFilter==='all'?$listings:array_values(array_filter($listings,static fn(MarketplaceListing $listing):bool=>$listing->state->value===$stateFilter));
        if($searchQuery!==''){
            $visibleListings=array_values(array_filter($visibleListings,static function(MarketplaceListing $listing)use($searchQuery,$categoryNames):bool{
                $haystack=implode(' ',[$listing->title,$listing->slug,implode(' ',$listing->tags),$categoryNames[$listing->categoryId->value()]??'']);
                return stripos($haystack,$searchQuery)!==false;
            }));
        }
        $body='<section class="module-manage-page discovery-page seller-manage-page"><header class="surface-head module-manage-head seller-manage-hero"><div>'
            .'<span class="forum-eyebrow">'.($adminMode?'MARKETPLACE · YÖNETİM':'MARKETPLACE · SATICI PANELİ').'</span><h1>'.($adminMode?'Marketplace Yönetimi':'Ürün Yönetimi').'</h1>'
            .'<p>'.($adminMode?'Üye ilanlarını incele, durumlarını yönet ve yayın akışını denetle.':'İlanlarını düzenle, durumlarını takip et ve mağazanı yönet.').'</p></div>'
            .($adminMode&&$counts['pending']>0?'<a class="fx-btn fx-btn--primary" href="'.self::e($basePath->prepend('/marketplace/manage?state=pending')).'">İnceleme kuyruğu <span>'.(int)$counts['pending'].'</span></a>':'')
            .(!$adminMode&&$canCreate?'<a class="fx-btn fx-btn--primary" href="'.self::e($basePath->prepend('/marketplace/manage?new=1#seller-new-listing')).'">＋ Yeni ilan ekle</a>':'')
            .'</header>'
            .($updated?'<div class="notification-settings-notice" role="status">İşlem kaydedildi.</div>':'')
            .'<div class="seller-manage-layout"><aside class="seller-manage-sidebar" aria-label="'.($adminMode?'Marketplace yönetim menüsü':'Satıcı paneli menüsü').'"><section class="surface-panel seller-manage-nav"><h2>'.($adminMode?'Marketplace Yönetimi':'Satıcı Paneli').'</h2>'
            .'<a class="is-current" href="'.self::e($basePath->prepend('/marketplace/manage')).'" aria-current="page">▦ <span>'.($adminMode?'Tüm ilanlar':'Ürün yönetimi').'</span></a>'
            .($adminMode?'<a href="'.self::e($basePath->prepend('/marketplace/manage?state=pending')).'">◎ <span>İnceleme kuyruğu</span><span>'.(int)$counts['pending'].'</span></a>':'<a href="'.self::e($basePath->prepend('/marketplace/orders')).'">▤ <span>Siparişler</span></a>')
            .'<a href="'.self::e($basePath->prepend('/marketplace')).'">⌕ <span>Marketplace’i keşfet</span></a>'
            .'<a href="'.self::e($basePath->prepend('/support/tickets')).'">? <span>Destek</span></a></section>'
            .'<section class="surface-panel seller-manage-help"><h2>'.($adminMode?'İnceleme rehberi':'İlanını iyileştir').'</h2><p>'.($adminMode?'Bekleyen ilanları açarak içeriği, kategori ve görselleri incele; uygun ilanları yayınla.':'Açık bir başlık, doğru kategori ve açıklayıcı görseller ziyaretçilerin ürünü değerlendirmesine yardımcı olur.').'</p>'
            .'<a href="'.self::e($basePath->prepend('/marketplace')).'">Marketplace kurallarını gör →</a></section></aside>'
            .'<div class="seller-manage-main"><section class="seller-manage-stats" aria-label="İlan durum özeti">'
            .($adminMode
                ?self::sellerManageStat('Toplam ilan',$counts['all'],'Yönetim kapsamındaki ilanlar').self::sellerManageStat('Yayında',$counts['active'],'Aktif ilan').self::sellerManageStat('İncelemede',$counts['pending'],'Onay bekliyor').self::sellerManageStat('Taslak',$counts['draft'],'Yayınlanmamış ilan')
                :self::sellerManageStat('Toplam satış',$revenueLabel,$paidOrders.' ödenmiş sipariş').self::sellerManageStat('Sipariş',count($sellerOrders),'Bu mağazaya ait').self::sellerManageStat('Yayında',$counts['active'],'Aktif ilan').self::sellerManageStat('İncelemede / taslak',$counts['pending']+$counts['draft'],'Yayınlanmayı bekliyor'))
            .'</section><section class="surface-panel module-manage-section marketplace-manage-list"><header class="seller-manage-list-head"><div><h2>'.($adminMode?'Tüm ilanlar':'İlanlarım').'</h2><p>'.($adminMode?'İlan durumunu gözden geçir; bekleyenleri açıp onayla veya kapat.':'Ürününü ara, durumunu kontrol et ve düzenlemek için ilana gir.').'</p></div><span>'.count($visibleListings).' / '.count($listings).' sonuç</span></header>'
            .'<form class="seller-manage-search" method="get" action="'.$action.'"><label><span class="sr-only">'.($adminMode?'İlanlarda ara':'İlanlarımda ara').'</span><input type="search" name="q" maxlength="120" value="'.self::e($searchQuery).'" placeholder="Ürün adı, kategori veya etiket ara"></label>'
            .($stateFilter==='all'?'':'<input type="hidden" name="state" value="'.self::e($stateFilter).'">')
            .'<button type="submit">Ara</button>'.($searchQuery===''?'':'<a href="'.self::e($basePath->prepend('/marketplace/manage'.($stateFilter==='all'?'':'?state='.$stateFilter))).'">Aramayı temizle</a>').'</form>'
            .'<nav class="seller-manage-filters" aria-label="İlan durumuna göre filtrele">';
        foreach($states as $key=>$label){
            if($key!=='all'&&$counts[$key]===0&&$stateFilter!==$key)continue;
            $params=[];if($key!=='all')$params['state']=$key;if($searchQuery!=='')$params['q']=$searchQuery;
            $body.='<a href="'.self::e($basePath->prepend('/marketplace/manage'.($params===[]?'':'?'.http_build_query($params)))).'"'.($stateFilter===$key?' aria-current="page"':'').'>'.self::e($label).'<span>'.$counts[$key].'</span></a>';
        }
        $body.='</nav><div class="seller-manage-product-list">';
        if($visibleListings!==[]){
            $body.='<div class="seller-manage-table-head" aria-hidden="true"><span></span><span>Ürün</span><span>Kategori</span><span>Fiyat</span><span>Durum</span><span>Son güncelleme</span><span></span></div>';
        }
        if($visibleListings===[])$body.='<div class="surface-empty seller-manage-empty"><strong>'.($searchQuery!==''?'Aramana uygun ilan bulunamadı.':($stateFilter==='all'?'Henüz ilan eklemedin.':'Bu durumda ilan bulunmuyor.')).'</strong><span>'.($searchQuery!==''?'Arama sözcüğünü değiştirebilir veya tüm ilanlara dönebilirsin.':($stateFilter==='all'?'İlk ilanını oluşturarak Marketplace’te görünmeye başlayabilirsin.':'Farklı bir durum filtresi seçebilir veya yeni bir ilan oluşturabilirsin.')).'</span>'
            .($canCreate&&$stateFilter==='all'?'<a class="fx-btn fx-btn--primary" href="'.self::e($basePath->prepend('/marketplace/manage?new=1#seller-new-listing')).'">İlk ilanını oluştur</a>':'').'</div>';
        foreach($visibleListings as $listing){
            $href=self::e($basePath->prepend('/marketplace/manage?listing='.$listing->listingId->value()));
            $media=$listing->media[0]??null;
            $thumb=$media===null?'<span class="seller-manage-thumb seller-manage-thumb--empty" aria-hidden="true">◇</span>'
                :'<span class="seller-manage-thumb-frame"><img class="seller-manage-thumb" data-market-cover-image src="'.self::e($basePath->prepend('/marketplace/media/'.$media->mediaId->value())).'" alt="'.self::e($media->altText!==''?$media->altText:$listing->title).'" loading="lazy">'
                    .'<span class="seller-manage-thumb-fallback" data-market-cover-fallback hidden aria-hidden="true">◇</span></span>';
            $category=$categoryNames[$listing->categoryId->value()]??'Kategori kaldırılmış';
            $updatedAt=$listing->updatedAt->setTimezone(new DateTimeZone('Europe/Istanbul'))->format('d.m.Y');
            $body.='<a class="module-manage-row seller-manage-product-row" href="'.$href.'">'.$thumb
                .'<span class="seller-manage-product-copy"><strong>'.self::e($listing->title).'</strong><small>'.self::e($listing->slug).'</small></span>'
                .'<span class="seller-manage-product-category">'.self::e($category).'</span>'
                .'<span class="seller-manage-price"><small>Fiyat</small><strong>'.self::e(self::money($listing->price->minorUnits,$listing->price->currency)).'</strong></span>'
                .'<span class="seller-manage-status seller-manage-status--'.self::e($listing->state->value).'">'.self::e(self::sellerStateLabel($listing->state)).'</span>'
                .'<span class="seller-manage-updated"><small>Güncellendi</small><time datetime="'.self::e($listing->updatedAt->format(DATE_ATOM)).'">'.$updatedAt.'</time></span>'
                .'<span class="seller-manage-row-action">'.($adminMode?'İncele':'Düzenle').' <span aria-hidden="true">→</span></span></a>';
        }
        $body.='</div><p class="seller-manage-list-foot">Durum özeti, yönetim panelinde yüklenen en fazla 100 ilana dayanır.</p></section>';

        $recentOrders=array_slice($sellerOrders,0,5);
        if(!$adminMode){
        $body.='<section class="surface-panel seller-manage-orders"><header><div><h2>Son siparişler</h2><p>Ödeme ve teslimat durumunu sipariş ayrıntısında yönet.</p></div>'
            .'<a href="'.self::e($basePath->prepend('/marketplace/orders')).'">Tüm siparişler →</a></header>';
        if($recentOrders===[])$body.='<p class="seller-manage-orders-empty">Henüz mağazana ait sipariş bulunmuyor.</p>';
        else{
            $body.='<ul>';
            foreach($recentOrders as $order){
                if(!$order instanceof MarketplaceOrder)continue;
                $time=$order->createdAt->setTimezone(new DateTimeZone('Europe/Istanbul'))->format('d.m.Y H:i');
                $state=match($order->state->value){'pending'=>'İşlemde','confirmed'=>'Onaylandı','completed'=>'Tamamlandı','cancelled'=>'İptal edildi',default=>'Durum bilinmiyor'};
                $body.='<li><a href="'.self::e($basePath->prepend('/marketplace/orders/'.$order->orderId->value())).'"><span><strong>'.self::e($order->orderNumber).'</strong><small>'.$time.' · '.self::e($state).'</small></span><b>'.self::e(self::money($order->totalMinor,$order->currency)).'</b></a></li>';
            }
            $body.='</ul>';
        }
        $body.='</section>';
        }

        if($selected===null&&$newCategoryId===null&&$canCreate&&!$adminMode){
            $body.='<section id="seller-new-listing" class="surface-panel module-manage-section marketplace-category-picker"><header><div><h2>Yeni ilan oluştur</h2>'
    .'<p class="muted">Önce ilan kategorisini seç; sonraki ekranda ilan ayrıntılarını doldurup taslak olarak kaydedebilirsin.</p></div></header><div class="market-category-links">';
            foreach($categories as $category)$body.='<a href="'.self::e($basePath->prepend('/marketplace/manage?new_category='.$category->categoryId->value())).'">'.self::e($category->name).'</a>';
            $body.='</div></section>';
        }
        $body.='<section class="surface-panel seller-manage-quick-actions"><h2>Hızlı işlemler</h2>'
            .($adminMode?'<a href="'.self::e($basePath->prepend('/marketplace/manage?state=pending')).'">İnceleme kuyruğunu aç <span aria-hidden="true">→</span></a>':'<a href="'.self::e($basePath->prepend('/marketplace/orders')).'">Sipariş geçmişini görüntüle <span aria-hidden="true">→</span></a>')
            .'<a href="'.self::e($basePath->prepend('/marketplace')).'">'.($adminMode?'Marketplace’i görüntüle':'Yayındaki ilanlarını görüntüle').' <span aria-hidden="true">→</span></a>'
            .'<a href="'.self::e($basePath->prepend('/support/new')).'">Destek ekibine ulaş <span aria-hidden="true">→</span></a></section></div></div>';

        $formCategory=$selected?->categoryId??$newCategoryId;
        if($formCategory!==null&&($selected!==null||$canCreate)){
            $current=[];if($selected!==null)$current=$selected->customValues;
            $body.='<section class="surface-panel module-manage-section marketplace-editor"><h2>'
    .($selected===null?'Yeni ilan':'İlanı düzenle').'</h2>'
                .'<form method="post" action="'.$action.'" class="search-form">'.self::csrf($csrf)
                .'<input type="hidden" name="action" value="listing_save"><input type="hidden" name="listing_id" value="'.self::e($selected?->listingId->value()??'').'">'
                .'<input type="hidden" name="category_id" value="'.self::e($formCategory->value()).'">'
                .'<label><span>Slug</span><input name="slug" maxlength="160" required value="'.self::e($selected?->slug??'').'"></label>'
                .'<label><span>Başlık</span><input name="title" maxlength="180" required value="'.self::e($selected?->title??'').'"></label>'
                .'<label><span>Fiyat</span><input name="price" required value="'.self::e($selected===null?'':self::decimal($selected->price->minorUnits)).'" placeholder="1250.00"></label>'
                .'<label><span>Para birimi</span><input name="currency" maxlength="3" required value="'.self::e($selected?->price->currency??'TRY').'"></label>'
                .'<label class="search-wide"><span>Etiketler (virgülle)</span><input name="tags" value="'.self::e($selected===null?'':implode(', ',$selected->tags)).'"></label>'
                .'<label class="search-wide"><span>Açıklama</span><textarea name="description" maxlength="120000" rows="10" required>'.self::e($selected?->description??'').'</textarea></label>';
            foreach($fields as $field)$body.=self::customField($field,$current[$field->key]??null);
            $body.='<div class="search-actions"><button type="submit">İlanı kaydet</button></div></form></section>';
        }

        if($selected!==null){
            if($canExternalSale){
                $body.='<section class="surface-panel module-manage-link-panel"><h2>Haricî satış</h2><p><a href="'.self::e($basePath->prepend('/marketplace/manage/external/'.$selected->listingId->value())).'">Haricî satış bağlantısını yönet</a></p></section>';
            }
            if($canInternalSale){
                $body.='<section class="surface-panel module-manage-link-panel"><h2>Dahili satış</h2><p><a href="'.self::e($basePath->prepend('/marketplace/manage/internal/'.$selected->listingId->value())).'">Dahili satın alımı yönet</a></p></section>';
            }
            $body.='<section class="surface-panel module-manage-link-panel"><h2>Dijital teslimat</h2><p><a href="'
                .self::e($basePath->prepend('/marketplace/manage/delivery/'.$selected->listingId->value()))
                .'">Teslimat türünü, dosyayı ve anahtar havuzunu yönet</a></p></section>';
            $body.='<section class="surface-panel module-manage-section marketplace-media-manage"><h2>İlan görselleri</h2><div class="market-media">';
            foreach($selected->media as $media){
                $body.='<figure><span class="market-media-image-frame"><img data-market-cover-image src="'.self::e($basePath->prepend('/marketplace/media/'.$media->mediaId->value())).'" alt="'.self::e($media->altText).'">'
                    .'<span class="market-media-image-fallback" data-market-cover-fallback hidden aria-hidden="true"><span class="market-cover-symbol">◇</span><span>Görsel görüntülenemedi</span></span></span>'
                    .'<form method="post" enctype="multipart/form-data" action="'.self::e($basePath->prepend('/marketplace/listings/'.$selected->listingId->value().'/media')).'">'
                    .self::csrf($csrf).'<input type="hidden" name="action" value="delete"><input type="hidden" name="media_id" value="'.$media->mediaId->value().'">'
                    .'<button type="submit">Görseli sil</button></form></figure>';
            }
            $body.='</div><form method="post" enctype="multipart/form-data" action="'.self::e($basePath->prepend('/marketplace/listings/'.$selected->listingId->value().'/media')).'" class="search-form">'
                .self::csrf($csrf).'<label><span>Görsel (JPEG/PNG/WebP)</span><input type="file" name="file" accept="image/jpeg,image/png,image/webp" required></label>'
                .'<label><span>Alt metin</span><input name="alt" maxlength="500"></label><div class="search-actions"><button type="submit">Görsel yükle</button></div></form></section>';
            $body.='<section class="surface-panel module-manage-section marketplace-lifecycle"><h2>Yaşam döngüsü</h2><div class="market-actions">'
                .self::stateActions($selected,$action,$csrf,$canManageAll).'</div></section>';
            if($canFeature&&$selected->state->publicVisible()){
                $body.='<section class="surface-panel module-manage-section marketplace-promotion"><h2>Öne çıkarma / sabitleme</h2><form method="post" action="'.$action.'" class="search-form">'
                    .self::csrf($csrf).'<input type="hidden" name="action" value="promotion_save"><input type="hidden" name="listing_id" value="'.$selected->listingId->value().'">'
                    .'<label><span>Öne çıkarma bitişi (UTC)</span><input type="datetime-local" name="featured_until" value="'.self::e($promotion?->featuredUntil?->format('Y-m-d\TH:i')??'').'"></label>'
                    .'<label><span>Sabitleme bitişi (UTC)</span><input type="datetime-local" name="pinned_until" value="'.self::e($promotion?->pinnedUntil?->format('Y-m-d\TH:i')??'').'"></label>'
                    .'<div class="search-actions"><button type="submit">Yerleşimi kaydet</button></div></form></section>';
            }
            if($canModerateReviews){
                $body.='<section class="surface-panel module-manage-section marketplace-review-moderation"><h2>Review moderasyonu</h2>';
                if($reviews===[])$body.='<p class="muted">Bu ilanda review yok.</p>';
                foreach($reviews as $review){
                    $author=$reviewAuthors[$review->reviewerUserId->value()]??$review->reviewerUserId->value();
                    $body.='<article class="market-review"><strong>'.self::e($author).' · '.$review->rating.'/5 · '.self::e($review->state->value).'</strong>'
                        .'<p>'.nl2br(self::e($review->body),false).'</p><form method="post" action="'.$action.'" class="market-actions">'
                        .self::csrf($csrf).'<input type="hidden" name="action" value="review_moderate"><input type="hidden" name="review_id" value="'.$review->reviewId->value().'">'
                        .'<input type="hidden" name="visible" value="'.($review->state->value==='visible'?'0':'1').'"><button type="submit">'
                        .($review->state->value==='visible'?'Gizle':'Görünür yap').'</button></form></article>';
                }
                $body.='</section>';
            }
        }

        $body.='</section>';
        return ProfileHtml::page('Marketplace Yönetimi',$body,$basePath,authenticated:true,viewerId:$viewerId,staffAuthorizer:$staffAuthorizer);
    }

    private static function sellerManageStat(string $label,string|int $value,string $hint):string
    {
        $formatted=is_int($value)?number_format($value,0,',','.'):self::e($value);
        return '<article class="surface-panel seller-manage-stat"><span>'.self::e($label).'</span><strong>'.$formatted.'</strong><small>'.self::e($hint).'</small></article>';
    }

    private static function sellerStateLabel(MarketplaceListingState $state):string
    {
        return match($state){
            MarketplaceListingState::Draft=>'Taslak',MarketplaceListingState::Pending=>'İncelemede',
            MarketplaceListingState::Active=>'Yayında',MarketplaceListingState::Paused=>'Duraklatıldı',
            MarketplaceListingState::Sold=>'Satıldı',MarketplaceListingState::Closed=>'Kapatıldı',
            MarketplaceListingState::Archived=>'Arşiv',
        };
    }

    /** @param list<MarketplaceListingCard> $cards */
    public static function cards(array $cards,BasePath $basePath,string $view='grid'):string
    {
        if($cards===[])return '<div class="surface-empty marketplace-empty" role="status"><span class="marketplace-empty-mark" aria-hidden="true">◇</span><strong>'
            .'Bu ölçütlere uygun görünür ilan yok.</strong>'
            .'<span>Arama sözcüğünü veya filtreleri değiştirip yeniden deneyebilirsin.</span>'
            .'<a class="fx-btn" href="'.self::e($basePath->prepend('/marketplace')).'">Tüm ilanları göster</a></div>';
        $body='<div class="market-cards '.($view==='list'?'market-list':'market-grid').'">';
        foreach($cards as $card){
            $badges='';
            if($card->pinned)$badges.='<span class="market-badge">Sabit</span>';
            if($card->featured)$badges.='<span class="market-badge">Öne Çıkan</span>';
            if($card->state->value==='sold')$badges.='<span class="market-badge">Satıldı</span>';
            $listingHref=self::e($basePath->prepend('/marketplace/listings/'.$card->listingId->value()));
            $cover=$card->coverMediaId===null
                ?'<a class="market-cover market-cover--empty" href="'.$listingHref.'" aria-label="'.self::e($card->title).'">'
                    .'<span class="market-cover-fallback"><span class="market-cover-symbol" aria-hidden="true">◇</span><span>Görsel eklenmemiş</span></span></a>'
                :'<a class="market-cover" href="'.$listingHref.'" aria-label="'.self::e($card->title).' görselini ve ilanı aç"><img data-market-cover-image loading="lazy" decoding="async" src="'
                    .self::e($basePath->prepend('/marketplace/media/'.$card->coverMediaId->value())).'" alt="">'
                    .'<span class="market-cover-fallback" data-market-cover-fallback hidden aria-hidden="true"><span class="market-cover-symbol">◇</span><span>Görsel açılamadı</span></span></a>';
            $sellerProfile=ProfileHtml::memberPath($basePath,$card->sellerUsername);
            $sellerInitial=mb_strtoupper(mb_substr($card->sellerUsername,0,1,'UTF-8'),'UTF-8');
            $sellerAvatar='<a class="market-seller-avatar-link market-card-seller-avatar-link" href="'.self::e($sellerProfile).'" aria-label="'.self::e($card->sellerUsername).' profilini aç">'
                .'<img class="market-seller-avatar market-seller-avatar--image" data-member-avatar-image loading="lazy" decoding="async" src="'.self::e($sellerProfile.'/avatar').'" alt="">'
                .'<span class="market-seller-avatar market-seller-avatar--fallback" data-avatar-fallback aria-hidden="true">'.self::e($sellerInitial).'</span></a>';
            $body.='<article class="market-card">'.$cover.'<div class="market-card-body">'
                .($badges===''?'':'<div class="market-card-badges">'.$badges.'</div>')
                .'<div class="market-card-category">'.self::e($card->categoryName).'</div>'
                .'<h3><a href="'.$listingHref.'">'.self::e($card->title).'</a></h3>'
                .'<p class="market-price">'.self::e(self::money($card->price->minorUnits,$card->price->currency)).'</p>'
                .'<p class="market-card-meta">'.$sellerAvatar.'<span class="market-card-seller-label">Satıcı</span><a data-member-hovercard-trigger data-member-username="'.self::e($card->sellerUsername)
                .'" href="'.self::e($basePath->prepend('/marketplace/sellers/'.rawurlencode($card->sellerUsername))).'">'
                .self::e($card->sellerUsername).'</a><span aria-hidden="true"> · </span>'
                .self::e(self::rating($card->averageRating(),$card->reviewCount)).'</p></div></article>';
        }
        return $body.'</div>';
    }

    private static function stateActions(MarketplaceListing $listing,string $action,string $csrf,bool $staff):string
    {
        $buttons=[];
        if(in_array($listing->state->value,['draft','paused'],true))$buttons[]=['submit','İncelemeye gönder'];
        if($staff&&$listing->state->value==='pending')$buttons[]=['approve','Onayla'];
        if($listing->state->value==='active')$buttons[]=['pause','Duraklat'];
        if(in_array($listing->state->value,['active','paused'],true))$buttons[]=['sold','Satıldı işaretle'];
        if(in_array($listing->state->value,['draft','pending','active','paused'],true))$buttons[]=['close','Kapat'];
        if($staff&&in_array($listing->state->value,['sold','closed'],true))$buttons[]=['archive','Arşivle'];
        $html='';
        foreach($buttons as [$name,$label]){
            $html.='<form method="post" action="'.$action.'">'.self::csrf($csrf)
                .'<input type="hidden" name="action" value="'.$name.'"><input type="hidden" name="listing_id" value="'.$listing->listingId->value().'">'
                .'<button type="submit">'.$label.'</button></form>';
        }
        return $html===''?'<span class="muted">Bu durumda kullanılabilir geçiş yok.</span>':$html;
    }

    /** @param array<string,mixed> $query */
    private static function pagination(BasePath $basePath,MarketplaceListingQuery $query,?string $categorySlug,string $view,int $page,int $total,int $pageSize=15):string
    {
        $last=max(1,(int)ceil($total/$pageSize));if($last<=1)return '';
        $links='';
        foreach(array_unique(array_filter([$page-1,$page,$page+1],static fn(int $p):bool=>$p>=1&&$p<=$last)) as $p){
            $params=['page'=>$p,'view'=>$view,'sort'=>$query->sort->value,'per_page'=>$pageSize];
            if($query->text!==null)$params['q']=$query->text;
            if($categorySlug!==null)$params['category']=$categorySlug;
            if($query->currency!==null)$params['currency']=$query->currency;
            if($query->minPriceMinor!==null)$params['min']=self::decimal($query->minPriceMinor);
            if($query->maxPriceMinor!==null)$params['max']=self::decimal($query->maxPriceMinor);
            if($query->tag!==null)$params['tag']=$query->tag;
            if($query->featuredOnly)$params['featured']='1';
            $href=$basePath->prepend('/marketplace').'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
            $links.='<a class="fx-btn"'.($p===$page?' aria-current="page"':'').' href="'.self::e($href).'">'.$p.'</a>';
        }
        return '<nav class="surface-pagination market-pagination" aria-label="Marketplace sayfaları">'.$links.'</nav>';
    }

    private static function pageSizeOptions(int $current):string
    {
        $html='';foreach([15,30,45,60] as $size)$html.='<option value="'.$size.'"'.($current===$size?' selected':'').'>'.$size.' ürün</option>';
        return $html;
    }

    private static function categoryIcon(?string $icon,string $fallback):string
    {
        if($icon===null||$icon==='')return self::e($fallback);
        if(str_starts_with($icon,'https://')||preg_match('#^/uploads/marketplace-category-icons/[a-f0-9]{32}\.(?:png|jpe?g|webp)$#D',$icon)===1)return '<img data-market-cover-image src="'.self::e($icon).'" alt="" loading="lazy" referrerpolicy="no-referrer">'
            .'<span class="marketplace-category-icon-fallback" data-market-cover-fallback hidden>'.self::e($fallback).'</span>';
        return self::e($icon);
    }

    private static function sellerPagination(BasePath $basePath,string $username,int $page,int $total):string
    {
        $last=max(1,(int)ceil($total/24));
        if($last<=1)return '';
        $links='';
        foreach(array_unique(array_filter([$page-1,$page,$page+1],static fn(int $p):bool=>$p>=1&&$p<=$last)) as $target){
            $href=$basePath->prepend('/marketplace/sellers/'.rawurlencode($username)).'?page='.$target;
            $links.='<a class="fx-btn"'.($target===$page?' aria-current="page"':'').' href="'.self::e($href).'">'.$target.'</a>';
        }
        return '<nav class="surface-pagination market-pagination" aria-label="Satıcı ilan sayfaları">'.$links.'</nav>';
    }

    /** @param list<MarketplaceCategory> $categories */
    private static function selectedCategorySlug(array $categories,?EntityId $categoryId):?string
    {
        if($categoryId===null)return null;
        foreach($categories as $category){
            if($category->categoryId->equals($categoryId))return $category->slug;
        }
        return null;
    }

    /** @param array<string,string|int|bool> $current */
    private static function customField(MarketplaceCustomFieldDefinition $field,mixed $value):string
    {
        $name='custom_'.$field->key;$label=self::e($field->label).($field->required?' *':'');
        return match($field->type){
            MarketplaceCustomFieldType::Text=>'<label class="search-wide"><span>'.$label.'</span><input name="'.$name.'" maxlength="5000" value="'.self::e(is_string($value)?$value:'').'"></label>',
            MarketplaceCustomFieldType::Integer=>'<label><span>'.$label.'</span><input type="number" name="'.$name.'" value="'.self::e(is_int($value)?(string)$value:'').'"></label>',
            MarketplaceCustomFieldType::Boolean=>'<label><input type="checkbox" name="'.$name.'" value="1"'.($value===true?' checked':'').'> '.$label.'</label>',
            MarketplaceCustomFieldType::Select=>'<label><span>'.$label.'</span><select name="'.$name.'"><option value="">—</option>'.implode('',array_map(
                static fn(string $o):string=>'<option value="'.self::e($o).'"'.($value===$o?' selected':'').'>'.self::e($o).'</option>',$field->options
            )).'</select></label>',
        };
    }

    private static function money(int $minor,string $currency):string{return number_format($minor/100,2,',','.').' '.$currency;}
    private static function decimal(?int $minor):string{return $minor===null?'':number_format($minor/100,2,'.','');}
    private static function rating(?float $average,int $count):string{return $average===null?'Puan yok':number_format($average,1,',','.').'/5 ('.$count.')';}
    private static function stars(int $rating):string{return str_repeat('★',$rating).str_repeat('☆',5-$rating);}
    private static function value(string|int|bool $value):string{return is_bool($value)?($value?'Evet':'Hayır'):(string)$value;}
    private static function csrf(string $token):string{return '<input type="hidden" name="_csrf" value="'.self::e($token).'">';}
    private static function option(string $value,string $label,string $selected):string{return '<option value="'.self::e($value).'"'.($value===$selected?' selected':'').'>'.self::e($label).'</option>';}
    private static function e(string $value):string{return ProfileHtml::escape($value);}
}
