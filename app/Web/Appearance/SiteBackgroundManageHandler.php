<?php

declare(strict_types=1);

namespace Forwext\App\Web\Appearance;

use Forwext\App\Web\Admin\AdminAssetsHtml;
use Forwext\App\Web\AssetUrl;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Database\DatabaseConnection;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Http\HttpMethod;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Http\Upload\UploadedFile;
use Forwext\Core\Http\Security\Csrf\CsrfMiddleware;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Storage\StorageDriver;
use Forwext\Core\Storage\StoragePath;
use Forwext\Core\Ui\Appearance\SiteBackgroundRepository;
use Forwext\Core\Ui\Appearance\SiteBrandRepository;
use InvalidArgumentException;
use Throwable;

final readonly class SiteBackgroundManageHandler implements RequestHandlerInterface
{
    private const LOGO_MAX_BYTES = 2_097_152;
    private const BACKGROUND_MAX_BYTES = 12_582_912;
    private const BACKGROUND_MAX_PIXELS = 100_000_000;
    private SiteBackgroundRepository $settings;
    private SiteBrandRepository $brand;
    public function __construct(DatabaseConnection $database, private ProfileViewerResolver $viewers, private PermissionAuthorizer $authorizer, private BasePath $basePath, private StorageDriver $storage)
    { $this->settings=new SiteBackgroundRepository($database); $this->brand=new SiteBrandRepository($database); }

    public function handle(Request $request): Response
    {
        $actor=$this->viewers->resolve($request);
        if ($actor===null) return Response::text('Authentication required.',401)->withHeader('Cache-Control','no-store');
        if (!$this->authorizer->allows($actor,PermissionKey::fromString('appearance.manage'))) return Response::text('Forbidden',403)->withHeader('Cache-Control','no-store');
        try {
            if ($request->method()===HttpMethod::Post) return $this->save($request);
            $csrf=$request->attribute(CsrfMiddleware::ATTRIBUTE_TOKEN);
            if (!is_string($csrf)||$csrf==='') return Response::text('Internal Server Error',500)->withHeader('Cache-Control','no-store');
            $state=$this->settings->current();
            $content=SiteBackgroundManageHtml::page($state,$this->brand->current(),$this->basePath,$csrf,($request->query()['saved']??null)==='1');
            return Response::html(ProfileHtml::page('Site markası ve arka planı',$content,$this->basePath,breadcrumbs:AdminAssetsHtml::breadcrumbTrail('Site görünümü','Görünüm'),authenticated:true,viewerId:$actor->value(),headAssets:$this->headAssets(),staffAuthorizer:$this->authorizer))
                ->withHeader('Cache-Control','private, no-store')->withHeader('X-Robots-Tag','noindex,nofollow');
        } catch (InvalidArgumentException $exception) {
            $csrf=$request->attribute(CsrfMiddleware::ATTRIBUTE_TOKEN);
            if(!is_string($csrf)||$csrf==='')return Response::text('Bad Request',400)->withHeader('Cache-Control','no-store');
            $content=SiteBackgroundManageHtml::page($this->settings->current(),$this->brand->current(),$this->basePath,$csrf,false,$exception->getMessage());
            return Response::html(ProfileHtml::page('Site markası ve arka planı',$content,$this->basePath,breadcrumbs:AdminAssetsHtml::breadcrumbTrail('Site görünümü','Görünüm'),authenticated:true,viewerId:$actor->value(),headAssets:$this->headAssets(),staffAuthorizer:$this->authorizer),422)
                ->withHeader('Cache-Control','private, no-store')->withHeader('X-Robots-Tag','noindex,nofollow');
        }
    }

    private function headAssets(): string
    {
        return AdminAssetsHtml::headAssets($this->basePath)
            . '<script src="' . ProfileHtml::escape(AssetUrl::versioned(
                $this->basePath,
                'assets/site-background-preview.js',
            )) . '" defer></script>';
    }

    private function save(Request $request): Response
    {
        $body=$request->parsedBody();
        $backgroundBefore=$this->settings->current();
        $brandBefore=$this->brand->current();
        $raw=$body['image_url']??'';
        if (!is_string($raw)||strlen($raw)>2048) throw new InvalidArgumentException('Image URL is invalid.');
        $backgroundUpload=$request->uploads()['image_file']??null;
        $hasBackgroundUpload=$backgroundUpload instanceof UploadedFile&&$backgroundUpload->error!==UPLOAD_ERR_NO_FILE;
        $backgroundContents=null;
        $backgroundFilename=null;
        $backgroundImage=null;
        if($hasBackgroundUpload){
            $backgroundContents=$this->readBackgroundUpload($backgroundUpload);
            $backgroundImage=$this->inspectBackgroundImage($backgroundContents);
            $backgroundFilename=hash('sha256',$backgroundContents).'.'.$backgroundImage['extension'];
            $url=$this->basePath->prepend('/site-background-image/'.$backgroundFilename);
        }else{
            $url=trim($raw)===''?null:SiteBackgroundRepository::validUrl($raw);
            if(trim($raw)!==''&&$url===null)throw new InvalidArgumentException('Only HTTPS image URLs or an existing uploaded image are allowed.');
            $existingBackground=$backgroundBefore['image_url'];
            if(trim($raw)===''&&($body['clear_image']??null)!=='1'
                &&SiteBackgroundRepository::uploadedImageFilename($existingBackground)!==null){
                $url=$existingBackground;
            }
        }
        $visibility=$body['visibility']??'14';
        if (!is_string($visibility)||!ctype_digit($visibility)||(int)$visibility<5||(int)$visibility>30) throw new InvalidArgumentException('Visibility is invalid.');
        $animate=($body['animate']??null)==='1';
        $brandType=$body['brand_type']??'image';
        $brandInput=$body['brand_value']??'';
        if (!is_string($brandType)||!in_array($brandType,['image','upload','emoji'],true)||!is_string($brandInput)||strlen($brandInput)>2048) {
            throw new InvalidArgumentException('Brand mark is invalid.');
        }
        $brandInput=trim($brandInput);
        $brandValue=null;
        $storedLogoPath=null;
        if($brandType==='upload'){
            $upload=$request->uploads()['brand_file']??null;
            if($upload instanceof UploadedFile && $upload->error!==UPLOAD_ERR_NO_FILE){
                $contents=$this->readLogoUpload($upload);
                $logoImage=$this->inspectLogo($contents);
                $filename=hash('sha256',$contents).'.'.$logoImage['extension'];
                $storedLogoPath='site-brand/'.$filename;
                $brandValue=$this->basePath->prepend('/site-brand-logo/'.$filename);
                $this->storage->put(StoragePath::fromString($storedLogoPath),$contents,\Forwext\Core\Storage\StorageVisibility::Public,$logoImage['mime']);
            }elseif($brandBefore['mark_type']==='upload'&&is_string($brandBefore['mark_value'])){
                $brandValue=$brandBefore['mark_value'];
            }else{
                throw new InvalidArgumentException('Choose a logo image to upload.');
            }
        }else{
            $valid=match($brandType){
                'image'=>SiteBrandRepository::validImageUrl($brandInput),
                default=>SiteBrandRepository::validEmoji($brandInput),
            };
            if($brandInput!==''&&$valid===null)throw new InvalidArgumentException($brandType==='image'?'Only HTTPS logo images are allowed.':'Choose a single emoji or icon.');
            $brandValue=$brandInput===''?null:$valid;
        }
        $storedBackgroundPath=null;
        $createdBackgroundAsset=false;
        try{
            if($backgroundContents!==null&&$backgroundFilename!==null&&$backgroundImage!==null){
                $storedBackgroundPath='site-background/'.$backgroundFilename;
                $backgroundStoragePath=StoragePath::fromString($storedBackgroundPath);
                if(!$this->storage->exists($backgroundStoragePath,\Forwext\Core\Storage\StorageVisibility::Public)){
                    $this->storage->put($backgroundStoragePath,$backgroundContents,\Forwext\Core\Storage\StorageVisibility::Public,$backgroundImage['mime']);
                    $createdBackgroundAsset=true;
                }
            }
            $this->settings->save($url,(int)$visibility,$animate);
            $this->brand->save($brandType,$brandValue);
        }catch(Throwable $exception){
            if($storedLogoPath!==null){try{$this->storage->delete(StoragePath::fromString($storedLogoPath),\Forwext\Core\Storage\StorageVisibility::Public);}catch(Throwable){}}
            if($createdBackgroundAsset&&$storedBackgroundPath!==null){try{$this->storage->delete(StoragePath::fromString($storedBackgroundPath),\Forwext\Core\Storage\StorageVisibility::Public);}catch(Throwable){}}
            throw $exception;
        }
        $oldBackgroundFilename=SiteBackgroundRepository::uploadedImageFilename($backgroundBefore['image_url']);
        if($oldBackgroundFilename!==null&&$backgroundBefore['image_url']!==$url){
            try{$this->storage->delete(StoragePath::fromString('site-background/'.$oldBackgroundFilename),\Forwext\Core\Storage\StorageVisibility::Public);}catch(Throwable){}
        }
        if($brandBefore['mark_type']==='upload'&&$brandBefore['mark_value']!==$brandValue&&is_string($brandBefore['mark_value'])&&($oldFilename=$this->uploadedFilename($brandBefore['mark_value']))!==null){
            try{$this->storage->delete(StoragePath::fromString('site-brand/'.$oldFilename),\Forwext\Core\Storage\StorageVisibility::Public);}catch(Throwable){}
        }
        return Response::redirect($this->basePath->prepend('/admin/appearance/background?saved=1'),303)->withHeader('Cache-Control','no-store');
    }

    private function readBackgroundUpload(UploadedFile $file):string
    {
        if(!$file->isSuccessful()||$file->size<1||$file->size>self::BACKGROUND_MAX_BYTES||!is_uploaded_file($file->temporaryPath)){
            throw new InvalidArgumentException('Arka plan görseli geçersiz veya 12 MB sınırını aşıyor.');
        }
        $contents=@file_get_contents($file->temporaryPath);
        if(!is_string($contents)||strlen($contents)!==$file->size||strlen($contents)>self::BACKGROUND_MAX_BYTES){
            throw new InvalidArgumentException('Arka plan görseli okunamadı.');
        }
        return $contents;
    }

    /** @return array{mime:string,extension:string} */
    private function inspectBackgroundImage(string $contents):array
    {
        $info=@getimagesizefromstring($contents);$mime=is_array($info)?($info['mime']??null):null;
        $extension=match($mime){'image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp',default=>null};
        $pixels=is_array($info)?((int)($info[0]??0)*(int)($info[1]??0)):0;
        if(!is_string($extension)||$pixels<1||$pixels>self::BACKGROUND_MAX_PIXELS){
            throw new InvalidArgumentException('Arka plan görseli JPEG, PNG veya WebP olmalı; çözünürlük 100 MP değerini aşmamalı.');
        }
        return ['mime'=>$mime,'extension'=>$extension];
    }

    private function readLogoUpload(UploadedFile $file):string
    {
        if(!$file->isSuccessful()||$file->size<1||$file->size>self::LOGO_MAX_BYTES||!is_uploaded_file($file->temporaryPath))throw new InvalidArgumentException('Logo upload is invalid or exceeds 2 MB.');
        $contents=@file_get_contents($file->temporaryPath);
        if(!is_string($contents)||strlen($contents)!==$file->size||strlen($contents)>self::LOGO_MAX_BYTES)throw new InvalidArgumentException('Logo upload could not be read.');
        return $contents;
    }

    /** @return array{mime:string,extension:string} */
    private function inspectLogo(string $contents):array
    {
        $info=@getimagesizefromstring($contents);$mime=is_array($info)?($info['mime']??null):null;
        $extension=match($mime){'image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp',default=>null};
        $pixels=is_array($info)?((int)($info[0]??0)*(int)($info[1]??0)):0;
        if(!is_string($extension)||$pixels<1||$pixels>40_000_000)throw new InvalidArgumentException('Logo must be a valid JPEG, PNG or WebP image.');
        return ['mime'=>$mime,'extension'=>$extension];
    }

    private function uploadedFilename(string $url):?string
    {
        if(SiteBrandRepository::validUploadPath($url)!==$url)return null;
        $filename=basename($url);
        return preg_match('/^[a-f0-9]{64}\.(?:jpg|png|webp)$/D',$filename)===1?$filename:null;
    }
}
