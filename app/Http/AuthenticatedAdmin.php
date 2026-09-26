<?php
declare(strict_types=1);
namespace CareOfID\Http;
use CareOfID\Domain\Admin\AdminRepository;
final class AuthenticatedAdmin
{
 public function __construct(private Session $session,private AdminRepository $admins){}
 public function identity():?array{$auth=$this->session->adminAuthentication();if($auth===null)return null;$state=$this->admins->sessionState($auth['admin_id']);if($state===null||$state['status']!=='active'||$state['mfa_enabled_at']===null||(int)$state['session_version']!==$auth['session_version']){$this->session->logout();return null;}return ['id'=>(int)$state['id'],'display_name'=>(string)$state['display_name'],'role'=>$state['role']];}
}
