<?php
declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Admin\AdminLoginService;
use CareOfID\Domain\Admin\DestinationLimitService;
use CareOfID\Domain\Provider\DestinationLimitRepository;
use CareOfID\Http\AuthenticatedAdmin;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;
use CareOfID\Http\View\PageRenderer;

final class AdminDestinationLimitController
{
    public function __construct(private AuthenticatedAdmin $auth,private AdminLoginService $login,private DestinationLimitRepository $limits,private DestinationLimitService $service,private Session $session,private PageRenderer $views){}

    public function form(Request $request): Response
    {
        if(($identity=$this->superadmin())===null)return $this->denied();
        $limit=$this->limits->globalFreeLimit();$csrf=PageRenderer::escape($this->session->token());$notice=$this->notices();$history=$this->history();
        $content="<section class=\"card auth-card\"><nav class=\"page-actions\"><a href=\"/admin\">← Administrator dashboard</a></nav><h1>Free destination limit</h1><p>This free-plan default applies immediately to every free COID that does not have a COID-specific limit. The paid-plan limit remains separate.</p>{$notice}<form method=\"post\" action=\"/admin/settings/destination-limit\" autocomplete=\"off\"><input type=\"hidden\" name=\"_csrf\" value=\"{$csrf}\"><div class=\"field\"><label for=\"limit\">Maximum free handles and websites</label><input id=\"limit\" name=\"limit\" type=\"number\" min=\"1\" max=\"100\" value=\"{$limit}\" required></div><div class=\"field\"><label for=\"reason\">Reason for change</label><textarea id=\"reason\" name=\"reason\" minlength=\"10\" maxlength=\"1000\" required></textarea></div><div class=\"field\"><label for=\"password\">Confirm administrator password</label><input id=\"password\" name=\"password\" type=\"password\" autocomplete=\"off\" required></div><button>Save free limit</button></form><hr><h2>Free-limit change history</h2>{$history}</section>";
        return Response::html($this->views->page('Free destination limit',$content))->withHeader('Cache-Control','no-store');
    }

    public function updateGlobal(Request $request): Response
    {
        $identity=$this->superadmin();if($identity===null)return $this->denied();
        if(!$this->session->validateToken((string)($request->form['_csrf']??'')))return Response::redirect('/admin/settings/destination-limit',303);
        if(!$this->login->confirm($identity['id'],(string)($request->form['password']??''))){$this->session->flash('admin_error','Password confirmation failed.');return Response::redirect('/admin/settings/destination-limit',303);}
        $result=$this->service->updateGlobal($identity['id'],(int)($request->form['limit']??0),(string)($request->form['reason']??''),$request->correlationId,$request->clientIp,$request->userAgent);
        $this->session->flash($result->successful?'admin_message':'admin_error',$result->message);return Response::redirect('/admin/settings/destination-limit',303);
    }

    public function updateCoid(Request $request): Response
    {
        $identity=$this->superadmin();if($identity===null)return $this->denied();$id=filter_var($request->form['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($id===false)return Response::redirect('/admin/coids',303);
        if(!$this->session->validateToken((string)($request->form['_csrf']??'')))return Response::redirect('/admin/coids/edit?id='.$id,303);
        if(!$this->login->confirm($identity['id'],(string)($request->form['password']??''))){$this->session->flash('admin_error','Password confirmation failed.');return Response::redirect('/admin/coids/edit?id='.$id,303);}
        $useDefault=isset($request->form['use_default']);$limit=$useDefault?null:(int)($request->form['limit']??0);
        $result=$this->service->updateCoid($identity['id'],(int)$id,$limit,(string)($request->form['reason']??''),$request->correlationId,$request->clientIp,$request->userAgent);
        $this->session->flash($result->successful?'admin_message':'admin_error',$result->message);return Response::redirect('/admin/coids/edit?id='.$id,303);
    }

    private function superadmin():?array{$identity=$this->auth->identity();return $identity!==null&&$identity['role']==='superadmin'?$identity:null;}
    private function denied():Response{return Response::html('Forbidden',403)->withHeader('Cache-Control','no-store');}
    private function notices():string{$message=$this->session->pullFlash('admin_message');$error=$this->session->pullFlash('admin_error');return $message?'<div class="alert alert-success">'.PageRenderer::escape($message).'</div>':($error?'<div class="alert alert-error">'.PageRenderer::escape($error).'</div>':'');}
    private function history():string{$items='';foreach($this->limits->globalHistory() as $event){$detail=json_decode((string)$event['detail'],true);$old=is_array($detail)?($detail['old_limit']??'?'):'?';$new=is_array($detail)?($detail['new_limit']??'?'):'?';$reason=is_array($detail)?(string)($detail['reason']??''):'';$items.='<li><strong>'.PageRenderer::escape((string)$old).' → '.PageRenderer::escape((string)$new).'</strong> · '.PageRenderer::escape((string)($event['administrator_email']??'Administrator')).' · '.PageRenderer::escape((string)$event['occurred_at']).'<br>'.PageRenderer::escape($reason).'</li>';}return $items===''?'<p>No limit changes recorded.</p>':'<ol class="admin-history">'.$items.'</ol>';}
}
