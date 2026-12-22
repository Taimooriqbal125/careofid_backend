<?php
declare(strict_types=1);
namespace CareOfID\Domain\Admin;

use CareOfID\Domain\Provider\ProviderDestination;
use CareOfID\Infrastructure\Audit\AuditRepository;
use InvalidArgumentException;
use PDO;
use Throwable;

final class AdminDestinationService
{
    public function __construct(private PDO $db, private ProviderDestination $destinations, private AuditRepository $audit) {}

    private function snapshot(int $id, bool $lock): ?array
    {
        $s=$this->db->prepare('SELECT id,destination_set_version FROM coids WHERE id=:id AND deleted_at IS NULL'.($lock?' FOR UPDATE':''));
        $s->execute(['id'=>$id]);$coid=$s->fetch();if(!is_array($coid))return null;
        $providers=$this->db->query('SELECT id,slug,display_name,input_kind,url_template,moderation_status FROM providers ORDER BY id'.($lock?' FOR UPDATE':''))->fetchAll();
        $s=$this->db->prepare('SELECT h.provider_id,h.handle_value,h.status AS destination_status,p.slug,p.display_name,p.input_kind,p.moderation_status AS provider_status FROM user_provider_handles h LEFT JOIN providers p ON p.id=h.provider_id WHERE h.coid_id=:id ORDER BY h.provider_id');
        $s->execute(['id'=>$id]);
        $items=array_map(static fn(array $r):array=>['providerId'=>(int)$r['provider_id'],'slug'=>$r['slug'],'displayName'=>$r['display_name'],'inputKind'=>$r['input_kind'],'providerStatus'=>$r['provider_status'],'value'=>(string)$r['handle_value'],'destinationStatus'=>(string)$r['destination_status']],$s->fetchAll());
        $rules=hash('sha256',json_encode($providers,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        return ['coidId'=>$id,'version'=>(int)$coid['destination_set_version'],'providerRulesVersion'=>$rules,'items'=>$items,'providers'=>$providers];
    }

    public function read(int $id): ?array
    {
        $this->db->beginTransaction();
        try{$result=$this->snapshot($id,true);if($result!==null)unset($result['providers']);$this->db->commit();return $result;}
        catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }

    public function edit(int $admin,int $id,int $version,string $rules,array $edits,string $reason,string $correlation,?string $ip,string $agent): array
    {
        $reason=trim($reason);if(mb_strlen($reason)<10||mb_strlen($reason)>1000)throw new InvalidArgumentException('Enter an administrative reason of 10–1,000 characters.');
        $this->db->beginTransaction();
        try{
            $a=$this->db->prepare("SELECT id FROM admin_users WHERE id=:id AND role IN ('admin','superadmin') AND status='active' AND mfa_enabled_at IS NOT NULL FOR UPDATE");$a->execute(['id'=>$admin]);
            if($a->fetchColumn()===false){$this->db->rollBack();return ['error'=>'forbidden'];}
            $state=$this->snapshot($id,true);if($state===null){$this->db->rollBack();return ['error'=>'not_found'];}
            if($state['version']!==$version||!hash_equals($state['providerRulesVersion'],$rules)){$this->db->rollBack();return ['error'=>'conflict'];}
            $providers=[];foreach($state['providers'] as $p)$providers[(int)$p['id']]=$p;
            $seen=[];$clean=[];
            foreach($edits as $edit){
                if(!is_array($edit)||!isset($edit['providerId'])||!is_int($edit['providerId'])||$edit['providerId']<1||!isset($edit['operation'])||!in_array($edit['operation'],['set','remove'],true))throw new InvalidArgumentException('Each edit requires a positive integer providerId and a set or remove operation.');
                $providerId=$edit['providerId'];if(isset($seen[$providerId]))throw new InvalidArgumentException('Each provider may appear only once.');$seen[$providerId]=true;
                if($edit['operation']==='remove'){$clean[]=['id'=>$providerId,'operation'=>'remove'];continue;}
                if(!is_string($edit['value']??null))throw new InvalidArgumentException('A string value is required for set operations.');
                $provider=$providers[$providerId]??null;if(!is_array($provider)||$provider['moderation_status']!=='active')throw new InvalidArgumentException('Only active providers can be added or edited.');
                $value=trim($edit['value']);if($provider['input_kind']==='handle')$value=ltrim($value,'@');
                if($value==='')throw new InvalidArgumentException('Set operations require a nonempty value.');
                $this->destinations->build((string)$provider['url_template'],$value);
                $clean[]=['id'=>$providerId,'operation'=>'set','value'=>$value];
            }
            $delete=$this->db->prepare('DELETE FROM user_provider_handles WHERE coid_id=:coid AND provider_id=:provider');
            $set=$this->db->prepare("INSERT INTO user_provider_handles(coid_id,provider_id,handle_value,status) VALUES(:coid,:provider,:value,'active') ON DUPLICATE KEY UPDATE handle_value=VALUES(handle_value)");
            foreach($clean as $edit){$params=['coid'=>$id,'provider'=>$edit['id']];if($edit['operation']==='remove')$delete->execute($params);else{$params['value']=$edit['value'];$set->execute($params);}}
            if($clean!==[])$this->db->prepare('UPDATE coids SET destination_set_version=destination_set_version+1 WHERE id=:id')->execute(['id'=>$id]);
            $this->audit->adminEvent($admin,'coid.destinations_updated','coid',$id,$correlation,$ip,$agent,['reason'=>$reason,'edit_count'=>count($clean),'limits_overridden'=>true]);
            $result=$this->snapshot($id,false);unset($result['providers']);$this->db->commit();return $result;
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
}
