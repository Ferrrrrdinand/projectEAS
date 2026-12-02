<?php
/**
 * ApiAuth.php — Autentikasi REST API memakai API key.
 *
 * Cara client mengirim kunci (pilih salah satu):
 *   1. Header: X-API-Key: <key>
 *   2. Header: Authorization: Bearer <key>
 *
 * Jika kunci salah/kosong, request langsung dihentikan dengan HTTP 401.
 */

declare(strict_types=1);

class ApiAuth
{
    /**
     * Verifikasi kunci API sebelum request diproses lebih lanjut.
     * Dipanggil sekali di awal api/index.php.
     */
    public static function authenticate(): void
    {
        $expected = trim((string) Env::get('API_KEY', ''));

        // Server belum dikonfigurasi: tolak semua request (503 = service belum siap).
        if ($expected === '') {
            self::deny(503, 'API_KEY belum dikonfigurasi di .env');
        }

        $provided = self::readKey();

        // hash_equals() membandingkan dua string dengan waktu konstan,
        // sehingga tidak bisa ditebak lewat analisis waktu (timing attack).
        if ($provided === '' || !hash_equals($expected, $provided)) {
            header('WWW-Authenticate: Bearer realm="sparepart-api"');
            self::deny(401, 'API key tidak valid. Kirim header X-API-Key atau Authorization: Bearer <key>.');
        }

        // Header X-User-Id menandai user mana yang melakukan aksi (untuk audit log).
        $actorHeader = trim((string) ($_SERVER['HTTP_X_USER_ID'] ?? ''));
        if ($actorHeader !== '' && ctype_digit($actorHeader)) {
            Auth::setActor((int) $actorHeader);
        }
    }

    /**
     * Baca kunci API dari header request.
     * Nama header bisa diubah lewat .env (API_KEY_HEADER).
     */
    private static function readKey(): string
    {
        // PHP mengubah nama header menjadi HTTP_X_API_KEY di $_SERVER.
        $headerName = strtoupper(str_replace('-', '_', (string) Env::get('API_KEY_HEADER', 'X-API-Key')));
        $key = $_SERVER['HTTP_' . $headerName] ?? '';

        // Alternatif: header Authorization: Bearer <key>.
        if ($key === '') {
            $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
            if (is_string($authorization) && preg_match('/^Bearer\s+(.+)$/i', trim($authorization), $m)) {
                $key = $m[1];
            }
        }

        return trim((string) $key);
    }

    /** Hentikan request dengan status HTTP dan pesan JSON tertentu. */
    private static function deny(int $status, string $message): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
