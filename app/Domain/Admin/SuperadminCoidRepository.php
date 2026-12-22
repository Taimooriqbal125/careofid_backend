<?php
declare(strict_types=1);

namespace CareOfID\Domain\Admin;

use PDO;

final class SuperadminCoidRepository
{
    public function __construct(private PDO $db) {}

    public function search(
        string $query,
        string $status = 'all',
        string $type = 'all',
        string $visibility = 'all',
        int $page = 1,
        int $perPage = 25
    ): array {
        $query = trim($query);
        $status = in_array($status, ['all', 'active', 'inactive'], true) ? $status : 'all';
        $type = in_array($type, ['all', 'normal', 'placeholder'], true) ? $type : 'all';
        $visibility = in_array($visibility, ['all', 'public', 'hidden'], true) ? $visibility : 'all';
        $page = max(1, $page);
        $perPage = min(100, max(10, $perPage));
        $where = ['c.deleted_at IS NULL', 'u.deleted_at IS NULL'];
        $parameters = [];

        if ($query !== '') {
            $where[] = "(c.coid_lc LIKE :query ESCAPE '=' OR LOWER(CONCAT(u.first_name,' ',u.last_name)) LIKE :query_name ESCAPE '=' OR COALESCE(u.email_normalized,'') LIKE :query_email ESCAPE '=' OR COALESCE(u.phone_e164,'') LIKE :query_phone ESCAPE '=')";
            $like = '%' . str_replace(['=', '%', '_'], ['==', '=%', '=_'], mb_strtolower($query)) . '%';
            $parameters += ['query' => $like, 'query_name' => $like, 'query_email' => $like, 'query_phone' => $like];
        }
        if ($status !== 'all') {
            $where[] = 'c.status=:status';
            $parameters['status'] = $status;
        }
        if ($type !== 'all') {
            $where[] = 'u.account_type=:account_type';
            $parameters['account_type'] = $type;
        }
        if ($visibility === 'public') $where[] = "c.status='active' AND c.is_masked=FALSE";
        if ($visibility === 'hidden') $where[] = "(c.status<>'active' OR c.is_masked=TRUE)";

        $from = ' FROM coids c JOIN users u ON u.id=c.user_id WHERE ' . implode(' AND ', $where);
        $count = $this->db->prepare('SELECT COUNT(*)' . $from);
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();

        $sql = 'SELECT c.id,c.coid,c.status,c.is_masked,c.is_claimable,c.destination_limit_override,c.created_at,u.first_name,u.last_name,u.email_normalized,u.account_type,u.lifecycle_state,u.email_verified_at,u.phone_e164,u.is_phone_public,u.profile_image_path,u.is_profile_image_public'
            . $from . ' ORDER BY c.coid_lc LIMIT :limit OFFSET :offset';
        $statement = $this->db->prepare($sql);
        foreach ($parameters as $name => $value) $statement->bindValue($name, $value);
        $statement->bindValue('limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue('offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $statement->execute();

        return ['results' => $statement->fetchAll(), 'total' => $total, 'page' => $page, 'per_page' => $perPage];
    }

    public function find(int $id): ?array
    {
        $statement = $this->db->prepare("SELECT c.id,c.user_id,c.coid,c.status,c.is_masked,c.is_claimable,c.destination_limit_override,c.created_at,u.first_name,u.last_name,u.email_normalized,u.account_type,u.lifecycle_state,u.email_verified_at,u.phone_e164,u.is_phone_public,u.profile_image_path,u.is_profile_image_public,u.created_at user_created_at,(SELECT COUNT(*) FROM user_provider_handles h WHERE h.coid_id=c.id AND h.status='active') active_destination_count FROM coids c JOIN users u ON u.id=c.user_id WHERE c.id=:id LIMIT 1");
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();
        return is_array($row) ? $row : null;
    }

    public function history(int $coidId, int $limit = 25): array
    {
        $statement = $this->db->prepare("SELECT e.action,e.detail,e.occurred_at AS created_at,a.email_normalized administrator_email FROM audit_events e LEFT JOIN admin_users a ON a.id=e.actor_id AND e.actor_type='admin' WHERE e.target_type='coid' AND e.target_id=:id AND e.actor_type='admin' ORDER BY e.id DESC LIMIT :limit");
        $statement->bindValue('id', $coidId, PDO::PARAM_INT);
        $statement->bindValue('limit', min(100, max(1, $limit)), PDO::PARAM_INT);
        $statement->execute();
        return $statement->fetchAll();
    }
}
