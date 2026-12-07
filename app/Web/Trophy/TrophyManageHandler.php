<?php

declare(strict_types=1);

namespace Forwext\App\Web\Trophy;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\App\Web\Audit\HttpAuditRequestId;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Domain\User\UserRepository;
use Forwext\Core\Domain\User\Username;
use Forwext\Core\Http\HttpMethod;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Http\Security\Csrf\CsrfMiddleware;
use Forwext\Core\Http\Upload\UploadedFile;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Trophy\TrophyDefinition;
use Forwext\Core\Trophy\TrophyKind;
use Forwext\Core\Trophy\TrophyRuleType;
use Forwext\Core\Trophy\TrophyService;
use InvalidArgumentException;
use ValueError;

final readonly class TrophyManageHandler implements RequestHandlerInterface
{
    public function __construct(
        private TrophyService $trophies,
        private UserRepository $users,
        private ProfileViewerResolver $viewers,
        private BasePath $basePath,
        private string $projectRoot,
    ){}

    public function handle(Request $request):Response
    {
        $actor=$this->viewers->resolve($request);
        if($actor===null)return Response::text('Authentication required.',401)->withHeader('Cache-Control','no-store');
        try{
            if($request->method()===HttpMethod::Post){
                $selected=$this->mutate($actor,$request);
                $location='/admin/trophies?updated=1'.($selected===null?'':'&id='.rawurlencode($selected->value()));
                return Response::text('',303)->withHeader('Location',$this->basePath->prepend($location))->withHeader('Cache-Control','no-store');
            }
            $token=$request->attribute(CsrfMiddleware::ATTRIBUTE_TOKEN);
            if(!is_string($token)||$token==='')return Response::text('Internal Server Error',500)->withHeader('Cache-Control','no-store');
            $snapshot=$this->trophies->managementSnapshot($actor);
            $selected=null;
            $raw=$request->query()['id']??null;
            if(is_string($raw)&&$raw!==''){
                $selected=$this->trophies->definition($actor,self::id($raw));
                if($selected===null)return Response::text('Not Found',404)->withHeader('Cache-Control','no-store');
            }
            return Response::html(TrophyHtml::manage(
                $snapshot['definitions'],$selected,$snapshot['can_manage'],$snapshot['can_award'],
                $this->basePath,$token,($request->query()['updated']??null)==='1'
            ))->withHeader('Cache-Control','private, no-store')
                ->withHeader('X-Robots-Tag', 'noindex,nofollow');
        }catch(PermissionDeniedException){
            return Response::text('Forbidden',403)->withHeader('Cache-Control','no-store');
        }catch(InvalidArgumentException|ValueError){
            return Response::text('Bad Request',400)->withHeader('Cache-Control','no-store');
        }
    }

    private function mutate(EntityId $actor,Request $request):?EntityId
    {
        $body=$request->parsedBody();
        $action=$body['action']??null;
        if(!is_string($action))throw new InvalidArgumentException('Trophy action is missing.');
        $now=new DateTimeImmutable('now',new DateTimeZone('UTC'));

        if($action==='save'){
            $rawId=self::optional($body,'trophy_id',32);
            $existing=$rawId===null?null:$this->trophies->definition($actor,self::id($rawId));
            if($rawId!==null&&$existing===null)throw new InvalidArgumentException('Trophy definition does not exist.');
            $rule=TrophyRuleType::from(self::required($body,'rule_type',40));
            $threshold=$rule===TrophyRuleType::Manual?null:self::integer($body,'threshold',1,1_000_000_000,null);
            $uploads=$request->uploads();
            $iconUpload=$uploads['icon_image']??null;
            $bannerUpload=$uploads['banner_image']??null;
            if($iconUpload!==null&&!$iconUpload instanceof UploadedFile)throw new InvalidArgumentException('Trophy icon upload is malformed.');
            if($bannerUpload!==null&&!$bannerUpload instanceof UploadedFile)throw new InvalidArgumentException('Trophy banner upload is malformed.');
            $storedPaths=[];
            try{
                $iconPath=$iconUpload instanceof UploadedFile&&$iconUpload->error!==UPLOAD_ERR_NO_FILE
                    ?($storedPaths[]=$this->storeImage($iconUpload,'icon'))
                    :(self::checked($body,'clear_icon')?null:(self::optional($body,'icon_path',512)??$existing?->iconPath));
                $bannerPath=$bannerUpload instanceof UploadedFile&&$bannerUpload->error!==UPLOAD_ERR_NO_FILE
                    ?($storedPaths[]=$this->storeImage($bannerUpload,'banner'))
                    :(self::checked($body,'clear_banner')?null:(self::optional($body,'banner_path',512)??$existing?->bannerPath));
                $definition=new TrophyDefinition(
                    $existing?->trophyId??TrophyDefinition::generateId(),
                    strtolower(self::required($body,'key',64)),self::required($body,'name',120),
                    self::optional($body,'description',2000)??'',TrophyKind::from(self::required($body,'kind',16)),
                    self::checked($body,'active'),self::integer($body,'priority',0,65535,100),
                    $iconPath,$bannerPath,$rule,$threshold,$existing?->createdAt??$now,$now
                );
                $this->trophies->saveDefinition($actor,$definition,$now,HttpAuditRequestId::fromRequest($request));
            }catch(\Throwable $exception){
                foreach($storedPaths as $storedPath){
                    @unlink(rtrim($this->projectRoot,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'public'
                        .str_replace('/',DIRECTORY_SEPARATOR,$storedPath));
                }
                throw $exception;
            }
            return $definition->trophyId;
        }

        $user=$this->users->findByUsername(Username::fromString(self::required($body,'username',64)));
        if($user===null)throw new InvalidArgumentException('Target user was not found.');

        if($action==='evaluate'){
            $this->trophies->evaluateUserForActor($actor,$user->id(),$now,HttpAuditRequestId::fromRequest($request));
            return null;
        }

        $trophyId=self::id(self::required($body,'trophy_id',32));
        if($action==='award'){
            $this->trophies->awardManual(
                $actor,$trophyId,$user->id(),self::optional($body,'reason',500)??'',
                $now,HttpAuditRequestId::fromRequest($request)
            );
            return $trophyId;
        }
        if($action==='revoke'){
            $this->trophies->revoke(
                $actor,$trophyId,$user->id(),self::required($body,'reason',500),
                $now,HttpAuditRequestId::fromRequest($request)
            );
            return $trophyId;
        }
        throw new InvalidArgumentException('Unknown trophy action.');
    }

    private function storeImage(UploadedFile $upload,string $kind):string
    {
        $maxBytes=$kind==='icon'?1_048_576:3_145_728;
        if(!$upload->isSuccessful()||$upload->size<1||$upload->size>$maxBytes||!is_uploaded_file($upload->temporaryPath)){
            throw new InvalidArgumentException('Trophy '.$kind.' image upload is invalid or too large.');
        }
        $bytes=@file_get_contents($upload->temporaryPath);
        if(!is_string($bytes)||strlen($bytes)!==$upload->size)throw new InvalidArgumentException('Trophy image could not be read.');
        $image=@getimagesizefromstring($bytes);
        $maxWidth=$kind==='icon'?1024:2400;
        $maxHeight=$kind==='icon'?1024:1200;
        if(!is_array($image)||!isset($image['mime'],$image[0],$image[1])
            ||$image[0]<1||$image[1]<1||$image[0]>$maxWidth||$image[1]>$maxHeight){
            throw new InvalidArgumentException('Trophy '.$kind.' image dimensions are outside the supported limit.');
        }
        $extension=match($image['mime']){
            'image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp',
            default=>throw new InvalidArgumentException('Trophy images must be PNG, JPEG, or WebP.'),
        };
        $directory=rtrim($this->projectRoot,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'public'
            .DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.'trophies';
        $uploadsRoot=dirname($directory);
        if(is_link($uploadsRoot)||is_link($directory))throw new InvalidArgumentException('Trophy upload directory may not be a symbolic link.');
        if(!is_dir($directory)&&!@mkdir($directory,0750,true)&&!is_dir($directory))throw new InvalidArgumentException('Trophy upload directory is unavailable.');
        if(!is_writable($directory))throw new InvalidArgumentException('Trophy upload directory is not writable.');
        $filename=bin2hex(random_bytes(16)).'.'.$extension;
        $target=$directory.DIRECTORY_SEPARATOR.$filename;
        if(!is_uploaded_file($upload->temporaryPath)||!@move_uploaded_file($upload->temporaryPath,$target)){
            throw new InvalidArgumentException('Trophy image could not be stored.');
        }
        return '/uploads/trophies/'.$filename;
    }

    private static function id(mixed $value):EntityId
    {
        if(!is_string($value)||preg_match('/^[a-f0-9]{32}$/D',$value)!==1)throw new InvalidArgumentException('Trophy id is invalid.');
        return EntityId::fromString($value);
    }
    /** @param array<string,mixed> $body */
    private static function required(array $body,string $key,int $max):string
    {
        $v=$body[$key]??null;
        if(!is_string($v)||trim($v)===''||strlen(trim($v))>$max)throw new InvalidArgumentException('Trophy field is invalid: '.$key);
        return trim($v);
    }
    /** @param array<string,mixed> $body */
    private static function optional(array $body,string $key,int $max):?string
    {
        $v=$body[$key]??null;
        if($v===null||$v==='')return null;
        if(!is_string($v)||strlen($v)>$max)throw new InvalidArgumentException('Trophy optional field is invalid: '.$key);
        $v=trim($v);return $v===''?null:$v;
    }
    /** @param array<string,mixed> $body */
    private static function integer(array $body,string $key,int $min,int $max,?int $default):?int
    {
        if(!array_key_exists($key,$body)||$body[$key]==='')return $default;
        $v=filter_var($body[$key],FILTER_VALIDATE_INT);
        if(!is_int($v)||$v<$min||$v>$max)throw new InvalidArgumentException('Trophy integer field is invalid: '.$key);
        return $v;
    }
    /** @param array<string,mixed> $body */
    private static function checked(array $body,string $key):bool
    {
        return ($body[$key]??null)==='1'||($body[$key]??null)===1||($body[$key]??null)===true;
    }
}
