<?php
declare(strict_types=1);

namespace CareOfID\Domain\Admin;

use CareOfID\Domain\Account\ActionResult;
use CareOfID\Domain\Provider\DestinationLimitRepository;
use CareOfID\Infrastructure\Audit\AuditRepository;
use PDO;
use Throwable;

final class DestinationLimitService
{
    public function __construct(private PDO $db, private AuditRepository $audit) {}

    public function updateGlobal(int $adminId, int $limit, string $reason, string $correlation, ?string $ip, string $agent): ActionResult
    {
        $error = $this->validate($limit, $reason); if ($error) return ActionResult::failure($error);
        $this->db->beginTransaction();
        try {
            if (!$this->superadmin($adminId)) { $this->db->rollBack(); return ActionResult::failure('Superadministrator authorization is required.'); }
            $previous = $this->db->query("SELECT setting_value FROM application_settings WHERE setting_key='free_destination_limit' FOR UPDATE")->fetchColumn();
            $old = $previous === false ? DestinationLimitRepository::DEFAULT_FREE_LIMIT : max(1, (int) $previous);
            $statement = $this->db->prepare("INSERT INTO application_settings(setting_key,setting_value,updated_by_admin_id) VALUES('free_destination_limit',:value,:admin) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by_admin_id=VALUES(updated_by_admin_id)");
            $statement->execute(['value' => (string) $limit, 'admin' => $adminId]);
            $this->audit->adminEvent($adminId, 'destination_limit.global_updated', 'setting', 1, $correlation, $ip, $agent, ['reason' => trim($reason), 'old_limit' => $old, 'new_limit' => $limit]);
            $this->db->commit(); return ActionResult::success("Default free destination limit changed to {$limit}.");
        } catch (Throwable $e) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }

    public function updateCoid(int $adminId, int $coidId, ?int $limit, string $reason, string $correlation, ?string $ip, string $agent): ActionResult
    {
        if ($limit !== null) { $error = $this->validate($limit, $reason); } else { $error = $this->reason($reason); }
        if ($error) return ActionResult::failure($error);
        $this->db->beginTransaction();
        try {
            if (!$this->superadmin($adminId)) { $this->db->rollBack(); return ActionResult::failure('Superadministrator authorization is required.'); }
            $find = $this->db->prepare("SELECT c.destination_limit_override,(SELECT COUNT(*) FROM user_provider_handles h WHERE h.coid_id=c.id AND h.status='active') active_count FROM coids c WHERE c.id=:id AND c.deleted_at IS NULL FOR UPDATE"); $find->execute(['id' => $coidId]);
            $row=$find->fetch();if(!is_array($row)){ $this->db->rollBack(); return ActionResult::failure('COID not found.'); }$old=$row['destination_limit_override'];$activeCount=(int)$row['active_count'];
            $update = $this->db->prepare('UPDATE coids SET destination_limit_override=:limit WHERE id=:id');
            $update->bindValue('limit', $limit, $limit === null ? PDO::PARAM_NULL : PDO::PARAM_INT); $update->bindValue('id', $coidId, PDO::PARAM_INT); $update->execute();
            $this->audit->adminEvent($adminId, 'destination_limit.coid_updated', 'coid', $coidId, $correlation, $ip, $agent, ['reason' => trim($reason), 'old_override' => $old === null ? null : (int) $old, 'new_override' => $limit]);
            $this->db->commit();$message=$limit === null ? 'COID now uses the standard free destination limit.' : "COID destination limit changed to {$limit}.";if($limit!==null&&$limit<$activeCount)$message.=" Warning: {$activeCount} existing destinations were retained; the owner must reduce them before saving further changes.";return ActionResult::success($message);
        } catch (Throwable $e) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }

    private function validate(int $limit, string $reason): ?string { if ($limit < 1 || $limit > 100) return 'Enter a limit from 1 to 100.'; return $this->reason($reason); }
    private function reason(string $reason): ?string { $length = mb_strlen(trim($reason)); return $length < 10 || $length > 1000 ? 'Enter an administrative reason of 10–1,000 characters.' : null; }
    private function superadmin(int $id): bool { $s=$this->db->prepare("SELECT id FROM admin_users WHERE id=:id AND role='superadmin' AND status='active' AND mfa_enabled_at IS NOT NULL FOR UPDATE");$s->execute(['id'=>$id]);return $s->fetchColumn()!==false; }
}
