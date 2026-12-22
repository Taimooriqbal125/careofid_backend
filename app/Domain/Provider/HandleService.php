<?php
declare(strict_types=1);
namespace CareOfID\Domain\Provider;
use CareOfID\Domain\Account\ActionResult;
use CareOfID\Infrastructure\Audit\AuditRepository;
use PDO; use Throwable; use InvalidArgumentException;
final class HandleService
{
    public function __construct(private PDO $db, private ProviderRepository $providers, private ProviderDestination $destinations, private AuditRepository $audit, private ?DestinationLimitRepository $limits = null) {}
    public function reconcile(int $userId, array $submitted, string $correlationId, ?string $ip, string $agent): ActionResult
    {
        $active=$this->providers->active(); $allowed=[]; foreach($active as $p){$allowed[(string)$p['id']]=$p;}
        $clean=[];
        try { foreach($submitted as $id=>$value){ if(!isset($allowed[(string)$id]) || !is_string($value)) throw new InvalidArgumentException('Invalid provider submission.'); $value=trim($value); if(($allowed[(string)$id]['input_kind']??'handle')==='handle')$value=ltrim($value,'@'); if($value!==''){ $this->destinations->build($allowed[(string)$id]['url_template'],$value); $clean[(int)$id]=$value; }} } catch(InvalidArgumentException $e){ return ActionResult::failure($e->getMessage()); }
        $this->db->beginTransaction();
        try { $s=$this->db->prepare("SELECT c.id FROM coids c JOIN users u ON u.id=c.user_id WHERE c.user_id=:user AND c.status='active' AND c.deleted_at IS NULL AND u.lifecycle_state='active' FOR UPDATE"); $s->execute(['user'=>$userId]); $owner=$s->fetch(); if(!is_array($owner)){$this->db->rollBack(); return ActionResult::failure('Create an active COID before adding destinations.');} $coidId=(int)$owner['id'];$policy=($this->limits??new DestinationLimitRepository($this->db))->effectiveForUser($userId,$coidId);$limit=$policy['limit'];if($limit!==null&&count($clean)>$limit){$this->db->rollBack();return ActionResult::failure("Your COID currently allows up to {$limit} destinations. Remove a destination or view upgrade options.");} $this->db->prepare('DELETE FROM user_provider_handles WHERE coid_id=:id')->execute(['id'=>$coidId]); $ins=$this->db->prepare("INSERT INTO user_provider_handles(coid_id,provider_id,handle_value,status) VALUES(:coid,:provider,:handle,'active')"); foreach($clean as $id=>$value)$ins->execute(['coid'=>$coidId,'provider'=>$id,'handle'=>$value]); $this->db->prepare('UPDATE coids SET destination_set_version=destination_set_version+1 WHERE id=:id')->execute(['id'=>$coidId]); $this->audit->userEvent($userId,'handles.reconciled','coid',(int)$coidId,$correlationId,$ip,$agent,['active_count'=>count($clean),'limit'=>$limit,'limit_source'=>$policy['source']]); $this->db->commit(); return ActionResult::success('Destinations saved.'); } catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack(); throw $e;}
    }
}
