<?php
declare(strict_types=1);

namespace CareOfID\Domain\Admin;

use PDO;

final class CustomerDirectoryRepository
{
    public function __construct(private PDO $db) {}

    private const FROM_SQL = " FROM users u LEFT JOIN coids c ON c.user_id=u.id AND c.status<>'deleted' AND c.deleted_at IS NULL";
    private const BASE_WHERE = "u.account_type='normal' AND u.deleted_at IS NULL AND u.lifecycle_state<>'deleted'";
    private const COLUMNS = 'u.id,u.first_name,u.last_name,u.email_normalized,u.account_type,u.lifecycle_state,u.email_verified_at,u.created_at,c.id AS coid_id,c.coid,c.status AS coid_status';

    public function search(array $filters): array
    {
        $where = [self::BASE_WHERE];
        $params = [];
        if ($filters['q'] !== '') {
            $where[] = "(LOWER(CONCAT_WS(' ',u.first_name,u.last_name)) LIKE :name ESCAPE '=' OR LOWER(COALESCE(u.email_normalized,'')) LIKE :email ESCAPE '=')";
            $like = '%' . str_replace(['=', '%', '_'], ['==', '=%', '=_'], mb_strtolower($filters['q'])) . '%';
            $params = ['name' => $like, 'email' => $like];
        }
        if ($filters['coid'] !== 'all') $where[] = $filters['coid'] === 'with' ? 'c.id IS NOT NULL' : 'c.id IS NULL';
        if ($filters['verification'] !== 'all') $where[] = $filters['verification'] === 'verified' ? 'u.email_verified_at IS NOT NULL' : 'u.email_verified_at IS NULL';
        if ($filters['lifecycle'] !== 'all') { $where[] = 'u.lifecycle_state=:lifecycle'; $params['lifecycle'] = $filters['lifecycle']; }
        $from = self::FROM_SQL . ' WHERE ' . implode(' AND ', $where);
        $count = $this->db->prepare('SELECT COUNT(*)' . $from);
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $sort = ['createdAt' => 'u.created_at', 'name' => "LOWER(CONCAT_WS(' ',u.first_name,u.last_name))", 'email' => 'u.email_normalized'][$filters['sort']];
        $direction = $filters['direction'] === 'asc' ? 'ASC' : 'DESC';
        $query = $this->db->prepare('SELECT ' . self::COLUMNS . $from . " ORDER BY {$sort} {$direction}, u.id {$direction} LIMIT :limit OFFSET :offset");
        foreach ($params as $key => $value) $query->bindValue($key, $value);
        $query->bindValue('limit', $filters['perPage'], PDO::PARAM_INT);
        $query->bindValue('offset', ($filters['page'] - 1) * $filters['perPage'], PDO::PARAM_INT);
        $query->execute();
        return ['results' => $query->fetchAll(), 'total' => $total];
    }

    public function find(int $id): ?array
    {
        $query = $this->db->prepare('SELECT ' . self::COLUMNS . self::FROM_SQL . ' WHERE ' . self::BASE_WHERE . ' AND u.id=:id LIMIT 1');
        $query->execute(['id' => $id]);
        $row = $query->fetch();
        return is_array($row) ? $row : null;
    }
}
