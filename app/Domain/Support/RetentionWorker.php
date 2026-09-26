<?php

declare(strict_types=1);

namespace CareOfID\Domain\Support;

use DateTimeImmutable;
use PDO;
use Throwable;

final class RetentionWorker
{
    /** @var array<string,array{table:string,date:string,where:string,interval:string}> */
    private const CATEGORIES = [
        'authentication_challenges'=>['table'=>'authentication_challenges','date'=>'COALESCE(consumed_at,expires_at)','where'=>'1=1','interval'=>'P30D'],
        'admin_password_reset_challenges'=>['table'=>'admin_password_reset_challenges','date'=>'COALESCE(consumed_at,expires_at)','where'=>'1=1','interval'=>'P30D'],
        'finalized_outbox'=>['table'=>'outbox_messages','date'=>'COALESCE(delivered_at,terminal_at)','where'=>"status IN ('delivered','failed')",'interval'=>'P90D'],
        'login_attempts'=>['table'=>'login_attempts','date'=>'occurred_at','where'=>'1=1','interval'=>'P12M'],
        'rate_limit_events'=>['table'=>'rate_limit_events','date'=>'occurred_at','where'=>'1=1','interval'=>'P12M'],
        'raw_analytics'=>['table'=>'analytics_events','date'=>'occurred_at','where'=>'1=1','interval'=>'P13M'],
    ];

    public function __construct(private PDO $db) {}

    /** @return array{run_id:int,mode:string,selected:int,deleted:int,held:int,categories:array<string,array<string,int|string|bool>>} */
    public function run(bool $apply=false,int $limit=1000,?DateTimeImmutable $now=null,?string $reference=null):array
    {
        $limit=max(1,min(5000,$limit));$now??=new DateTimeImmutable('now');$reference??='retention-'.$now->format('YmdHis').'-'.bin2hex(random_bytes(4));$mode=$apply?'apply':'dry_run';
        $insert=$this->db->prepare('INSERT INTO retention_disposal_runs(mode,job_reference) VALUES(:mode,:reference)');$insert->execute(['mode'=>$mode,'reference'=>$reference]);$runId=(int)$this->db->lastInsertId();$report=[];$selected=0;$deleted=0;$held=0;
        try{
            foreach(self::CATEGORIES as $category=>$rule){$cutoff=$now->sub(new \DateInterval($rule['interval']))->format('Y-m-d H:i:s.u');if($this->held($category)){$report[$category]=['held'=>true,'cutoff'=>$cutoff,'selected'=>0,'deleted'=>0];$held++;continue;}$ids=$this->ids($rule,$cutoff,$limit);$count=count($ids);$removed=$apply&&$count>0?$this->deleteIds($rule['table'],$ids):0;$selected+=$count;$deleted+=$removed;$report[$category]=['held'=>false,'cutoff'=>$cutoff,'selected'=>$count,'deleted'=>$removed];}
            $finish=$this->db->prepare("UPDATE retention_disposal_runs SET status='succeeded',category_report=:report,selected_count=:selected,deleted_count=:deleted,held_count=:held,finished_at=CURRENT_TIMESTAMP(6) WHERE id=:id");$finish->execute(['report'=>json_encode($report,JSON_THROW_ON_ERROR),'selected'=>$selected,'deleted'=>$deleted,'held'=>$held,'id'=>$runId]);
        }catch(Throwable $error){$fail=$this->db->prepare("UPDATE retention_disposal_runs SET status='failed',category_report=:report,selected_count=:selected,deleted_count=:deleted,held_count=:held,error_summary=:error,finished_at=CURRENT_TIMESTAMP(6) WHERE id=:id");$fail->execute(['report'=>json_encode($report),'selected'=>$selected,'deleted'=>$deleted,'held'=>$held,'error'=>mb_substr($error->getMessage(),0,1000),'id'=>$runId]);throw $error;}
        return ['run_id'=>$runId,'mode'=>$mode,'selected'=>$selected,'deleted'=>$deleted,'held'=>$held,'categories'=>$report];
    }

    private function held(string $category):bool
    {
        $statement=$this->db->prepare("SELECT 1 FROM legal_holds WHERE released_at IS NULL AND scope_category IN ('all',:category) LIMIT 1");$statement->execute(['category'=>$category]);return $statement->fetchColumn()!==false;
    }

    /** @param array{table:string,date:string,where:string,interval:string} $rule @return list<int> */
    private function ids(array $rule,string $cutoff,int $limit):array
    {
        $sql="SELECT id FROM {$rule['table']} WHERE {$rule['where']} AND {$rule['date']} < :cutoff ORDER BY id LIMIT :limit";$statement=$this->db->prepare($sql);$statement->bindValue('cutoff',$cutoff);$statement->bindValue('limit',$limit,PDO::PARAM_INT);$statement->execute();return array_map('intval',$statement->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @param list<int> $ids */
    private function deleteIds(string $table,array $ids):int
    {
        $marks=implode(',',array_fill(0,count($ids),'?'));$statement=$this->db->prepare("DELETE FROM {$table} WHERE id IN ({$marks})");$statement->execute($ids);return $statement->rowCount();
    }
}
