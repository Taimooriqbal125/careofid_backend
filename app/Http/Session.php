<?php

declare(strict_types=1);

namespace CareOfID\Http;

final class Session
{
    private const IDLE_TTL = 1800;
    private const ABSOLUTE_TTL = 43200;

    public function __construct(private bool $secureCookie = false,private string $cookieName='careofid_user',private string $cookiePath='/')
    {
    }

    public function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        session_name($this->cookieName);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => $this->cookiePath,
            'secure' => $this->secureCookie,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    public function token(): string
    {
        if (!isset($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public function validateToken(string $token): bool
    {
        return isset($_SESSION['_csrf']) && is_string($_SESSION['_csrf']) && hash_equals($_SESSION['_csrf'], $token);
    }

    public function flash(string $key, string $message): void
    {
        $_SESSION['_flash'][$key] = $message;
    }

    public function pullFlash(string $key): ?string
    {
        $message = $_SESSION['_flash'][$key] ?? null;
        unset($_SESSION['_flash'][$key]);
        return is_string($message) ? $message : null;
    }

    public function login(int $userId, int $sessionVersion): void
    {
        session_regenerate_id(true);
        $now = time();
        $_SESSION['auth'] = [
            'user_id' => $userId,
            'session_version' => $sessionVersion,
            'created_at' => $now,
            'last_seen_at' => $now,
        ];
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }

    /** @return array{user_id: int, session_version: int}|null */
    public function authentication(): ?array
    {
        $auth = $_SESSION['auth'] ?? null;
        if (!is_array($auth)) {
            return null;
        }
        $now = time();
        $created = $auth['created_at'] ?? 0;
        $lastSeen = $auth['last_seen_at'] ?? 0;
        if (!is_int($created) || !is_int($lastSeen) || $now - $lastSeen > self::IDLE_TTL || $now - $created > self::ABSOLUTE_TTL) {
            $this->logout();
            return null;
        }
        $_SESSION['auth']['last_seen_at'] = $now;
        return ['user_id' => (int) $auth['user_id'], 'session_version' => (int) $auth['session_version']];
    }

    public function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    public function adminLogin(int $adminId,int $sessionVersion,string $role):void
    {
        session_regenerate_id(true);$now=time();$_SESSION['admin_auth']=['admin_id'=>$adminId,'session_version'=>$sessionVersion,'role'=>$role,'created_at'=>$now,'last_seen_at'=>$now];$_SESSION['_csrf']=bin2hex(random_bytes(32));
    }

    public function adminPending(int $adminId):void{session_regenerate_id(true);$_SESSION=['admin_pending'=>['admin_id'=>$adminId,'created_at'=>time()]];$_SESSION['_csrf']=bin2hex(random_bytes(32));}
    public function adminPendingId():?int{$pending=$_SESSION['admin_pending']??null;if(!is_array($pending)||time()-(int)($pending['created_at']??0)>300)return null;return (int)$pending['admin_id'];}
    public function setMfaEnrollmentSecret(string $secret):void{$_SESSION['mfa_enrollment_secret']=$secret;}
    public function mfaEnrollmentSecret():?string{$value=$_SESSION['mfa_enrollment_secret']??null;return is_string($value)?$value:null;}
    public function setRecoveryCodes(array $codes):void{$_SESSION['mfa_recovery_codes']=$codes;}
    public function takeRecoveryCodes():array{$codes=$_SESSION['mfa_recovery_codes']??[];unset($_SESSION['mfa_recovery_codes']);return is_array($codes)?$codes:[];}

    public function adminAuthentication():?array
    {
        $auth=$_SESSION['admin_auth']??null;if(!is_array($auth))return null;$now=time();$created=$auth['created_at']??0;$last=$auth['last_seen_at']??0;if(!is_int($created)||!is_int($last)||$now-$last>self::IDLE_TTL||$now-$created>self::ABSOLUTE_TTL){$this->logout();return null;}$_SESSION['admin_auth']['last_seen_at']=$now;return ['admin_id'=>(int)$auth['admin_id'],'session_version'=>(int)$auth['session_version'],'role'=>(string)$auth['role']];
    }
}
