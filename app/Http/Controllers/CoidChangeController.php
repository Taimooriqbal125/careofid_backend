<?php
declare(strict_types=1);
namespace CareOfID\Http\Controllers;
use CareOfID\Domain\Identity\CoidChangeService;
use CareOfID\Http\AuthenticatedUser;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;
use CareOfID\Http\View\PageRenderer;
final class CoidChangeController
{
 public function __construct(private AuthenticatedUser $auth,private CoidChangeService $service,private Session $session,private PageRenderer $views){}
 public function form(Request $request):Response
 {
  $userId=$this->auth->id();if($userId===null)return Response::redirect('/login');$pending=$this->service->pendingForUser($userId);$message=$this->session->pullFlash('message');$error=$this->session->pullFlash('error');$notice=$message?'<div class="alert alert-success">'.PageRenderer::escape($message).'</div>':($error?'<div class="alert alert-error">'.PageRenderer::escape($error).'</div>':'');
  if($pending){$body='<div class="alert"><strong>Pending request:</strong> '.PageRenderer::escape($pending['requested_coid']).'<br><strong>Submitted:</strong> '.PageRenderer::escape($pending['submitted_at']).' UTC<br>'.PageRenderer::escape($pending['reason']).'</div>';}else{$csrf=PageRenderer::escape($this->session->token());$body='<form method="post" action="/coid/change"><input type="hidden" name="_csrf" value="'.$csrf.'"><div class="field"><label>Requested new COID<input name="coid" maxlength="32" required></label></div><div class="field"><label>Reason for change<textarea name="reason" minlength="10" maxlength="1000" required></textarea></label></div><button>Submit request</button></form>';}
  $history='';foreach($this->service->historyForUser($userId) as $item){$decision=$item['processed_at']?'<br><strong>Decided:</strong> '.PageRenderer::escape($item['processed_at']).' UTC':'';$decisionReason=$item['decision_reason']?'<br><strong>Decision reason:</strong> '.PageRenderer::escape($item['decision_reason']):'';$history.='<li><strong>'.PageRenderer::escape($item['requested_coid']).' · '.PageRenderer::escape($item['status']).'</strong><br>Submitted '.PageRenderer::escape($item['submitted_at']).' UTC'.$decision.$decisionReason.'</li>';}if($history!=='')$body.='<h2>Request history</h2><ul class="admin-history">'.$history.'</ul>';
  $content='<section class="card auth-card"><nav class="page-actions"><a href="/dashboard">← Dashboard</a></nav><h1>Request a COID change</h1><p>The requested COID must be available and an administrator must approve the change.</p>'.$notice.$body.'</section>';return Response::html($this->views->page('Request COID change',$content))->withHeader('Cache-Control','no-store');
 }
 public function submit(Request $request):Response{$userId=$this->auth->id();if($userId===null)return Response::redirect('/login');if(!$this->session->validateToken((string)($request->form['_csrf']??'')))return Response::redirect('/coid/change',303);$result=$this->service->submit($userId,(string)($request->form['coid']??''),(string)($request->form['reason']??''),$request->correlationId,$request->clientIp,$request->userAgent);$this->session->flash($result->successful?'message':'error',$result->message);return Response::redirect('/coid/change',303);}
}
