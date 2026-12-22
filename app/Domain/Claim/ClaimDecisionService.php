<?php
declare(strict_types=1);
namespace CareOfID\Domain\Claim;
use CareOfID\Domain\Account\ActionResult;
use CareOfID\Infrastructure\Audit\AuditRepository;
use CareOfID\Infrastructure\Messaging\OutboxRepository;
use PDO;
use Throwable;
final class ClaimDecisionService
{
    public function __construct(private PDO $db,private AuditRepository $audit,private OutboxRepository $outbox){}
    public function approve(int $adminId,int $claimId,string $reason,string $correlationId,?string $ip,string $agent):ActionResult{return $this->decide($adminId,$claimId,'approved',$reason,$correlationId,$ip,$agent);}
    public function reject(int $adminId,int $claimId,string $reason,string $correlationId,?string $ip,string $agent):ActionResult{return $this->decide($adminId,$claimId,'rejected',$reason,$correlationId,$ip,$agent);}
    private function decide(int $adminId,int $claimId,string $decision,string $reason,string $correlationId,?string $ip,string $agent):ActionResult
    {
        $reason=trim($reason);if(mb_strlen($reason)<10||mb_strlen($reason)>1000)return ActionResult::failure('Enter a decision reason of 10–1,000 characters.');
        $this->db->beginTransaction();
        try{
            $admin=$this->db->prepare("SELECT id FROM admin_users WHERE id=:id AND status='active' AND role IN ('admin','superadmin') AND mfa_enabled_at IS NOT NULL FOR UPDATE");$admin->execute(['id'=>$adminId]);if($admin->fetchColumn()===false){$this->db->rollBack();return ActionResult::failure('MFA-enrolled administrator authorization is required.');}
            $claimQuery=$this->db->prepare('SELECT id,coid_id,claimant_user_id,old_owner_user_id,status FROM coid_claims WHERE id=:id FOR UPDATE');$claimQuery->execute(['id'=>$claimId]);$claim=$claimQuery->fetch();if(!is_array($claim)){$this->db->rollBack();return ActionResult::failure('Claim not found.');}if($claim['status']!=='pending'){$this->db->rollBack();return ActionResult::failure('This claim has already been processed.');}
            $coidQuery=$this->db->prepare('SELECT id,user_id,coid,is_claimable,status,deleted_at FROM coids WHERE id=:id FOR UPDATE');$coidQuery->execute(['id'=>$claim['coid_id']]);$coid=$coidQuery->fetch();if(!is_array($coid)){$this->db->rollBack();return ActionResult::failure('The claimed COID no longer exists.');}
            $users=$this->db->prepare('SELECT id,email_normalized,account_type,lifecycle_state,email_verified_at,deleted_at FROM users WHERE id IN (:claimant,:owner) ORDER BY id FOR UPDATE');$users->execute(['claimant'=>$claim['claimant_user_id'],'owner'=>$claim['old_owner_user_id']]);$byId=[];foreach($users->fetchAll() as $row)$byId[(int)$row['id']]=$row;$claimant=$byId[(int)$claim['claimant_user_id']]??null;$owner=$byId[(int)$claim['old_owner_user_id']]??null;
            if($decision==='approved'){
                $valid=is_array($claimant)&&is_array($owner)&&(int)$coid['user_id']===(int)$claim['old_owner_user_id']&&(bool)$coid['is_claimable']&&$coid['status']==='active'&&$coid['deleted_at']===null&&$owner['account_type']==='placeholder'&&$owner['lifecycle_state']==='active'&&$owner['deleted_at']===null&&$claimant['account_type']==='normal'&&$claimant['lifecycle_state']==='active'&&$claimant['email_verified_at']!==null&&$claimant['deleted_at']===null;
                $owned=$this->db->prepare("SELECT id FROM coids WHERE user_id=:user AND status<>'deleted' AND deleted_at IS NULL LIMIT 1 FOR UPDATE");$owned->execute(['user'=>$claim['claimant_user_id']]);if(!$valid||$owned->fetchColumn()!==false){$this->db->rollBack();return ActionResult::failure('Ownership conditions changed; the claim was not approved.');}
                $move=$this->db->prepare('UPDATE coids SET destination_set_version=destination_set_version+1,user_id=:claimant,is_claimable=FALSE WHERE id=:coid AND user_id=:owner AND is_claimable=TRUE');$move->execute(['claimant'=>$claim['claimant_user_id'],'coid'=>$claim['coid_id'],'owner'=>$claim['old_owner_user_id']]);if($move->rowCount()!==1){$this->db->rollBack();return ActionResult::failure('The ownership transfer could not be completed safely.');}
                $supersede=$this->db->prepare("UPDATE coid_claims SET status='superseded',decision_reason='Another verified claim was approved.',processed_by_admin_id=:admin,processed_at=CURRENT_TIMESTAMP(6) WHERE coid_id=:coid AND status='pending' AND id<>:claim");$supersede->execute(['admin'=>$adminId,'coid'=>$claim['coid_id'],'claim'=>$claimId]);
            }
            $update=$this->db->prepare("UPDATE coid_claims SET status=:status,decision_reason=:reason,processed_by_admin_id=:admin,processed_at=CURRENT_TIMESTAMP(6) WHERE id=:id AND status='pending'");$update->execute(['status'=>$decision,'reason'=>$reason,'admin'=>$adminId,'id'=>$claimId]);if($update->rowCount()!==1){$this->db->rollBack();return ActionResult::failure('The claim decision was not applied.');}
            $this->audit->adminEvent($adminId,'claim.'.$decision,'coid_claim',$claimId,$correlationId,$ip,$agent,['coid_id'=>(int)$claim['coid_id'],'claimant_user_id'=>(int)$claim['claimant_user_id'],'old_owner_user_id'=>(int)$claim['old_owner_user_id'],'reason'=>$reason]);
            if(is_array($claimant)&&is_string($claimant['email_normalized'])&&$claimant['email_normalized']!=='')$this->outbox->enqueue('claim_decision',$claimant['email_normalized'],['coid'=>$coid['coid'],'decision'=>$decision,'reason'=>$reason]);
            $this->db->commit();return ActionResult::success($decision==='approved'?'The COID claim was approved and ownership transferred.':'The COID claim was rejected.');
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
}
