<?php

declare(strict_types=1);
namespace Forwext\App\Web\Appearance;
use Forwext\Core\Database\DatabaseConnection;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Ui\Appearance\SiteBackgroundRepository;
use Forwext\Core\Ui\Appearance\SiteBrandRepository;
final readonly class SiteBackgroundCssHandler implements RequestHandlerInterface
{
    private const PUBLIC_HERO_SELECTORS = '.faq-help-hero,.community-group-detail-hero,.community-group-hero,'
        . '.community-group-mine-hero,.giveaway-index-hero,.member-directory-hero,.portfolio-hero,.portfolio-manager-hero,'
        . '.profile-content-hero,.discovery-hero,'
        . '.forum-hero,.forum-home-hero,.forum-home-hero-secondary,.forum-view-hero,.minecraft-myservers-hero,'
        . '.minecraft-server-detail-hero,.seller-manage-hero,.server-directory-hero';

    private SiteBackgroundRepository $settings;
    private SiteBrandRepository $brand;
    public function __construct(DatabaseConnection $database){$this->settings=new SiteBackgroundRepository($database);$this->brand=new SiteBrandRepository($database);}
    public function handle(Request $request):Response
    {
        $state=$this->settings->current();$url=$state['image_url'];$css='';
        if($url!==null&&SiteBackgroundRepository::validUrl($url)===$url){
            $overlay=max(.68,min(.95,1-$state['visibility']/100));$quoted=json_encode($url,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR);
            $animation=$state['animate']?'forwextHeroBackgroundDrift 70s ease-in-out infinite alternate':'none';
            $css='body{--forwext-site-background-image:url('.$quoted.');--forwext-hero-background-animation:'.$animation.';background-color:#f2f6f3;background-image:linear-gradient(rgba(242,246,243,'.$overlay.'),rgba(242,246,243,'.$overlay.')) ,url('.$quoted.');background-size:cover,112% auto;background-position:center,50% 50%;background-attachment:fixed,fixed}';
            $heroOverlay=max(.45,min(.88,1-($state['visibility']/55)));
            $heroSelector='body:not([data-forwext-surface="admin"]) :is('.self::PUBLIC_HERO_SELECTORS.')';
            $css.=$heroSelector.'{background-image:linear-gradient(112deg,rgba(8,35,24,'.$heroOverlay.'),rgba(13,57,38,'.$heroOverlay.')),var(--forwext-site-background-image);background-size:cover,112% auto;background-position:center,50% 50%;background-repeat:no-repeat,no-repeat}';
            if($state['animate'])$css.='@media(prefers-reduced-motion:no-preference){body{animation:forwextBackgroundDrift 90s ease-in-out infinite alternate}'.$heroSelector.'{animation:forwextHeroBackgroundDrift 70s ease-in-out infinite alternate}@keyframes forwextBackgroundDrift{from{background-position:center,48% 49%}to{background-position:center,52% 51%}}@keyframes forwextHeroBackgroundDrift{from{background-position:center,48% 50%}to{background-position:center,53% 46%}}}';
        }
        $css.=self::brandCss($this->brand->current());
        return Response::text($css)->withHeader('Content-Type','text/css; charset=utf-8')->withHeader('Cache-Control','public, max-age=60')->withHeader('X-Content-Type-Options','nosniff');
    }

    /** @param array{mark_type:string,mark_value:?string} $brand */
    public static function brandCss(array $brand): string
    {
        $css='';
        $value=$brand['mark_value'];
        if(!in_array($brand['mark_type'],['image','upload','emoji'],true)||!is_string($value))return '';
        $valid=match($brand['mark_type']){
            'image'=>SiteBrandRepository::validImageUrl($value),
            'upload'=>SiteBrandRepository::validUploadPath($value),
            default=>SiteBrandRepository::validEmoji($value),
        };
        if($valid!==$value)return '';
        if($value!==null){
            if(in_array($brand['mark_type'],['image','upload'],true)){
                $quoted=json_encode($value,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
                $css.='body:not([data-forwext-surface="admin"]) .brand .brand-mark,body:not([data-forwext-surface="admin"]) .footer-brand-mark{display:none!important}'
                    .'body:not([data-forwext-surface="admin"]) .brand::before,body:not([data-forwext-surface="admin"]) .footer-brand-lockup::before{content:"";display:block!important;width:35px;height:35px;flex:0 0 35px;border-radius:9px;background:url('.$quoted.') center/contain no-repeat,linear-gradient(135deg,#176b43,#0f2a1e);box-shadow:0 3px 9px rgba(16,71,42,.12)}'
                    .'body:not([data-forwext-surface="admin"]) .footer-brand-lockup::before{width:39px;height:39px;flex-basis:39px}';
            }elseif($brand['mark_type']==='emoji'){
                $quoted=json_encode($value,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
                $css.='body:not([data-forwext-surface="admin"]) .brand .brand-mark,body:not([data-forwext-surface="admin"]) .footer-brand-mark{display:none!important}'
                    .'body:not([data-forwext-surface="admin"]) .brand::before,body:not([data-forwext-surface="admin"]) .footer-brand-lockup::before{content:'.$quoted.';display:grid!important;place-items:center;width:35px;height:35px;flex:0 0 35px;border-radius:9px;background:#0f2a1e;font:24px/1 sans-serif}'
                    .'body:not([data-forwext-surface="admin"]) .footer-brand-lockup::before{width:39px;height:39px;flex-basis:39px;font-size:27px}';
            }
        }
        return $css;
    }
}
