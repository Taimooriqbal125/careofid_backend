<?php
declare(strict_types=1);
namespace CareOfID\Domain\Account;
use CareOfID\Infrastructure\Audit\AuditRepository;use CareOfID\Infrastructure\Storage\ProfileImageStorage;use PDO;use Throwable;
final class AccountDeletionService
{
 public function __construct(private PDO $db,private AuditRepository $audit,private ProfileImageStorage $images){}
 public function delete(int $userId,string $password,string $confirmation,string $correlation,?string $ip,string $agent):ActionResult
 {
  if($confirmation!=='DELETE')return ActionResult::failure('Enter DELETE exactly to confirm permanent account deletion.');
  $this->db->beginTransaction();
  try{
   $s=$this->db->prepare("SELECT id,email_normalized,password_hash,profile_image_path FROM users WHERE id=:id AND account_type='normal' AND lifecycle_state='active' AND deleted_at IS NULL FOR UPDATE");$s->execute(['id'=>$userId]);$user=$s->fetch();
   if(!is_array($user)||!is_string($user['password_hash'])||!password_verify($password,$user['password_hash'])){$this->db->rollBack();return ActionResult::failure('Your password was incorrect. The account was not deleted.');}
   $paid=$this->db->prepare("SELECT COUNT(*) FROM entitlements WHERE user_id=:id AND plan='paid' AND status IN ('pending','active','past_due','disputed')");$paid->execute(['id'=>$userId]);if((int)$paid->fetchColumn()>0){$this->db->rollBack();return ActionResult::failure('This account has an unresolved paid service. Contact support before deleting it.');}
   $coid=$this->db->prepare('SELECT id FROM coids WHERE user_id=:id LIMIT 1 FOR UPDATE');$coid->execute(['id'=>$userId]);$coidId=$coid->fetchColumn();$retained=false;
   if($coidId!==false){$claimCount=$this->db->prepare('SELECT COUNT(*) FROM coid_claims WHERE coid_id=:id');$claimCount->execute(['id'=>$coidId]);$retained=(int)$claimCount->fetchColumn()>0;$this->db->prepare('DELETE FROM user_provider_handles WHERE coid_id=:id')->execute(['id'=>$coidId]);if($retained)$this->db->prepare("UPDATE coids SET destination_set_version=destination_set_version+1,status='deleted',is_masked=TRUE,is_claimable=FALSE,deleted_at=CURRENT_TIMESTAMP(6) WHERE id=:id")->execute(['id'=>$coidId]);else $this->db->prepare('DELETE FROM coids WHERE id=:id')->execute(['id'=>$coidId]);}
   $this->db->prepare("UPDATE coid_claims SET status='cancelled',processed_at=CURRENT_TIMESTAMP(6),updated_at=CURRENT_TIMESTAMP(6),decision_reason='Cancelled following claimant account deletion.' WHERE claimant_user_id=:id AND status='pending'")->execute(['id'=>$userId]);
   $this->db->prepare('DELETE FROM authentication_challenges WHERE user_id=:id')->execute(['id'=>$userId]);$this->db->prepare('DELETE FROM entitlements WHERE user_id=:id')->execute(['id'=>$userId]);$this->db->prepare('UPDATE providers SET created_by_user_id=NULL WHERE created_by_user_id=:id')->execute(['id'=>$userId]);
   $email=(string)$user['email_normalized'];$this->db->prepare("DELETE FROM outbox_messages WHERE recipient_reference=:email AND message_type IN ('email_verification','password_reset','claim_decision','coid_change_decision')")->execute(['email'=>$email]);
   $this->audit->userEvent($userId,'account.deleted','user',$userId,$correlation,$ip,$agent,['coid_record_retained'=>$retained,'personal_data_erased'=>true]);
   $this->db->prepare("UPDATE users SET email_normalized=NULL,password_hash=NULL,session_version=session_version+1,first_name='Deleted',last_name='Account',phone_e164=NULL,is_phone_public=FALSE,profile_image_path=NULL,is_profile_image_public=FALSE,account_type='service',lifecycle_state='deleted',email_verified_at=NULL,deletion_scheduled_at=NULL,deleted_at=CURRENT_TIMESTAMP(6) WHERE id=:id")->execute(['id'=>$userId]);
   $this->db->commit();$this->images->delete(is_string($user['profile_image_path'])?$user['profile_image_path']:null);return ActionResult::success('Your CareOfID account and public profile have been deleted.');
  }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
}
