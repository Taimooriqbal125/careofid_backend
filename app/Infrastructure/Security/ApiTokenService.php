<?php

declare(strict_types=1);

namespace CareOfID\Infrastructure\Security;

use PDO;

final class ApiTokenService
{
    private const ACCESS_TTL = 900;
    private const REFRESH_TTL = 2592000;

    public function __construct(private PDO $database)
    {
    }

    /** @return array{accessToken: string, refreshToken: string, tokenType: string, expiresIn: int} */
    public function issueUserPair(int $userId, int $sessionVersion): array
    {
        return $this->issuePair('user', $userId, $sessionVersion);
    }

    /** @return array{accessToken: string, refreshToken: string, tokenType: string, expiresIn: int} */
    public function issueAdminPair(int $adminId, int $sessionVersion): array
    {
        return $this->issuePair('admin', $adminId, $sessionVersion);
    }

    /** @return array{id: int, email: string, first_name: string, last_name: ?string, session_version: int}|null */
    public function authenticateUser(string $token): ?array
    {
        if (!$this->validTokenFormat($token)) {
            return null;
        }

        $statement = $this->database->prepare(<<<'SQL'
SELECT u.id, u.email_normalized AS email, u.first_name, u.last_name, u.session_version
FROM api_tokens t
JOIN users u ON u.id = t.user_id
WHERE t.token_hash = :hash AND t.token_type = 'access' AND t.revoked_at IS NULL
  AND t.expires_at > CURRENT_TIMESTAMP(6) AND u.lifecycle_state = 'active'
  AND u.email_verified_at IS NOT NULL AND u.deleted_at IS NULL
  AND u.session_version = t.session_version
LIMIT 1
SQL);
        $statement->execute(['hash' => hash('sha256', $token)]);
        $user = $statement->fetch();

        return is_array($user) ? $user : null;
    }

    /** @return array{id: int, email: string, display_name: string, role: string, session_version: int, mfa_enabled_at: ?string}|null */
    public function authenticateAdmin(string $token): ?array
    {
        if (!$this->validTokenFormat($token)) {
            return null;
        }

        $statement = $this->database->prepare(<<<'SQL'
SELECT a.id, a.email_normalized AS email, a.display_name, a.role, a.session_version, a.mfa_enabled_at
FROM api_tokens t
JOIN admin_users a ON a.id = t.admin_user_id
WHERE t.token_hash = :hash AND t.token_type = 'access' AND t.revoked_at IS NULL
  AND t.expires_at > CURRENT_TIMESTAMP(6) AND a.status = 'active'
  AND a.session_version = t.session_version
LIMIT 1
SQL);
        $statement->execute(['hash' => hash('sha256', $token)]);
        $admin = $statement->fetch();

        return is_array($admin) ? $admin : null;
    }

    /** @return array{accessToken: string, refreshToken: string, tokenType: string, expiresIn: int}|null */
    public function rotateUserRefresh(string $refreshToken): ?array
    {
        return $this->rotateRefresh($refreshToken, 'user');
    }

    /** @return array{accessToken: string, refreshToken: string, tokenType: string, expiresIn: int}|null */
    public function rotateAdminRefresh(string $refreshToken): ?array
    {
        return $this->rotateRefresh($refreshToken, 'admin');
    }

    public function revokeAdminAccess(string $accessToken): bool
    {
        if (!$this->validTokenFormat($accessToken)) return false;
        $statement = $this->database->prepare("SELECT admin_user_id, token_family FROM api_tokens WHERE token_hash = :hash AND token_type = 'access' AND revoked_at IS NULL LIMIT 1");
        $statement->execute(['hash' => hash('sha256', $accessToken)]);
        $row = $statement->fetch();
        if (!is_array($row)) return false;
        $this->revokeFamily('admin_user_id', (int) $row['admin_user_id'], (string) $row['token_family']);
        return true;
    }

