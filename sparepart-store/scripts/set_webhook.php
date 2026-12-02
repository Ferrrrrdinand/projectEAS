<?php
/**
 * set_webhook.php — Mendaftarkan (atau memperbarui) URL webhook bot ke Telegram.
 *
 * Jalankan dari terminal hosting:
 *   php scripts/set_webhook.php
 *
 * Script ini memakai TelegramApi::setWebhook() yang mengirim
 * allowed_updates = ["message", "callback_query"]. Tanpa callback_query,
 * tombol inline di bot tidak akan pernah berfungsi.
 */

declare(strict_types=1);

// Pengaman: script hanya boleh dijalankan dari command line, bukan dari browser.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Script ini hanya boleh dijalankan dari CLI.\n");
}

require_once dirname(__DIR__) . '/core/bootstrap.php';
require_once ROOT_PATH . '/bot/TelegramApi.php';

$api = new TelegramApi();
$result = $api->setWebhook();

// Tampilkan balasan Telegram dalam format JSON yang mudah dibaca.
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;

// exit code 0 = sukses, 1 = gagal (berguna untuk skrip otomatis / CI).
exit(($result['ok'] ?? false) ? 0 : 1);
