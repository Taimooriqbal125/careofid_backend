<?php
declare(strict_types=1);
namespace CareOfID\Http\Controllers;
use CareOfID\Domain\Support\ContactService;use CareOfID\Http\Request;use CareOfID\Http\Response;use CareOfID\Http\Session;use CareOfID\Http\View\PageRenderer;
final class ContactController
{
 public function __construct(private ContactService $service,private Session $session,private PageRenderer $views){}
 public function form(Request $r):Response
 {
  $notice=$this->session->pullFlash('contact_notice');$error=$this->session->pullFlash('contact_error');$message=$notice?'<div class="alert alert-success">'.PageRenderer::escape($notice).'</div>':($error?'<div class="alert alert-error">'.PageRenderer::escape($error).'</div>':'');$csrf=PageRenderer::escape($this->session->token());$options='';foreach(ContactService::categories() as $value=>$label)$options.='<option value="'.PageRenderer::escape($value).'">'.PageRenderer::escape($label).'</option>';
  $content="<section class=\"card auth-card\"><h1>Contact CareOfID</h1><p>Send a general question or service request. Passwords, authenticator codes and identity documents must never be submitted here.</p>{$message}<form method=\"post\" action=\"/contact\"><input type=\"hidden\" name=\"_csrf\" value=\"{$csrf}\"><div class=\"autofill-trap\" aria-hidden=\"true\"><label for=\"contact-website\">Website</label><input id=\"contact-website\" name=\"website\" tabindex=\"-1\" autocomplete=\"off\"></div><div class=\"field\"><label for=\"contact-name\">Your name</label><input id=\"contact-name\" name=\"name\" maxlength=\"150\" autocomplete=\"name\" required></div><div class=\"field\"><label for=\"contact-email\">Reply email</label><input id=\"contact-email\" name=\"email\" type=\"email\" maxlength=\"254\" autocomplete=\"email\" required></div><div class=\"field\"><label for=\"contact-category\">Request type</label><select id=\"contact-category\" name=\"category\" required>{$options}</select></div><div class=\"field\"><label for=\"contact-subject\">Subject</label><input id=\"contact-subject\" name=\"subject\" minlength=\"3\" maxlength=\"150\" required></div><div class=\"field\"><label for=\"contact-message\">Message</label><textarea id=\"contact-message\" name=\"message\" minlength=\"20\" maxlength=\"5000\" required></textarea></div><button>Send message</button></form><p class=\"help\">Trademark or impersonation matters require the information listed in the <a href=\"/rights\">rights-reporting policy</a>. An ordinary contact message does not establish ownership of a COID.</p></section>";return Response::html($this->views->page('Contact CareOfID',$content))->withHeader('Cache-Control','private, no-store');
 }
 public function submit(Request $r):Response
 {
  if(!$this->session->validateToken(is_string($r->form['_csrf']??null)?$r->form['_csrf']:'')){$this->session->flash('contact_error','Your session expired. Please try again.');return Response::redirect('/contact',303);}
  $v=fn(string $key):string=>is_string($r->form[$key]??null)?$r->form[$key]:'';$result=$this->service->submit($v('name'),$v('email'),$v('category'),$v('subject'),$v('message'),$r->clientKey(),$v('website'),$r->clientIp);$this->session->flash($result->successful?'contact_notice':'contact_error',$result->message);return Response::redirect($result->successful?'/':'/contact',303);
 }
}