    private function issuePair(string $principalType, int $principalId, int $sessionVersion, ?string $family = null): array
    {
        $ownsTransaction = !$this->database->inTransaction();
        if ($ownsTransaction) {
            $this->database->beginTransaction();
        }

        try {
            $family ??= bin2hex(random_bytes(16));
            $access = bin2hex(random_bytes(32));
            $refresh = bin2hex(random_bytes(32));
            $ownerColumn = $principalType === 'admin' ? 'admin_user_id' : 'user_id';
            $insert = $this->database->prepare(sprintf(
                'INSERT INTO api_tokens (%s, token_hash, token_type, token_family, session_version, expires_at) VALUES (:owner, :hash, :type, :family, :version, :expires)',
                $ownerColumn
            ));

            foreach ([['token' => $access, 'type' => 'access', 'ttl' => self::ACCESS_TTL], ['token' => $refresh, 'type' => 'refresh', 'ttl' => self::REFRESH_TTL]] as $record) {
                $expires = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
                    ->modify('+' . $record['ttl'] . ' seconds')
                    ->format('Y-m-d H:i:s.u');
                $insert->execute([
                    'owner' => $principalId,
                    'hash' => hash('sha256', $record['token']),
                    'type' => $record['type'],
                    'family' => $family,
                    'version' => $sessionVersion,
                    'expires' => $expires,
                ]);
            }

            if ($ownsTransaction) {
                $this->database->commit();
            }

            return [
                'accessToken' => $access,
                'refreshToken' => $refresh,
                'tokenType' => 'Bearer',
                'expiresIn' => self::ACCESS_TTL,
            ];
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }

    private function rotateRefresh(string $token, string $principalType): ?array
    {
        if (!$this->validTokenFormat($token)) {
            return null;
        }

        $ownerColumn = $principalType === 'admin' ? 'admin_user_id' : 'user_id';
        $table = $principalType === 'admin' ? 'admin_users' : 'users';
        $statusCondition = $principalType === 'admin'
            ? "p.status = 'active'"
            : "p.lifecycle_state = 'active' AND p.email_verified_at IS NOT NULL AND p.deleted_at IS NULL";

        $this->database->beginTransaction();
        try {
            $select = $this->database->prepare(sprintf(
                'SELECT t.id, t.%1$s AS principal_id, t.token_family, t.session_version, t.revoked_at, t.expires_at, p.session_version AS current_version FROM api_tokens t JOIN %2$s p ON p.id = t.%1$s WHERE t.token_hash = :hash AND t.token_type = \'refresh\' AND %3$s FOR UPDATE',
                $ownerColumn,
                $table,
                $statusCondition
            ));
            $select->execute(['hash' => hash('sha256', $token)]);
            $row = $select->fetch();
            if (!is_array($row)) {
                $this->database->commit();
                return null;
            }

            if ($row['revoked_at'] !== null) {
                $this->revokeFamily($ownerColumn, (int) $row['principal_id'], (string) $row['token_family']);
                $this->database->commit();
                return null;
            }

            $expiresAt = new \DateTimeImmutable((string) $row['expires_at'], new \DateTimeZone('UTC'));
            if ($expiresAt->getTimestamp() <= time() || (int) $row['session_version'] !== (int) $row['current_version']) {
                $this->database->prepare('UPDATE api_tokens SET revoked_at = CURRENT_TIMESTAMP(6) WHERE token_family = :family AND ' . $ownerColumn . ' = :owner AND revoked_at IS NULL')
                    ->execute(['family' => $row['token_family'], 'owner' => $row['principal_id']]);
                $this->database->commit();
                return null;
            }

            $this->database->prepare('UPDATE api_tokens SET revoked_at = CURRENT_TIMESTAMP(6) WHERE id = :id')
                ->execute(['id' => $row['id']]);
            $tokens = $this->issuePair($principalType, (int) $row['principal_id'], (int) $row['current_version'], (string) $row['token_family']);
            $this->database->commit();
            return $tokens;
        } catch (\Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }

    private function revokeFamily(string $ownerColumn, int $ownerId, string $family): void
    {
        $this->database->prepare('UPDATE api_tokens SET revoked_at = CURRENT_TIMESTAMP(6) WHERE token_family = :family AND ' . $ownerColumn . ' = :owner AND revoked_at IS NULL')
            ->execute(['family' => $family, 'owner' => $ownerId]);
    }

    private function validTokenFormat(string $token): bool
    {
        return preg_match('/^[a-f0-9]{64}$/D', $token) === 1;
    }
}
