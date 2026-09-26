<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Account\UserRepository;
use CareOfID\Domain\Identity\CoidRepository;
use CareOfID\Http\AuthenticatedUser;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;
use CareOfID\Http\View\PageRenderer;
use CareOfID\Domain\Claim\ClaimRepository;
use CareOfID\Domain\Payment\PaymentStatusRepository;

final class DashboardController
{
    public function __construct(
        private Session $session,
        private AuthenticatedUser $auth,
        private CoidRepository $coids,
        private PageRenderer $views,
        private ?ClaimRepository $claims = null,
        private ?PaymentStatusRepository $payments = null
    )
    {
    }

    public function __invoke(Request $request): Response
    {
        $userId = $this->auth->id();
        if ($userId === null) {
            return Response::redirect('/login', 302);
        }
        $csrf = PageRenderer::escape($this->session->token());
        $coid = $this->coids->findByUser($userId);
        if ($coid === null) {
            $pending=$this->claims?->pendingByUser($userId);
            if($pending!==null){$claimCoid=PageRenderer::escape($pending['coid']);$identity="<div class=\"alert alert-success\"><strong>Claim pending:</strong> {$claimCoid}. An administrator must review it before ownership changes.</div>";}
            else{$identity = '<div class="alert"><strong>No COID yet.</strong> Create a new identity or claim an administrator-created COID.</div><ul class="dashboard-link-list"><li><a href="/coid/create">Create your COID</a></li><li><a href="/claim">Claim an existing COID</a></li></ul>';}
        } else {
            $display = PageRenderer::escape($coid['coid']);
            $identity = "<div class=\"alert alert-success\" role=\"status\"><strong>Your COID:</strong> {$display}</div><ul class=\"dashboard-link-list\"><li><a href=\"/profile\">Update profile</a></li><li><a href=\"/handles\">Manage provider handles</a></li><li><a href=\"/coid/change\">Request COID change</a></li><li><a href=\"/" . rawurlencode($coid['coid']) . "\">View COID Profile</a></li></ul>";
        }
        $message = $this->session->pullFlash('message');
        $notice = $message ? '<div class="alert alert-success" role="status">' . PageRenderer::escape($message) . '</div>' : '';
        $claimHistory='';foreach($this->claims?->recentByUser($userId)??[] as $claim){$decision=$claim['processed_at']?' · decided '.PageRenderer::escape($claim['processed_at']).' UTC':'';$reason=$claim['decision_reason']?'<br>'.PageRenderer::escape($claim['decision_reason']):'';$claimHistory.='<li><strong>'.PageRenderer::escape($claim['coid']).' · '.PageRenderer::escape($claim['status']).'</strong><br>Submitted '.PageRenderer::escape($claim['submitted_at']).' UTC'.$decision.$reason.'</li>';}if($claimHistory!=='')$claimHistory='<section><h2>COID claim history</h2><ul class="admin-history">'.$claimHistory.'</ul></section>';
        $billing=$this->billing($userId);
        $content = <<<HTML
<section class="card"><h1>Your dashboard</h1>{$notice}{$identity}{$claimHistory}{$billing}
<section class="dashboard-account"><h2>Account and security</h2><ul class="dashboard-link-list"><li><a href="/account/email?start=1">Change email address</a></li><li><a href="/account/password">Change password</a></li><li><form class="inline-link-form" method="post" action="/logout"><input type="hidden" name="_csrf" value="{$csrf}"><button class="link-button" type="submit">Sign out</button></form></li><li class="account-delete-link"><a href="/account/delete">Delete my account</a></li></ul></section></section>
HTML;
        return Response::html($this->views->page('Dashboard', $content));
    }

    private function billing(int $userId):string
    {
        $row=$this->payments?->forUser($userId);if($row===null||$row['plan']!=='paid')return '<section class="dashboard-billing"><h2>Plan</h2><p>Free plan</p><a href="/shopping">View CareOfID Plus</a></section>';
        $status=(string)$row['status'];$labels=['active'=>'CareOfID Plus active','past_due'=>'Payment past due — grace period active','cancelled'=>'CareOfID Plus cancelled','refunded'=>'Payment refunded','expired'=>'CareOfID Plus expired','pending'=>'Payment pending','disputed'=>'Payment disputed'];$label=PageRenderer::escape($labels[$status]??ucfirst($status));$details=[];
        if((bool)$row['cancel_at_period_end'])$details[]='Automatic renewal is cancelled';if($row['expires_at'])$details[]='Access through '.PageRenderer::escape(substr((string)$row['expires_at'],0,10));if($row['grace_ends_at'])$details[]='Grace ends '.PageRenderer::escape(substr((string)$row['grace_ends_at'],0,10));if($row['refund_status'])$details[]='Refund request: '.PageRenderer::escape((string)$row['refund_status']);$meta=$details?'<p>'.implode(' · ',$details).'</p>':'';
        return '<section class="dashboard-billing"><h2>Plan and billing</h2><div class="alert '.($status==='active'?'alert-success':'').'">'.$label.'</div>'.$meta.'<a href="/shopping">Manage CareOfID Plus</a></section>';
    }
}
