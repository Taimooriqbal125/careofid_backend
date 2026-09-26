<?php
declare(strict_types=1);
namespace CareOfID\Domain\Admin;
use CareOfID\Domain\Account\ActionResult;
use CareOfID\Domain\Account\EmailNormalizer;
use CareOfID\Http\Session;
use CareOfID\Infrastructure\Security\RateLimiter;
use CareOfID\Support\Clock;
use DateInterval;
use InvalidArgumentException;
final class AdminLoginService
{
 public function __construct(private AdminRepository $admins,private EmailNormalizer $emails,private RateLimiter $limits,private Clock $clock){}
 public function login(string $email,string $password,string $client,Session $session):ActionResult{try{$email=$this->emails->normalize($email);}catch(InvalidArgumentException){return ActionResult::failure('Invalid administrator credentials.');}if(!$this->limits->consume('admin_login',$email.'|'.$client,5,new DateInterval('PT15M'),$this->clock->now()))return ActionResult::failure('Sign-in is temporarily unavailable. Try again later.');$admin=$this->admins->findByEmail($email);$valid=is_array($admin)&&$admin['status']==='active'&&($admin['locked_until']===null||strtotime($admin['locked_until'])<=time())&&password_verify($password,$admin['password_hash']);if(!$valid){if(is_array($admin))$this->admins->recordFailure((int)$admin['id']);return ActionResult::failure('Invalid administrator credentials.');}$this->admins->recordSuccess((int)$admin['id']);$session->adminPending((int)$admin['id']);return ActionResult::success($admin['mfa_enabled_at']===null?'mfa_setup':'mfa_challenge');}
 public function confirm(int $adminId,string $password):bool{$admin=$this->admins->credentials($adminId);return is_array($admin)&&$admin['status']==='active'&&password_verify($password,$admin['password_hash']);}
}
