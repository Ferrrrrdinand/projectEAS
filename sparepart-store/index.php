<?php
/**
 * Titik masuk backend. Tidak ada tampilan/frontend di aplikasi ini.
 * Semua akses data melalui REST API (/api/...) dan webhook Telegram (/bot/webhook.php).
 */

declare(strict_types=1);

require_once __DIR__ . '/core/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
http_response_code(200);

echo json_encode([
    'ok'      => true,
    'service' => APP_NAME . ' API',
    'version' => APP_VERSION,
    'docs'    => 'Lihat README.md',
    'endpoints' => [
        'health'  => '/api/health',
        'api'     => '/api/{resource}',
        'webhook' => '/bot/webhook.php',
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
