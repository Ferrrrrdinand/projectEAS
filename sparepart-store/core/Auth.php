<?php
/**
 * Autentikasi, Session Management, dan Role-Based Access Control (RBAC)
 */

declare(strict_types=1);

class Auth
{
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['SERVER_PORT'] ?? '') == 443);

            session_set_cookie_params([
                'lifetime' => 0,
                'path'     => '/',
                'secure'   => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
    }

    public static function login(string $username, string $password): bool
    {
        self::startSession();
        $user = Database::fetchOne(
            'SELECT id, name, username, email, password_hash, role, telegram_user_id, is_active
             FROM users WHERE username = ? LIMIT 1',
            [trim($username)]
        );

        if (!$user || (int) $user['is_active'] !== 1) {
            return false;
        }

        if (!password_verify($password, $user['password_hash'])) {
            return false;
        }

        session_regenerate_id(true);
        unset($user['password_hash']);
        $_SESSION['user'] = $user;

        Database::execute('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$user['id']]);
        Logger::audit((int) $user['id'], 'login', 'users', (int) $user['id']);

        return true;
    }

    public static function logout(): void
    {
        self::startSession();
        $userId = $_SESSION['user']['id'] ?? null;
        if ($userId) {
            Logger::audit((int) $userId, 'logout', 'users', (int) $userId);
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    public static function check(): bool
    {
        self::startSession();
        return !empty($_SESSION['user']['id']);
    }

    public static function user(): ?array
    {
        self::startSession();
        return $_SESSION['user'] ?? null;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int) $u['id'] : null;
    }

    public static function hasRole(array $roles): bool
    {
        $u = self::user();
        if (!$u) {
            return false;
        }
        return in_array($u['role'], $roles, true);
    }

    public static function requireLogin(): void
    {
        if (!self::check()) {
            Helper::setFlash('warning', 'Silakan login terlebih dahulu.');
            Helper::redirect('admin/login.php');
        }
    }

    public static function requireRole(array $roles): void
    {
        self::requireLogin();
        if (!self::hasRole($roles)) {
            http_response_code(403);
            Helper::setFlash('danger', 'Anda tidak memiliki hak akses ke halaman tersebut.');
            Helper::redirect('admin/dashboard.php');
        }
    }
}
