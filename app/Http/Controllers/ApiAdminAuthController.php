<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Account\EmailNormalizer;
use CareOfID\Domain\Account\PasswordPolicy;
use CareOfID\Domain\Account\AuthenticatedPasswordChangeService;
use CareOfID\Domain\Admin\AdminMfaService;
use CareOfID\Domain\Admin\AdminLoginService;
use CareOfID\Domain\Admin\AdminRepository;
use CareOfID\Domain\Admin\Totp;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Infrastructure\Security\ApiTokenService;
use CareOfID\Infrastructure\Security\RateLimiter;
use CareOfID\Support\Clock;
use DateInterval;
use DateTimeImmutable;
use PDO;
use Throwable;

final class ApiAdminAuthController
{
    public function __construct(
        private PDO $db,
        private AdminRepository $admins,
        private AdminLoginService $login,
        private AdminMfaService $mfa,
        private Totp $totp,
        private ApiTokenService $tokens,
        private RateLimiter $rateLimiter,
        private Clock $clock,
        private EmailNormalizer $emails,
        private PasswordPolicy $passwords,
        private AuthenticatedPasswordChangeService $passwordChanges,
        private string $mfaEnvironmentKey,
        private string $bootstrapKey
    ) {}

    public function bootstrap(Request $request): Response
    {
        $body = $request->jsonBody();
        $providedKey = $request->header('X-Admin-Bootstrap-Key') ?? '';
        if ($this->bootstrapKey === '' || !hash_equals($this->bootstrapKey, $providedKey)) {
            return Response::apiError('bootstrap_disabled', 'First-time bootstrap is disabled until a valid ADMIN_BOOTSTRAP_KEY is configured.', 403);
        }
        try {
            $email = $this->emails->normalize((string) ($body['email'] ?? ''));
            $name = trim((string) ($body['displayName'] ?? ''));
            $password = (string) ($body['initialPassword'] ?? '');
            if ($name === '' || mb_strlen($name) > 150) throw new \InvalidArgumentException('Enter a display name of 150 characters or fewer.');
            $this->passwords->validate($password);
        } catch (\InvalidArgumentException $e) {
            return Response::apiError('validation_error', $e->getMessage(), 422);
        }

        $this->db->query("SELECT GET_LOCK('careofid_admin_bootstrap', 5)");
        try {
            if ((int) $this->db->query("SELECT COUNT(*) FROM admin_users WHERE role='superadmin'")->fetchColumn() > 0) {
                return Response::apiError('bootstrap_closed', 'A superadministrator already exists.', 409);
            }
            $insert = $this->db->prepare("INSERT INTO admin_users(email_normalized,password_hash,password_changed_at,display_name,role,status) VALUES(:email,:password,CURRENT_TIMESTAMP(6),:name,'superadmin','active')");
            $insert->execute(['email' => $email, 'password' => password_hash($password, PASSWORD_DEFAULT), 'name' => $name]);
            return Response::apiSuccess(['adminId' => (int) $this->db->lastInsertId(), 'message' => 'Superadministrator created. Sign in to enroll MFA.'], 201);
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') return Response::apiError('email_exists', 'An administrator with that email already exists.', 409);
            throw $e;
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('careofid_admin_bootstrap')");
        }
    }

    public function login(Request $request): Response
    {
        $body = $request->jsonBody();
        try { $email = $this->emails->normalize((string) ($body['email'] ?? '')); }
        catch (\InvalidArgumentException) { return $this->badCredentials(); }
        if (!$this->rateLimiter->consume('admin_login', $email . '|' . $request->clientKey(), 5, new DateInterval('PT15M'), $this->clock->now())) {
            return Response::apiError('rate_limited', 'Sign-in is temporarily unavailable. Try again later.', 429);
        }
        $admin = $this->admins->findByEmail($email);
        $valid = is_array($admin) && $admin['status'] === 'active'
            && ($admin['locked_until'] === null || strtotime((string) $admin['locked_until']) <= time())
            && password_verify((string) ($body['password'] ?? ''), $admin['password_hash']);
        if (!$valid) {
            if (is_array($admin)) $this->admins->recordFailure((int) $admin['id']);
            return $this->badCredentials();
        }
        $this->admins->recordSuccess((int) $admin['id']);
        $id = (int) $admin['id'];
        if ($admin['mfa_enabled_at'] === null) {
            $secret = $this->totp->secret();
            $challenge = $this->createChallenge($id, 'enrollment', $this->encryptSecret($secret));
            return Response::apiSuccess(['mfaRequired' => true, 'mfaEnrollmentRequired' => true, 'enrollmentToken' => $challenge], 200);
        }
        return Response::apiSuccess(['mfaRequired' => true, 'mfaEnrollmentRequired' => false, 'challengeToken' => $this->createChallenge($id, 'login')]);
    }

