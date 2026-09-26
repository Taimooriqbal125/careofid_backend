<?php
declare(strict_types=1);
namespace CareOfID\Domain\Admin;
use CareOfID\Domain\Account\ActionResult;
use CareOfID\Domain\Account\EmailNormalizer;
use CareOfID\Domain\Account\PasswordPolicy;
use CareOfID\Infrastructure\Audit\AuditRepository;
use InvalidArgumentException;
use PDO;
use PDOException;
use Throwable;
final class StaffManagementService
{
 public function __construct(private PDO $db,private EmailNormalizer $emails,private PasswordPolicy $passwords,private AuditRepository $audit){}
 public function create(int $actor,string $email,string $name,string $role,string $password,string $reason,string $correlation,?string $ip,string $agent):ActionResult
 {
  try{$email=$this->emails->normalize($email);$name=$this->name($name);$role=$this->role($role);$this->passwords->validate($password);$reason=$this->reason($reason);}catch(InvalidArgumentException $e){return ActionResult::failure($e->getMessage());}
  $this->db->beginTransaction();try{if(!$this->authorized($actor)){$this->db->rollBack();return ActionResult::failure('Superadministrator authorization is required.');}$s=$this->db->prepare("INSERT INTO admin_users(email_normalized,password_hash,password_changed_at,display_name,role,status) VALUES(:email,:hash,CURRENT_TIMESTAMP(6),:name,:role,'active')");$s->execute(['email'=>$email,'hash'=>password_hash($password,PASSWORD_DEFAULT),'name'=>$name,'role'=>$role]);$id=(int)$this->db->lastInsertId();$this->audit->adminEvent($actor,'staff.created','admin_user',$id,$correlation,$ip,$agent,['role'=>$role,'reason'=>$reason]);$this->db->commit();return ActionResult::success('Staff account created. MFA enrollment is required at first sign-in.');}catch(PDOException $e){if($this->db->inTransaction())$this->db->rollBack();if($e->getCode()==='23000')return ActionResult::failure('That administrator email is already registered.');throw $e;}catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
 public function update(int $actor,int $target,string $name,string $role,string $status,string $newPassword,string $reason,string $correlation,?string $ip,string $agent):ActionResult
 {
  try{$name=$this->name($name);$role=$this->role($role);if(!in_array($status,['active','suspended','disabled'],true))throw new InvalidArgumentException('Invalid staff status.');if($newPassword!=='')$this->passwords->validate($newPassword);$reason=$this->reason($reason);}catch(InvalidArgumentException $e){return ActionResult::failure($e->getMessage());}
  $this->db->beginTransaction();try{if(!$this->authorized($actor)){$this->db->rollBack();return ActionResult::failure('Superadministrator authorization is required.');}$lock=$this->db->prepare('SELECT id,role FROM admin_users WHERE id=:id FOR UPDATE');$lock->execute(['id'=>$target]);$row=$lock->fetch();if(!is_array($row)||$row['role']==='superadmin'){$this->db->rollBack();return ActionResult::failure('Only Admin and Viewer accounts can be managed here.');}$sql='UPDATE admin_users SET display_name=:name,role=:role,status=:status,session_version=session_version+1,failed_login_count=0,locked_until=NULL';$params=['name'=>$name,'role'=>$role,'status'=>$status,'id'=>$target];if($newPassword!==''){$sql.=',password_hash=:hash,password_changed_at=CURRENT_TIMESTAMP(6)';$params['hash']=password_hash($newPassword,PASSWORD_DEFAULT);}$sql.=' WHERE id=:id';$this->db->prepare($sql)->execute($params);$this->audit->adminEvent($actor,'staff.updated','admin_user',$target,$correlation,$ip,$agent,['old_role'=>$row['role'],'new_role'=>$role,'status'=>$status,'password_reset'=>$newPassword!=='','reason'=>$reason]);$this->db->commit();return ActionResult::success('Staff account updated and existing sessions revoked.');}catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
 private function authorized(int $id):bool{$s=$this->db->prepare("SELECT id FROM admin_users WHERE id=:id AND role='superadmin' AND status='active' AND mfa_enabled_at IS NOT NULL FOR UPDATE");$s->execute(['id'=>$id]);return $s->fetchColumn()!==false;}
 private function role(string $role):string{if(!in_array($role,['viewer','admin'],true))throw new InvalidArgumentException('Select Viewer or Admin.');return $role;}
 private function name(string $name):string{$name=trim($name);if($name===''||mb_strlen($name)>150)throw new InvalidArgumentException('Enter a display name of 150 characters or fewer.');return $name;}
 private function reason(string $reason):string{$reason=trim($reason);if(mb_strlen($reason)<10||mb_strlen($reason)>1000)throw new InvalidArgumentException('Enter an administrative reason of 10–1,000 characters.');return $reason;}
}
