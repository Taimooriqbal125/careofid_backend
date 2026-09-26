<?php
declare(strict_types=1);
namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Identity\CoidRepository;
use CareOfID\Domain\Provider\DestinationLimitRepository;
use CareOfID\Domain\Provider\HandleService;
use CareOfID\Domain\Provider\ProviderRepository;
use CareOfID\Http\AuthenticatedUser;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;
use CareOfID\Http\View\PageRenderer;

final class HandlesController
{
    public function __construct(private AuthenticatedUser $auth, private CoidRepository $coids, private ProviderRepository $providers, private HandleService $service, private Session $session, private PageRenderer $views, private DestinationLimitRepository $limits) {}

    public function form(Request $request): Response
    {
        $userId=$this->auth->id(); if($userId===null)return Response::redirect('/login');
        $coid=$this->coids->findByUser($userId); if($coid===null)return Response::redirect('/coid/create');
        $values=$this->providers->handles((int)$coid['id']);$policy=$this->limits->effectiveForUser($userId,(int)$coid['id']);
        $limitText=$policy['limit']===null?'unlimited destinations':$policy['limit'].' destinations';
        $rows='';foreach($this->providers->active() as $provider){$id=(int)$provider['id'];$name=PageRenderer::escape($provider['display_name']);$value=PageRenderer::escape((string)($values[$id]??''));$isUrl=($provider['input_kind']??'handle')==='url';$isLinkedIn=($provider['slug']??'')==='linkedin';$type=$isUrl?'url':'text';$max=$isUrl?500:($isLinkedIn?108:100);$placeholder=$isUrl?' placeholder="https://example.com/complete-address"':($isLinkedIn?' placeholder="in/username or company/company-name"':'');$help=$isLinkedIn?'<p class="help">Use <code>in/username</code> for a personal profile or <code>company/company-name</code> for a company page.</p>':'';$rows.="<div class=\"field\"><label for=\"provider-{$id}\">{$name}</label><input type=\"{$type}\" id=\"provider-{$id}\" name=\"handles[{$id}]\" value=\"{$value}\" maxlength=\"{$max}\" autocomplete=\"off\"{$placeholder}>{$help}</div>";}
        $message=$this->session->pullFlash('handles_message');$error=$this->session->pullFlash('handles_error');$upgrade=$error&&str_contains($error,'upgrade options')?'<p><a href="/shopping">View upgrade options</a></p>':'';$notice=$message?'<div class="alert alert-success">'.PageRenderer::escape($message).'</div>':($error?'<div class="alert alert-error">'.PageRenderer::escape($error).$upgrade.'</div>':'');
        $csrf=PageRenderer::escape($this->session->token());$profile='/'.rawurlencode($coid['coid']);$content="<section class=\"card auth-card\"><nav class=\"page-actions\" aria-label=\"Account navigation\"><a href=\"/dashboard\">← Back to dashboard</a><a href=\"{$profile}\">View COID Profile</a></nav><h1>Profile destinations</h1><p class=\"help\">Your current COID limit is {$limitText}. Social handles and up to three complete HTTPS website addresses all count toward this limit.</p>{$notice}<form method=\"post\" action=\"/handles\"><input type=\"hidden\" name=\"_csrf\" value=\"{$csrf}\">{$rows}<button>Save destinations</button></form><p><a href=\"/dashboard\">Back to dashboard</a></p></section>";
        return Response::html($this->views->page('Profile destinations',$content));
    }

    public function submit(Request $request): Response
    {
        $userId=$this->auth->id();if($userId===null)return Response::redirect('/login');
        if(!$this->session->validateToken(is_string($request->form['_csrf']??null)?$request->form['_csrf']:'')){$this->session->flash('handles_error','Your session expired. Please try again.');return Response::redirect('/handles',303);}
        $handles=is_array($request->form['handles']??null)?$request->form['handles']:[];$result=$this->service->reconcile($userId,$handles,$request->correlationId,$request->clientIp,$request->userAgent);
        if($result->successful){$this->session->flash('message',$result->message);return Response::redirect('/dashboard',303);}
        $this->session->flash('handles_error',$result->message);return Response::redirect('/handles',303);
    }
}
