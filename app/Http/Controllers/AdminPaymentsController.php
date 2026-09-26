<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Payment\PaymentStatusRepository;
use CareOfID\Http\AuthenticatedAdmin;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\View\PageRenderer;

final class AdminPaymentsController
{
    public function __construct(private AuthenticatedAdmin $auth,private PaymentStatusRepository $payments,private PageRenderer $views) {}
    public function index(Request $request):Response
    {
        if(($identity=$this->auth->identity())===null)return Response::redirect('/admin/login');if($identity['role']!=='superadmin')return Response::html('Forbidden',403)->withHeader('Cache-Control','no-store');
        $q=trim((string)($request->query['q']??''));$status=(string)($request->query['status']??'all');$page=max(1,(int)($request->query['page']??1));$data=$this->payments->search($q,$status,$page);$items='';
        foreach($data['results'] as $row){$name=PageRenderer::escape((string)($row['coid']??$row['email_normalized']??'Unassigned'));$email=PageRenderer::escape((string)($row['email_normalized']??''));$state=PageRenderer::escape((string)$row['status']);$refund=$row['refund_status']?' · refund '.PageRenderer::escape((string)$row['refund_status']):'';$renewal=(bool)$row['cancel_at_period_end']?' · renewal cancelled':'';$subscription=PageRenderer::escape((string)($row['stripe_subscription_id']??''));$items.="<li class=\"result-card\"><strong>{$name}</strong><span>{$email} · {$state}{$renewal}{$refund}<br><small>{$subscription}</small></span></li>";}if($items==='')$items='<li>No matching paid subscriptions.</li>';
        $statuses='';foreach(['all'=>'Any status','active'=>'Active','past_due'=>'Past due','cancelled'=>'Cancelled','refunded'=>'Refunded','expired'=>'Expired'] as $value=>$label)$statuses.='<option value="'.$value.'"'.($status===$value?' selected':'').'>'.$label.'</option>';
        $pages=max(1,(int)ceil($data['total']/$data['per_page']));$prev=$page>1?'<a href="?'.PageRenderer::escape(http_build_query(['q'=>$q,'status'=>$status,'page'=>$page-1])).'">← Previous</a>':'<span></span>';$next=$page<$pages?'<a href="?'.PageRenderer::escape(http_build_query(['q'=>$q,'status'=>$status,'page'=>$page+1])).'">Next →</a>':'<span></span>';
        $content='<section class="card"><nav class="page-actions"><a href="/admin">← Administrator dashboard</a><a href="/admin/refunds">Refund requests</a></nav><h1>Payments and subscriptions</h1><p class="alert"><strong>Read-only operational view.</strong> Financial changes remain in Stripe and the reviewed refund workflow.</p><form class="search-form" method="get"><label for="q">COID, email, Stripe customer, or subscription</label><input id="q" name="q" value="'.PageRenderer::escape($q).'"><label for="status">Status</label><select id="status" name="status">'.$statuses.'</select><button>Filter</button></form><ul class="search-results">'.$items.'</ul><nav class="pagination">'.$prev.'<span>Page '.$page.' of '.$pages.' · '.$data['total'].' subscriptions</span>'.$next.'</nav></section>';
        return Response::html($this->views->page('Payments and subscriptions',$content))->withHeader('Cache-Control','no-store');
    }
}