    public function enrollment(Request $request): Response
    {
        $body = $request->jsonBody();
        $challenge = $this->findChallenge((string) ($body['enrollmentToken'] ?? ''), 'enrollment');
        if ($challenge === null) return Response::apiError('invalid_challenge', 'The MFA enrollment token is invalid or expired.', 401);
        $admin = $this->admins->mfaIdentity($challenge['adminId']);
        if ($admin === null || $admin['mfa_enabled_at'] !== null || $challenge['secret'] === null) return Response::apiError('invalid_challenge', 'MFA enrollment is not available for this account.', 409);
        $secret = $this->decryptSecret($challenge['secret']);
        return Response::apiSuccess(['secret' => $secret, 'otpauthUrl' => $this->mfa->uri($secret, $admin['email_normalized'])]);
    }

    public function verifyEnrollment(Request $request): Response
    {
        $body = $request->jsonBody();
        $challenge = $this->consumeChallenge((string) ($body['enrollmentToken'] ?? ''), 'enrollment');
        if ($challenge === null || $challenge['secret'] === null) return Response::apiError('invalid_challenge', 'The MFA enrollment token is invalid or expired.', 401);
        $secret = $this->decryptSecret($challenge['secret']);
        $codes = $this->mfa->enroll($challenge['adminId'], $secret, (string) ($body['code'] ?? ''));
        if ($codes === null) return Response::apiError('invalid_mfa_code', 'The authenticator code is invalid.', 422);
        $admin = $this->admins->mfaIdentity($challenge['adminId']);
        return Response::apiSuccess(['admin' => $this->publicAdmin($admin), 'recoveryCodes' => $codes, 'tokens' => $this->tokens->issueAdminPair($challenge['adminId'], (int) $admin['session_version'])], 200);
    }

    public function verifyMfa(Request $request): Response
    {
        $body = $request->jsonBody();
        $challenge = $this->consumeChallenge((string) ($body['challengeToken'] ?? ''), 'login');
        if ($challenge === null) return Response::apiError('invalid_challenge', 'The MFA challenge token is invalid or expired.', 401);
        if (!$this->mfa->challenge($challenge['adminId'], (string) ($body['code'] ?? ''))) return Response::apiError('invalid_mfa_code', 'The authentication code is invalid or already used.', 422);
        $admin = $this->admins->mfaIdentity($challenge['adminId']);
        return Response::apiSuccess(['admin' => $this->publicAdmin($admin), 'tokens' => $this->tokens->issueAdminPair($challenge['adminId'], (int) $admin['session_version'])]);
    }

    public function me(Request $request): Response
    {
        $admin = $this->authenticatedAdmin($request);
        return $admin === null ? $this->unauthorized() : Response::apiSuccess(['admin' => $this->publicAdmin($admin)]);
    }

    public function refresh(Request $request): Response
    {
        $body = $request->jsonBody();
        $tokens = $this->tokens->rotateAdminRefresh((string) ($body['refreshToken'] ?? ''));
        return $tokens === null ? Response::apiError('invalid_refresh_token', 'The refresh token is invalid, expired, or revoked.', 401) : Response::apiSuccess(['tokens' => $tokens]);
    }

    public function logout(Request $request): Response
    {
        $authorization = trim($request->header('Authorization') ?? '');
        if (preg_match('/^Bearer\s+([a-f0-9]{64})$/iD', $authorization, $m) !== 1 || !$this->tokens->revokeAdminAccess(strtolower($m[1]))) return $this->unauthorized();
        return Response::apiSuccess(['message' => 'Signed out.']);
    }

    public function changePassword(Request $request): Response
    {
        $admin = $this->authenticatedAdmin($request);
        if ($admin === null) return $this->unauthorized();
        $body = $request->jsonBody();
        $newPassword = is_string($body['newPassword'] ?? null) ? $body['newPassword'] : '';
        $confirmation = is_string($body['newPasswordConfirmation'] ?? null) ? $body['newPasswordConfirmation'] : '';
        $currentPassword = is_string($body['currentPassword'] ?? null) ? $body['currentPassword'] : '';
        $result = $this->passwordChanges->changeAdmin((int) $admin['id'], $currentPassword, $newPassword, $confirmation, $request->correlationId, $request->clientIp, $request->userAgent);
        if (!$result->successful) {
            $incorrect = str_contains($result->message, 'Current password is incorrect');
            return Response::apiError($incorrect ? 'current_password_incorrect' : 'validation_error', $result->message, $incorrect ? 403 : 422);
        }
        return Response::apiSuccess(['message' => $result->message, 'reauthenticationRequired' => true]);
    }

