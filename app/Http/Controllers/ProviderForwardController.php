<?php
declare(strict_types=1);
namespace CareOfID\Http\Controllers;
use CareOfID\Domain\Identity\CoidValidator; use CareOfID\Domain\Provider\ProviderDestination; use CareOfID\Domain\Provider\ProviderRepository; use CareOfID\Http\NotFoundResponse; use CareOfID\Http\Request; use CareOfID\Http\Response; use CareOfID\Infrastructure\Analytics\ProviderForwardRecorder; use CareOfID\Support\Clock; use InvalidArgumentException;
final class ProviderForwardController
{
 public function __construct(private CoidValidator $coids,private ProviderRepository $providers,private ProviderDestination $destinations,private ProviderForwardRecorder $analytics,private Clock $clock){}
 public function __invoke(Request $r):Response{try{$coid=$this->coids->validate($r->routeParams['coid']??'');$slug=strtolower($r->routeParams['provider']??'');if(!preg_match('/^[a-z][a-z0-9-]{1,63}$/',$slug))throw new InvalidArgumentException();$row=$this->providers->publicHandle($coid->canonical,$slug);if($row===null)throw new InvalidArgumentException();$url=$this->destinations->build($row['url_template'],$row['handle_value']);$this->analytics->record((int)$row['coid_id'],(int)$row['provider_id'],$r->clientIp,$r->userAgent,$this->clock->now());return Response::externalRedirect($url);}catch(InvalidArgumentException){return NotFoundResponse::page();}}
}
