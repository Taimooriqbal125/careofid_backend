<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Admin\AdminLoginService;
use CareOfID\Domain\Payment\RefundReviewService;
use CareOfID\Domain\Payment\RefundContext;
use CareOfID\Http\AuthenticatedAdmin;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;
use CareOfID\Http\View\PageRenderer;
use PDO;

final class AdminRefundController
{
    public function __construct(private AuthenticatedAdmin $auth,private AdminLoginService $login,private PDO $db,private RefundReviewService $service,private Session $session,private PageRenderer $views,private ?RefundContext $stripe=null) {}

    public function index(Request $request):Response
    {
        if(($identity=$this->superadmin())===null)return $this->denied();$csrf=PageRenderer::escape($this->session->token());$notice=$this->notices();
        $rows=$this->db->query("SELECT r.id,r.status,r.reason,r.requested_at,r.decided_at,r.decision_reason,r.external_refund_id,u.email_normalized,c.coid,e.stripe_subscription_id FROM payment_refund_requests r JOIN users u ON u.id=r.user_id LEFT JOIN coids c ON c.user_id=u.id JOIN entitlements e ON e.id=r.entitlement_id ORDER BY (r.status='pending') DESC,r.requested_at DESC LIMIT 100")->fetchAll();
        $items='';foreach($rows as $row){$id=(int)$row['id'];$status=PageRenderer::escape((string)$row['status']);$identityText=PageRenderer::escape((string)($row['coid']??$row['email_normalized']??'User'));$email=PageRenderer::escape((string)($row['email_normalized']??''));$reason=PageRenderer::escape((string)$row['reason']);$subscriptionId=(string)($row['stripe_subscription_id']??'');$subscription=PageRenderer::escape($subscriptionId);$payment='';if($row['status']==='pending'&&$this->stripe!==null){$context=$this->stripe->lookup($subscriptionId);if(isset($context['error'])){$payment='<div class="alert alert-error"><strong>Stripe verification required:</strong> '.PageRenderer::escape($context['error']).'</div>';}else{$amount=$context['amount_paid']===null?'Unavailable':PageRenderer::escape(($context['currency']??'').' '.number_format(((int)$context['amount_paid'])/100,2));$refunded=PageRenderer::escape(($context['currency']??'').' '.number_format(((int)($context['amount_refunded']??0))/100,2));$payment='<dl class="profile-details"><dt>Customer email</dt><dd>'.$email.'</dd><dt>Original amount paid</dt><dd>'.$amount.'</dd><dt>Already refunded</dt><dd>'.$refunded.'</dd><dt>Invoice</dt><dd>'.PageRenderer::escape((string)($context['invoice_id']??'Unavailable')).'</dd><dt>Payment Intent</dt><dd>'.PageRenderer::escape((string)($context['payment_intent_id']??'Unavailable')).'</dd><dt>Charge</dt><dd>'.PageRenderer::escape((string)($context['charge_id']??'Unavailable')).'</dd><dt>Paid at</dt><dd>'.PageRenderer::escape((string)($context['paid_at']??'Unavailable')).' UTC</dd></dl>';}}$decision='';
            if($row['status']==='pending'){$decision="<form method=\"post\" action=\"/admin/refunds/decision\" autocomplete=\"off\"><input type=\"hidden\" name=\"_csrf\" value=\"{$csrf}\"><input type=\"hidden\" name=\"id\" value=\"{$id}\"><div class=\"field\"><label>Decision</label><select name=\"decision\"><option value=\"rejected\">Reject request</option><option value=\"approved\">Approve after Stripe refund</option></select></div><div class=\"field\"><label>Stripe refund ID (required for approval)</label><input name=\"external_refund_id\" placeholder=\"re_...\" autocomplete=\"off\"></div><div class=\"field\"><label>Decision reason</label><textarea name=\"reason\" minlength=\"10\" maxlength=\"1000\" required></textarea></div><div class=\"field\"><label>Confirm administrator password</label><input type=\"password\" name=\"password\" autocomplete=\"off\" required></div><button>Record decision</button></form>";}else{$decision='<p><strong>Decision:</strong> '.PageRenderer::escape((string)($row['decision_reason']??'')).($row['external_refund_id']?'<br><strong>Stripe refund:</strong> '.PageRenderer::escape((string)$row['external_refund_id']):'').'</p>';}
            $items.="<article class=\"admin-list-item\"><h2>{$identityText} · {$status}</h2><p><strong>Request:</strong> {$reason}<br><strong>Subscription:</strong> {$subscription}<br><strong>Requested:</strong> ".PageRenderer::escape((string)$row['requested_at'])." UTC</p>{$payment}{$decision}</article>";}
        if($items==='')$items='<p>No refund requests.</p>';
        $content="<section class=\"card\"><nav class=\"page-actions\"><a href=\"/admin\">← Administrator dashboard</a></nav><h1>Refund requests</h1><p>Verify the amount, invoice, Payment Intent or Charge shown below against Stripe. Issue an approved refund in Stripe first, then paste its <code>re_</code> ID here so the decision and entitlement change are auditable.</p>{$notice}{$items}</section>";
        return Response::html($this->views->page('Refund requests',$content))->withHeader('Cache-Control','no-store');
    }

    public function decide(Request $request):Response
    {
        $identity=$this->superadmin();if($identity===null)return $this->denied();if(!$this->session->validateToken((string)($request->form['_csrf']??'')))return Response::redirect('/admin/refunds',303);
        if(!$this->login->confirm($identity['id'],(string)($request->form['password']??''))){$this->session->flash('admin_error','Password confirmation failed.');return Response::redirect('/admin/refunds',303);}
        $id=filter_var($request->form['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($id===false)return Response::redirect('/admin/refunds',303);
        $result=$this->service->decide($identity['id'],(int)$id,(string)($request->form['decision']??''),(string)($request->form['reason']??''),(string)($request->form['external_refund_id']??''),$request->correlationId,$request->clientIp,$request->userAgent);
        $this->session->flash($result->successful?'admin_message':'admin_error',$result->message);return Response::redirect('/admin/refunds',303);
    }

    private function superadmin():?array{$identity=$this->auth->identity();return $identity!==null&&$identity['role']==='superadmin'?$identity:null;}
    private function denied():Response{return Response::html('Forbidden',403)->withHeader('Cache-Control','no-store');}
    private function notices():string{$message=$this->session->pullFlash('admin_message');$error=$this->session->pullFlash('admin_error');return $message?'<div class="alert alert-success">'.PageRenderer::escape($message).'</div>':($error?'<div class="alert alert-error">'.PageRenderer::escape($error).'</div>':'');}
}
