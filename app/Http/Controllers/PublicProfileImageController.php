<?php
declare(strict_types=1);
namespace CareOfID\Http\Controllers;
use CareOfID\Domain\Identity\CoidValidator;use CareOfID\Domain\Identity\PublicProfileRepository;use CareOfID\Http\NotFoundResponse;use CareOfID\Http\Request;use CareOfID\Http\Response;use CareOfID\Infrastructure\Storage\ProfileImageStorage;use InvalidArgumentException;
final class PublicProfileImageController
{
 public function __construct(private CoidValidator $validator,private PublicProfileRepository $profiles,private ProfileImageStorage $images){}
 public function __invoke(Request $r):Response{try{$coid=$this->validator->validate($r->routeParams['coid']??'');}catch(InvalidArgumentException){return $this->notFound();}$name=$this->profiles->findVisibleImage($coid->canonical);if($name===null||($path=$this->images->path($name))===null)return $this->notFound();$mime=['jpg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'][pathinfo($path,PATHINFO_EXTENSION)]??'application/octet-stream';$body=file_get_contents($path);if($body===false)return $this->notFound();return new Response($body,200,['Content-Type'=>$mime,'Content-Length'=>(string)strlen($body),'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);}
 private function notFound():Response{return NotFoundResponse::page();}
}
