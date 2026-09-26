<?php
declare(strict_types=1);
namespace CareOfID\Http\Controllers;
use CareOfID\Http\AuthenticatedAdmin;use CareOfID\Http\Request;use CareOfID\Http\Response;use CareOfID\Http\Session;use CareOfID\Http\View\PageRenderer;
final class AdminHomeController
{
 public function __construct(private AuthenticatedAdmin $auth,private Session $session,private PageRenderer $views){}
 public function __invoke(Request $request):Response
 {
  $identity=$this->auth->identity();if($identity===null)return Response::redirect('/admin/login');
  $csrf=PageRenderer::escape($this->session->token());$role=(string)$identity['role'];$displayName=(string)$identity['display_name'];$canWrite=in_array($role,['admin','superadmin'],true);$isSuper=$role==='superadmin';
  $identityLinks=$this->links([['/admin/directory','View complete COID profiles'],['/admin/coids','Manage all COIDs',$canWrite],['/admin/placeholders/new','Create claimable COID',$canWrite],['/admin/claims',$canWrite?'Review pending claims':'View pending claims'],['/admin/coid-changes','Review COID change requests',$canWrite]]);
  $serviceLinks=$this->links([['/admin/contact','Contact requests'],['/admin/providers',$canWrite?'Manage providers':'View providers']]);
  $billingLinks=$this->links([['/admin/payments','Payments and subscriptions',$isSuper],['/admin/refunds','Review refund requests',$isSuper]]);
  $administrationLinks=$this->links([['/admin/pilot-invitations','Pilot invitations',$isSuper],['/admin/staff','Manage Admins and Viewers',$isSuper],['/admin/settings/destination-limit','Free destination limit',$isSuper]]);
  $securityLinks=$this->links([['/admin/password','Change password'],['/admin/mfa/recovery-codes/regenerate','Regenerate MFA recovery codes']]).'<li><form class="inline-link-form" method="post" action="/admin/logout"><input type="hidden" name="_csrf" value="'.$csrf.'"><button class="link-button">Sign out</button></form></li>';
  $content='<section class="card"><nav class="page-actions"><strong>Administration · '.PageRenderer::escape($displayName).' · '.PageRenderer::escape($role).'</strong></nav><h1>Administrator dashboard</h1><div class="admin-menu-grid">'.$this->group('COIDs and identity',$identityLinks).$this->group('Support and providers',$serviceLinks).($billingLinks!==''?$this->group('Billing',$billingLinks):'').($administrationLinks!==''?$this->group('System administration',$administrationLinks):'').$this->group('Account and security',$securityLinks).'</div></section>';
  return Response::html($this->views->page('Administrator dashboard',$content))->withHeader('Cache-Control','no-store');
 }
 private function links(array $items):string{$html='';foreach($items as $item){if(array_key_exists(2,$item)&&$item[2]!==true)continue;$html.='<li><a href="'.PageRenderer::escape($item[0]).'">'.PageRenderer::escape($item[1]).'</a></li>';}return $html;}
 private function group(string $title,string $links):string{return $links===''?'':'<section class="admin-menu-group"><h2>'.PageRenderer::escape($title).'</h2><ul>'.$links.'</ul></section>';}
}
