<?php
declare(strict_types=1);
namespace CareOfID\Http\Controllers;
use CareOfID\Domain\Account\AccountDeletionService;use CareOfID\Http\AuthenticatedUser;use CareOfID\Http\Request;use CareOfID\Http\Response;use CareOfID\Http\Session;use CareOfID\Http\View\PageRenderer;
final class AccountDeletionController
{
 public function __construct(private AuthenticatedUser $auth,private AccountDeletionService $service,private Session $session,private PageRenderer $views){}
 public function form(Request $r):Response
 {
  if($this->auth->id()===null)return Response::redirect('/login');$error=$this->session->pullFlash('deletion_error');$notice=$error?'<div class="alert alert-error">'.PageRenderer::escape($error).'</div>':'';$csrf=PageRenderer::escape($this->session->token());$content=<<<HTML
<section class="card auth-card danger-zone"><nav class="page-actions"><a href="/dashboard">← Back to dashboard</a></nav><h1>Delete your CareOfID account</h1>{$notice}<div class="alert alert-error"><strong>This action is permanent.</strong> Your login, private profile information, stored picture, public destinations and public COID Profile will be removed. Your former COID may not become available again where a claim, dispute or legal record must be preserved.</div><p>Limited de-identified audit, fraud-prevention, dispute, transaction, legal-compliance and backup records may be retained as described in the <a href="/privacy">Privacy Policy</a>.</p><form method="post" action="/account/delete"><input type="hidden" name="_csrf" value="{$csrf}"><div class="field"><label for="delete-password">Current password</label><input id="delete-password" name="password" type="password" autocomplete="current-password" required></div><div class="field"><label for="delete-confirmation">Type DELETE to confirm</label><input id="delete-confirmation" name="confirmation" autocomplete="off" pattern="DELETE" required></div><button class="button-danger" type="submit">Permanently delete account</button></form></section>
HTML;return Response::html($this->views->page('Delete account',$content))->withHeader('Cache-Control','private, no-store');
 }
 public function submit(Request $r):Response
 {
  $uid=$this->auth->id();if($uid===null)return Response::redirect('/login');if(!$this->session->validateToken(is_string($r->form['_csrf']??null)?$r->form['_csrf']:'')){$this->session->flash('deletion_error','Your session expired. The account was not deleted.');return Response::redirect('/account/delete',303);}$result=$this->service->delete($uid,(string)($r->form['password']??''),(string)($r->form['confirmation']??''),$r->correlationId,$r->clientIp,$r->userAgent);if(!$result->successful){$this->session->flash('deletion_error',$result->message);return Response::redirect('/account/delete',303);}$this->session->logout();return Response::redirect('/?account=deleted',303);
 }
}
