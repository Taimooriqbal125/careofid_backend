<?php
declare(strict_types=1);
namespace CareOfID\Domain\Claim;
use PDO;
final class ClaimRepository
{
    public function __construct(private PDO $db) {}
    public function pendingByUser(int $userId): ?array
    {
        $s=$this->db->prepare("SELECT cl.id,c.coid,cl.submitted_at FROM coid_claims cl JOIN coids c ON c.id=cl.coid_id WHERE cl.claimant_user_id=:user AND cl.status='pending' ORDER BY cl.id DESC LIMIT 1");
        $s->execute(['user'=>$userId]);$row=$s->fetch();return is_array($row)?$row:null;
    }
    public function recentByUser(int $userId,int $limit=10):array
    {
        $s=$this->db->prepare("SELECT cl.id,c.coid,cl.status,cl.claimant_statement,cl.decision_reason,cl.submitted_at,cl.processed_at FROM coid_claims cl JOIN coids c ON c.id=cl.coid_id WHERE cl.claimant_user_id=:user ORDER BY cl.id DESC LIMIT :limit");$s->bindValue('user',$userId,PDO::PARAM_INT);$s->bindValue('limit',max(1,min(25,$limit)),PDO::PARAM_INT);$s->execute();return $s->fetchAll();
    }
}
