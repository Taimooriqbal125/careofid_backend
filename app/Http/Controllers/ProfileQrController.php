<?php
declare(strict_types=1);
namespace CareOfID\Http\Controllers;
use CareOfID\Domain\Identity\CoidValidator; use CareOfID\Domain\Identity\ProfileQrCode; use CareOfID\Domain\Identity\PublicProfileRepository; use CareOfID\Http\NotFoundResponse; use CareOfID\Http\Request; use CareOfID\Http\Response; use CareOfID\Infrastructure\Analytics\QrDownloadRecorder; use CareOfID\Support\Clock; use InvalidArgumentException;
final class ProfileQrController
{
    public function __construct(private CoidValidator $validator,private PublicProfileRepository $profiles,private ProfileQrCode $qr,private QrDownloadRecorder $analytics,private Clock $clock,private string $appUrl){}
    public function __invoke(Request $request):Response
    {
        try{$coid=$this->validator->validate($request->routeParams['coid']??'');}catch(InvalidArgumentException){return $this->notFound();}
        $profile=$this->profiles->findVisible($coid->canonical);
        if($profile===null&&strtolower($coid->canonical)==='careofid'){
            $svg=$this->qr->svg('https://careofid.com/CareOfID','CareOfID');
            $response=new Response($svg,200,['Content-Type'=>'image/svg+xml; charset=utf-8','Cache-Control'=>'public, max-age=3600','X-Content-Type-Options'=>'nosniff']);
            if(($request->query['download']??null)==='1')$response=$response->withHeader('Content-Disposition','attachment; filename="careofid-careofid-qr.svg"');
            return $response;
        }
        if($profile===null)return $this->notFound();
        $url=rtrim($this->appUrl,'/').'/'.rawurlencode($profile->coid);$svg=$this->qr->svg($url,$profile->coid);
        $response=new Response($svg,200,['Content-Type'=>'image/svg+xml; charset=utf-8','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
        if(($request->query['download']??null)==='1'){$this->analytics->record($profile->coidId,$request->clientIp,$request->userAgent,$this->clock->now());$response=$response->withHeader('Content-Disposition','attachment; filename="'.strtolower($profile->coid).'-careofid-qr.svg"');}
        return $response;
    }
    private function notFound():Response{return NotFoundResponse::page();}
}
