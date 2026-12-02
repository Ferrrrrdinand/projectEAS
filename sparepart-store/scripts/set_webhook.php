<?php
/**
 * Daftarkan / refresh webhook Telegram.
 * Jalankan dari terminal hosting: php scripts/set_webhook.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Script ini hanya boleh dijalankan dari CLI.\n");
}

require_once dirname(__DIR__) . '/core/bootstrap.php';
require_once ROOT_PATH . '/bot/TelegramApi.php';

$api = new TelegramApi();
$result = $api->setWebhook();

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
exit(($result['ok'] ?? false) ? 0 : 1);
