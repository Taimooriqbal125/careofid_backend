<?php
declare(strict_types=1);
namespace CareOfID\Http\Controllers;
use CareOfID\Domain\Admin\AdminLoginService;
use CareOfID\Http\AuthenticatedAdmin;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;
use CareOfID\Http\View\PageRenderer;
final class AdminLoginController
{
 public function __construct(private AdminLoginService $login,private AuthenticatedAdmin $auth,private Session $session,private PageRenderer $views){}
 public function form(Request $r):Response{if($this->auth->identity()!==null)return Response::redirect('/admin');$error=$this->session->pullFlash('admin_error');$notice=$error?'<div class="alert alert-error">'.PageRenderer::escape($error).'</div>':'';$csrf=PageRenderer::escape($this->session->token());$content="<section class=\"card auth-card\"><h1>Administrator sign in</h1>{$notice}<form method=\"post\" action=\"/admin/login\"><input type=\"hidden\" name=\"_csrf\" value=\"{$csrf}\"><div class=\"field\"><label for=\"admin-email\">Email address</label><input id=\"admin-email\" name=\"email\" type=\"email\" autocomplete=\"username\" required></div><div class=\"field\"><label for=\"admin-password\">Password</label><input id=\"admin-password\" name=\"password\" type=\"password\" autocomplete=\"current-password\" required></div><button>Sign in</button></form><p><a href=\"/admin/forgot-password\">Forgot administrator password?</a></p></section>";return Response::html($this->views->page('Administrator sign in',$content))->withHeader('Cache-Control','no-store');}
 public function submit(Request $r):Response{if(!$this->session->validateToken(is_string($r->form['_csrf']??null)?$r->form['_csrf']:'')){return Response::redirect('/admin/login',303);}$result=$this->login->login((string)($r->form['email']??''),(string)($r->form['password']??''),$r->clientIp??'unknown',$this->session);if(!$result->successful){$this->session->flash('admin_error',$result->message);return Response::redirect('/admin/login',303);}return Response::redirect($result->message==='mfa_setup'?'/admin/mfa/setup':'/admin/mfa/challenge',303);}
}
