<?php

declare(strict_types=1);

namespace CareOfID\Infrastructure\Audit;

use PDO;

final class AuditRepository
{
    public function __construct(private PDO $database)
    {
    }

    /** @param array<string, mixed> $detail */
    public function userEvent(
        int $userId,
        string $action,
        string $targetType,
        int $targetId,
        string $correlationId,
        ?string $ip,
        string $userAgent,
        array $detail = []
    ): void {
        $statement = $this->database->prepare(<<<'SQL'
INSERT INTO audit_events
    (actor_type, actor_id, action, target_type, target_id, ip_address, user_agent, correlation_id, detail)
VALUES
    ('user', :actor_id, :action, :target_type, :target_id, INET6_ATON(:ip), :user_agent, :correlation_id, :detail)
SQL);
        $statement->execute([
            'actor_id' => $userId,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'ip' => $ip,
            'user_agent' => mb_substr($userAgent, 0, 500),
            'correlation_id' => $correlationId,
            'detail' => json_encode($detail, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        ]);
    }

    /** @param array<string, mixed> $detail */
    public function adminEvent(int $adminId,string $action,string $targetType,int $targetId,string $correlationId,?string $ip,string $userAgent,array $detail=[]):void
    {
        $statement=$this->database->prepare(<<<'SQL'
INSERT INTO audit_events
    (actor_type,actor_id,action,target_type,target_id,ip_address,user_agent,correlation_id,detail)
VALUES
    ('admin',:actor_id,:action,:target_type,:target_id,INET6_ATON(:ip),:user_agent,:correlation_id,:detail)
SQL);
        $statement->execute(['actor_id'=>$adminId,'action'=>$action,'target_type'=>$targetType,'target_id'=>$targetId,'ip'=>$ip,'user_agent'=>mb_substr($userAgent,0,500),'correlation_id'=>$correlationId,'detail'=>json_encode($detail,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)]);
    }

    /** @param array<string, mixed> $detail */
    public function systemEvent(string $action,string $targetType,int $targetId,string $correlationId,array $detail=[]):void
    {
        $statement=$this->database->prepare("INSERT INTO audit_events(actor_type,actor_id,action,target_type,target_id,correlation_id,detail) VALUES('system',NULL,:action,:target_type,:target_id,:correlation_id,:detail)");
        $statement->execute(['action'=>$action,'target_type'=>$targetType,'target_id'=>$targetId,'correlation_id'=>$correlationId,'detail'=>json_encode($detail,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)]);
    }
}
