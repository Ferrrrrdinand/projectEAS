<?php
/**
 * Proteksi Cross-Site Request Forgery (CSRF)
 */

declare(strict_types=1);

class Csrf
{
    public static function token(): string
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . Helper::e(self::token()) . '">';
    }

    public static function verify(?string $token = null): bool
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $submitted = $token ?? ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (empty($_SESSION['csrf_token']) || empty($submitted)) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], (string) $submitted);
    }

    public static function requireValid(): void
    {
        if (!self::verify()) {
            http_response_code(403);
            die('Token CSRF tidak valid atau sesi telah kedaluwarsa. Silakan muat ulang halaman.');
        }
    }
}
