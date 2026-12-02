<?php
/**
 * Autentikasi REST API menggunakan API key dari .env.
 * Header: X-API-Key: <key>  atau  Authorization: Bearer <key>
 */

declare(strict_types=1);

class ApiAuth
{
    public static function authenticate(): void
    {
        $expected = trim((string) Env::get('API_KEY', ''));
        if ($expected === '') {
            self::deny(503, 'API_KEY belum dikonfigurasi di .env');
        }

        $provided = self::readKey();
        if ($provided === '' || !hash_equals($expected, $provided)) {
            header('WWW-Authenticate: Bearer realm="sparepart-api"');
            self::deny(401, 'API key tidak valid. Kirim header X-API-Key atau Authorization: Bearer <key>.');
        }

        $actorHeader = trim((string) ($_SERVER['HTTP_X_USER_ID'] ?? ''));
        if ($actorHeader !== '' && ctype_digit($actorHeader)) {
            Auth::setActor((int) $actorHeader);
        }
    }

    private static function readKey(): string
    {
        $headerName = strtoupper(str_replace('-', '_', (string) Env::get('API_KEY_HEADER', 'X-API-Key')));
        $key = $_SERVER['HTTP_' . $headerName] ?? '';

        if ($key === '') {
            $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
            if (is_string($authorization) && preg_match('/^Bearer\s+(.+)$/i', trim($authorization), $m)) {
                $key = $m[1];
            }
        }

        return trim((string) $key);
    }

    private static function deny(int $status, string $message): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
