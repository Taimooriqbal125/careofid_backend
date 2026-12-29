<?php
declare(strict_types=1);

namespace CareOfID\Domain\Provider;

use PDO;

final class DestinationLimitRepository
{
    public const DEFAULT_FREE_LIMIT = 4;
    public const PAID_LIMIT = 20;

    public function __construct(private PDO $db) {}

    public function globalFreeLimit(): int
    {
        $value = $this->db->query("SELECT setting_value FROM application_settings WHERE setting_key='free_destination_limit'")->fetchColumn();
        return $value === false ? self::DEFAULT_FREE_LIMIT : max(1, (int) $value);
    }

    public function globalHistory(int $limit = 25): array
    {
        $statement=$this->db->prepare("SELECT e.id,e.actor_id,e.action,e.detail,e.occurred_at,a.email_normalized administrator_email,a.display_name administrator_name FROM audit_events e LEFT JOIN admin_users a ON a.id=e.actor_id WHERE e.actor_type='admin' AND e.target_type='setting' AND e.target_id=1 AND e.action='destination_limit.global_updated' ORDER BY e.id DESC LIMIT :limit");
        $statement->bindValue('limit',min(100,max(1,$limit)),PDO::PARAM_INT);$statement->execute();return $statement->fetchAll();
    }

    public function effectiveForUser(int $userId, ?int $coidId = null): array
    {
        $statement = $this->db->prepare('SELECT c.id,c.destination_limit_override,c.free_limit_floor,c.free_limit_review_at,c.created_at,u.has_unlimited_destinations FROM coids c JOIN users u ON u.id=c.user_id WHERE c.user_id=:user AND (:coid IS NULL OR c.id=:coid_match) LIMIT 1');
        $statement->execute(['user' => $userId, 'coid' => $coidId, 'coid_match' => $coidId]);
        $row = $statement->fetch();
        if (!is_array($row)) return ['limit' => $this->globalFreeLimit(), 'source' => 'global'];
        if ((bool) $row['has_unlimited_destinations']) return ['limit' => null, 'source' => 'unlimited'];
        if ($row['destination_limit_override'] !== null) return ['limit' => (int) $row['destination_limit_override'], 'source' => 'coid'];
        $paid = $this->db->prepare("SELECT id FROM entitlements WHERE user_id=:user AND plan='paid' AND ((status='active' AND (expires_at IS NULL OR expires_at>CURRENT_TIMESTAMP(6))) OR (status='past_due' AND grace_ends_at>CURRENT_TIMESTAMP(6))) LIMIT 1");
        $paid->execute(['user' => $userId]);
        if ($paid->fetchColumn() !== false) return ['limit' => self::PAID_LIMIT, 'source' => 'paid'];
        $global=$this->globalFreeLimit();$floor=$row['free_limit_floor']===null?$global:(int)$row['free_limit_floor'];
        if($row['free_limit_review_at']===null){$this->db->prepare("UPDATE coids SET free_limit_floor=:floor,free_limit_review_at=DATE_ADD(created_at,INTERVAL 1 YEAR) WHERE id=:id")->execute(['floor'=>$global,'id'=>$row['id']]);$floor=$global;}
        elseif(strtotime((string)$row['free_limit_review_at'])<=time()){$this->db->prepare("UPDATE coids SET free_limit_floor=:floor,free_limit_review_at=DATE_ADD(free_limit_review_at,INTERVAL GREATEST(1,TIMESTAMPDIFF(YEAR,free_limit_review_at,CURRENT_TIMESTAMP(6))+1) YEAR) WHERE id=:id")->execute(['floor'=>$global,'id'=>$row['id']]);$floor=$global;}
        return ['limit' => max($global,$floor), 'source' => $floor>$global?'grandfathered':'global'];
    }
}
