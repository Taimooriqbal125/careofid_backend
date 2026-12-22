<?php

declare(strict_types=1);

namespace CareOfID\Domain\Payment;

use CareOfID\Domain\Provider\DestinationLimitRepository;
use CareOfID\Infrastructure\Audit\AuditRepository;
use PDO;
use Throwable;

final class EntitlementExpiryWorker
{
    public function __construct(private PDO $db,private DestinationLimitRepository $limits,private AuditRepository $audit) {}

    /** @return array{expired:int,disabled:int,failed:int} */
    public function run(int $limit=100):array
    {
        $result=['expired'=>0,'disabled'=>0,'failed'=>0];
        $query=$this->db->prepare("SELECT e.id,e.user_id,c.id coid_id FROM entitlements e JOIN coids c ON c.user_id=e.user_id WHERE e.plan='paid' AND ((e.status='past_due' AND e.grace_ends_at<=CURRENT_TIMESTAMP(6)) OR (e.status IN ('active','cancelled') AND e.expires_at IS NOT NULL AND e.expires_at<=CURRENT_TIMESTAMP(6)) OR e.status='refunded') ORDER BY e.id LIMIT :limit");
        $query->bindValue('limit',max(1,min(500,$limit)),PDO::PARAM_INT);$query->execute();
        foreach($query->fetchAll() as $row){
            try{
                $this->db->beginTransaction();$entitlement=(int)$row['id'];$user=(int)$row['user_id'];$coid=(int)$row['coid_id'];
                $lock=$this->db->prepare('SELECT id FROM coids WHERE id=:id FOR UPDATE');$lock->execute(['id'=>$coid]);if($lock->fetchColumn()===false){$this->db->rollBack();continue;}
                $this->db->prepare("UPDATE entitlements SET status=IF(status='refunded','refunded','expired'),grace_ends_at=NULL WHERE id=:id")->execute(['id'=>$entitlement]);
                $policy=$this->limits->effectiveForUser($user,$coid);$freeLimit=$policy['limit'];$disabled=0;
                if($freeLimit!==null){$ids=$this->db->prepare("SELECT id FROM user_provider_handles WHERE coid_id=:coid AND status='active' ORDER BY created_at,id");$ids->execute(['coid'=>$coid]);$active=array_map('intval',$ids->fetchAll(PDO::FETCH_COLUMN));$excess=array_slice($active,$freeLimit);if($excess!==[]){$marks=implode(',',array_fill(0,count($excess),'?'));$disable=$this->db->prepare("UPDATE user_provider_handles SET status='disabled' WHERE id IN ({$marks})");$disable->execute($excess);$disabled=$disable->rowCount();}}
                if($disabled>0)$this->db->prepare('UPDATE coids SET destination_set_version=destination_set_version+1 WHERE id=:id')->execute(['id'=>$coid]);
                $this->audit->systemEvent('subscription.entitlement_reconciled','entitlement',$entitlement,substr(bin2hex(random_bytes(8)),0,16),['coid_id'=>$coid,'effective_limit'=>$freeLimit,'limit_source'=>$policy['source'],'disabled_count'=>$disabled]);
                $this->db->commit();$result['expired']++;$result['disabled']+=$disabled;
            }catch(Throwable){if($this->db->inTransaction())$this->db->rollBack();$result['failed']++;}
        }
        return $result;
    }
}
