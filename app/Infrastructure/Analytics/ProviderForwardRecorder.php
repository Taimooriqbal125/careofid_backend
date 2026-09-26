<?php
declare(strict_types=1);
namespace CareOfID\Infrastructure\Analytics;
use DateTimeImmutable; use PDO;
final class ProviderForwardRecorder
{
 public function __construct(private PDO $db,private string $salt){}
 public function record(int $coid,int $provider,?string $ip,string $agent,DateTimeImmutable $at):void{$key=hash_hmac('sha256',$at->format('Y-m-d').'|'.($ip??'unknown').'|'.mb_substr($agent,0,200),$this->salt,true);$s=$this->db->prepare("INSERT INTO analytics_events(event_type,source,coid_id,provider_id,visitor_key,occurred_at) VALUES('provider_forward','profile',:coid,:provider,:visitor,:at)");$s->bindValue('coid',$coid,PDO::PARAM_INT);$s->bindValue('provider',$provider,PDO::PARAM_INT);$s->bindValue('visitor',$key,PDO::PARAM_LOB);$s->bindValue('at',$at->format('Y-m-d H:i:s.u'));$s->execute();}
}
