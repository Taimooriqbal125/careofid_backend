<?php
declare(strict_types=1);
namespace CareOfID\Domain\Claim;
use CareOfID\Domain\Account\ActionResult;
use CareOfID\Domain\Identity\CoidValidator;
use CareOfID\Infrastructure\Audit\AuditRepository;
use InvalidArgumentException;
use PDO;
use Throwable;
final class ClaimService
{
    public function __construct(private PDO $db,private CoidValidator $validator,private AuditRepository $audit) {}
    public function submit(int $userId,string $requestedCoid,string $statement,string $evidence,string $correlationId,?string $ip,string $agent):ActionResult
    {
        try{$coid=$this->validator->validate($requestedCoid);}catch(InvalidArgumentException){return ActionResult::failure('Enter a valid COID.');}
        $statement=trim($statement);$evidence=trim($evidence);
        if(mb_strlen($statement)<20||mb_strlen($statement)>2000)return ActionResult::failure('Explain your connection to this COID in 20–2,000 characters.');
        if(mb_strlen($evidence)<5||mb_strlen($evidence)>500)return ActionResult::failure('Provide a short ownership evidence reference.');
        $this->db->beginTransaction();
        try{
            $user=$this->db->prepare("SELECT id FROM users WHERE id=:id AND account_type='normal' AND lifecycle_state='active' AND email_verified_at IS NOT NULL AND deleted_at IS NULL FOR UPDATE");$user->execute(['id'=>$userId]);if($user->fetchColumn()===false){$this->db->rollBack();return ActionResult::failure('A verified active account is required.');}
            $owned=$this->db->prepare("SELECT id FROM coids WHERE user_id=:user AND status<>'deleted' AND deleted_at IS NULL LIMIT 1 FOR UPDATE");$owned->execute(['user'=>$userId]);if($owned->fetchColumn()!==false){$this->db->rollBack();return ActionResult::failure('An account that already owns a COID cannot submit another claim.');}
            $pending=$this->db->prepare("SELECT id FROM coid_claims WHERE claimant_user_id=:user AND status='pending' LIMIT 1 FOR UPDATE");$pending->execute(['user'=>$userId]);if($pending->fetchColumn()!==false){$this->db->rollBack();return ActionResult::failure('You already have a pending COID claim.');}
            $target=$this->db->prepare("SELECT c.id,c.user_id FROM coids c JOIN users u ON u.id=c.user_id WHERE c.coid_lc=:coid AND c.status='active' AND c.is_claimable=TRUE AND c.deleted_at IS NULL AND u.account_type='placeholder' AND u.lifecycle_state='active' AND u.deleted_at IS NULL LIMIT 1 FOR UPDATE");$target->execute(['coid'=>$coid->canonical]);$row=$target->fetch();if(!is_array($row)){$this->db->rollBack();return ActionResult::failure('This COID is not available for claiming.');}
            $insert=$this->db->prepare("INSERT INTO coid_claims(coid_id,claimant_user_id,old_owner_user_id,status,claimant_statement,evidence_metadata) VALUES(:coid,:claimant,:owner,'pending',:statement,:evidence)");$insert->execute(['coid'=>$row['id'],'claimant'=>$userId,'owner'=>$row['user_id'],'statement'=>$statement,'evidence'=>json_encode(['reference'=>$evidence],JSON_THROW_ON_ERROR)]);$claimId=(int)$this->db->lastInsertId();
            $this->audit->userEvent($userId,'claim.submitted','coid_claim',$claimId,$correlationId,$ip,$agent,['coid_id'=>(int)$row['id']]);
            $this->db->commit();return ActionResult::success('Your claim has been submitted for administrator review.');
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
}