    public function regenerateRecoveryCodes(Request $request): Response
    {
        $admin = $this->authenticatedAdmin($request);
        if ($admin === null) return $this->unauthorized();
        $body = $request->jsonBody();
        $currentPassword = is_string($body['currentPassword'] ?? null) ? $body['currentPassword'] : '';
        if (!$this->login->confirm((int) $admin['id'], $currentPassword)) {
            return Response::apiError('current_password_incorrect', 'Administrator password confirmation failed.', 403);
        }
        $code = is_string($body['code'] ?? null) ? $body['code'] : '';
        $codes = $this->mfa->regenerateRecoveryCodes((int) $admin['id'], $code, $request->correlationId, $request->clientIp, $request->userAgent);
        if ($codes === null) {
            return Response::apiError('invalid_mfa_code', 'The authenticator code was invalid or already used.', 422);
        }
        return Response::apiSuccess(['recoveryCodes' => $codes, 'message' => 'Recovery codes regenerated. All previous recovery codes are no longer valid.']);
    }

    private function authenticatedAdmin(Request $request): ?array
    {
        $authorization = trim($request->header('Authorization') ?? '');
        if (preg_match('/^Bearer\s+([a-f0-9]{64})$/iD', $authorization, $m) !== 1) return null;
        return $this->tokens->authenticateAdmin(strtolower($m[1]));
    }

    private function createChallenge(int $adminId, string $purpose, ?string $secret = null): string
    {
        $token = bin2hex(random_bytes(32));
        $expires = (new DateTimeImmutable('now'))->add(new DateInterval('PT10M'))->format('Y-m-d H:i:s.u');
        $this->db->prepare('INSERT INTO admin_api_challenges(admin_user_id,token_hash,purpose,secret_encrypted,expires_at) VALUES(:admin,:hash,:purpose,:secret,:expires)')
            ->execute(['admin' => $adminId, 'hash' => hash('sha256', $token), 'purpose' => $purpose, 'secret' => $secret, 'expires' => $expires]);
        return $token;
    }

    private function consumeChallenge(string $token, string $purpose): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) return null;
        $this->db->beginTransaction();
        try {
            $s = $this->db->prepare('SELECT c.id,c.admin_user_id,c.secret_encrypted FROM admin_api_challenges c JOIN admin_users a ON a.id=c.admin_user_id WHERE c.token_hash=:hash AND c.purpose=:purpose AND c.consumed_at IS NULL AND c.expires_at>CURRENT_TIMESTAMP(6) AND a.status=\'active\' FOR UPDATE');
            $s->execute(['hash' => hash('sha256', $token), 'purpose' => $purpose]);
            $row = $s->fetch();
            if (!is_array($row)) { $this->db->commit(); return null; }
            $this->db->prepare('UPDATE admin_api_challenges SET consumed_at=CURRENT_TIMESTAMP(6) WHERE id=:id')->execute(['id' => $row['id']]);
            $this->db->commit();
            return ['adminId' => (int) $row['admin_user_id'], 'secret' => $row['secret_encrypted']];
        } catch (Throwable $e) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }

    private function findChallenge(string $token, string $purpose): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) return null;
        $s = $this->db->prepare('SELECT c.admin_user_id,c.secret_encrypted FROM admin_api_challenges c JOIN admin_users a ON a.id=c.admin_user_id WHERE c.token_hash=:hash AND c.purpose=:purpose AND c.consumed_at IS NULL AND c.expires_at>CURRENT_TIMESTAMP(6) AND a.status=\'active\' LIMIT 1');
        $s->execute(['hash' => hash('sha256', $token), 'purpose' => $purpose]);
        $row = $s->fetch();
        return is_array($row) ? ['adminId' => (int) $row['admin_user_id'], 'secret' => $row['secret_encrypted']] : null;
    }

    private function encryptSecret(string $secret): string
    {
        $key = hash('sha256', "careofid-admin-mfa\0" . $this->mfaEnvironmentKey, true);
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox($secret, $nonce, $key));
    }

    private function decryptSecret(string $encrypted): string
    {
        $key = hash('sha256', "careofid-admin-mfa\0" . $this->mfaEnvironmentKey, true);
        $data = base64_decode($encrypted, true);
        if ($data === false || strlen($data) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) throw new \RuntimeException('Invalid MFA enrollment secret.');
        $secret = sodium_crypto_secretbox_open(substr($data, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($data, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $key);
        if (!is_string($secret)) throw new \RuntimeException('Unable to decrypt MFA enrollment secret.');
        return $secret;
    }

    private function publicAdmin(?array $admin): array
    {
        if ($admin === null) return [];
        return ['id' => (int) $admin['id'], 'email' => $admin['email_normalized'] ?? $admin['email'] ?? '', 'displayName' => $admin['display_name'] ?? '', 'role' => $admin['role'], 'mfaEnabled' => $admin['mfa_enabled_at'] !== null];
    }

    private function badCredentials(): Response { return Response::apiError('invalid_credentials', 'Invalid administrator credentials.', 401); }
    private function unauthorized(): Response { return Response::apiError('unauthorized', 'A valid administrator bearer access token is required.', 401); }
}
