<?php

namespace App\Controllers;

use App\Core\BaseController;
use App\Core\RuntimePaths;
use App\Models\User;

final class AuthController extends BaseController
{
    private const LOGIN_WINDOW_SECONDS = 900;
    private const LOGIN_MAX_FAILURES = 8;

    public function setup(): void
    {
        $email = trim((string) $this->input('email', $this->input('username', '')));
        $name = trim((string) $this->input('displayName', $email));
        $password = (string) $this->input('password', '');
        if (!$email || strlen($password) < 8) $this->fail('Email và mật khẩu tối thiểu 8 ký tự là bắt buộc');
        $user = $this->users()->createFirstAdmin($email, $name, $password);
        $this->audit($user, 'user', 'create', 'Tạo tài khoản quản trị đầu tiên', $user['id']);
        $this->ok($this->users()->publicUser($user));
    }

    public function login(): void
    {
        $login = (string) $this->input('username', $this->input('email', ''));
        if (!$this->updateLoginBucket($login, false)) {
            $this->fail('Đăng nhập sai quá nhiều lần. Vui lòng thử lại sau.', 429);
        }

        try {
            $users = new User();
            $result = $users->login($login, (string) $this->input('password', ''));
            try {
                $this->updateLoginBucket($login, true);
            } catch (\Throwable) {
                error_log('[AUTH_RATE_LIMIT] Unable to clear successful login bucket');
            }
            $this->auditLogin($result['user'], 'read', 'Đăng nhập hệ thống', $result['user']['id']);
            $this->ok($result);
        } catch (\Throwable) {
            $this->auditLogin(null, 'login_failed', 'Đăng nhập thất bại', null, ['login_hash' => hash('sha256', strtolower(trim($login))), 'ip' => $this->clientIp(), 'user_agent' => $this->userAgent()], 'WARN');
            $this->fail('Tài khoản hoặc mật khẩu không đúng', 401);
        }
    }

    public function logout(): void
    {
        $user = $this->user();
        $this->verifyCsrfToken();
        $token = $this->request->bearerToken();
        if ($token) $this->users()->revoke($token);
        $this->destroyPhpSession();
        $this->audit($user, 'user', 'read', 'Đăng xuất hệ thống', $user['id']);
        $this->ok(['loggedOutAt' => date('c')]);
    }

    public function keepAlive(): void
    {
        $user = $this->user();
        $this->verifyCsrfToken();
        $token = $this->request->bearerToken();
        if (!$token) {
            $this->fail('Vui lòng đăng nhập', 401);
        }
        $this->users()->touchSession($token);
        $this->ok(['activeUntil' => date('c', time() + $this->idleTimeoutSeconds()), 'user' => $this->users()->publicUser($user)]);
    }

    public function me(): void
    {
        $this->ok($this->users()->publicUser($this->user()));
    }

    private function updateLoginBucket(string $login, bool $authenticated): bool
    {
        $handle = @fopen($this->loginBucketPath(), 'c+');
        if ($handle === false) {
            throw new \RuntimeException('Login rate limit storage is unavailable');
        }
        try {
            if (!flock($handle, LOCK_EX)) throw new \RuntimeException('Cannot lock login rate limit storage');
            $raw = stream_get_contents($handle);
            if ($raw === false) throw new \RuntimeException('Cannot read login rate limit storage');
            $data = $raw === '' ? [] : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($data)) throw new \RuntimeException('Invalid login rate limit storage');
            $now = time();
            $bucket = array_filter($data, static fn($row) => is_array($row) && (int) ($row['first'] ?? 0) > $now - self::LOGIN_WINDOW_SECONDS);
            $key = $this->loginKey($login);
            if ($authenticated) {
                unset($bucket[$key]);
            } else {
                $row = $bucket[$key] ?? ['count' => 0, 'first' => $now];
                if ((int) ($row['count'] ?? 0) >= self::LOGIN_MAX_FAILURES) return false;
                $row['count'] = (int) ($row['count'] ?? 0) + 1;
                $bucket[$key] = $row;
            }
            $encoded = json_encode($bucket, JSON_THROW_ON_ERROR);
            if (!rewind($handle) || !ftruncate($handle, 0) || fwrite($handle, $encoded) !== strlen($encoded) || !fflush($handle)) {
                throw new \RuntimeException('Cannot save login rate limit storage');
            }
            return true;
        } finally {
            fclose($handle);
        }
    }

    private function loginBucketPath(): string
    {
        return RuntimePaths::cacheRoot() . '/login-rate-limit.json';
    }

    private function loginKey(string $login): string
    {
        return hash('sha256', strtolower(trim($login)) . '|' . $this->clientIp());
    }

    private function auditLogin(?array $user, string $action, string $message, mixed $entityId = null, array $metadata = [], string $level = 'INFO'): void
    {
        try {
            $this->audit($user, 'user', $action, $message, $entityId, $metadata, $level);
        } catch (\Throwable $e) {
            error_log('[AUTH_AUDIT_ERROR] ' . $e->getMessage());
        }
    }

    private function idleTimeoutSeconds(): int
    {
        $config = require BASE_PATH . '/config/app.php';
        return max(2, (int) $config['idle_timeout_seconds']);
    }

    private function destroyPhpSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        $_SESSION = [];
        $params = session_get_cookie_params();
        if (session_name() !== '') {
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'] ?: '/',
                'domain' => $params['domain'] ?? '',
                'secure' => (bool) ($params['secure'] ?? false),
                'httponly' => (bool) ($params['httponly'] ?? true),
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
        }
        @session_destroy();
    }

    private function clientIp(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    }

    private function userAgent(): string
    {
        return substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }
}
