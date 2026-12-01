<?php
/**
 * Endpoint HTTPS Webhook Telegram Bot
 * Menerima update JSON dari Telegram, memverifikasi Secret Token, dan mencegah duplikasi update_id.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/bootstrap.php';
require_once __DIR__ . '/TelegramApi.php';
require_once __DIR__ . '/BotHandler.php';

$tgConfig = require ROOT_PATH . '/config/telegram.php';
$expectedSecret = (string) ($tgConfig['webhook_secret'] ?? '');

// Verifikasi Secret Token jika dikonfigurasi
if ($expectedSecret !== '') {
    $headerSecret = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
    if (!hash_equals($expectedSecret, $headerSecret)) {
        http_response_code(403);
        exit('Forbidden');
    }
}

$rawBody = file_get_contents('php://input');
if (!$rawBody) {
    http_response_code(200);
    exit('OK');
}

$update = json_decode($rawBody, true);
if (!is_array($update) || empty($update['update_id'])) {
    http_response_code(200);
    exit('OK');
}

$updateId = (int) $update['update_id'];
$fromId = (int) ($update['callback_query']['from']['id'] ?? $update['message']['from']['id'] ?? 0);
$msgText = (string) ($update['callback_query']['data'] ?? $update['message']['text'] ?? '');

// Cegah proses ganda jika Telegram mengirim ulang webhook dengan update_id yang sama
try {
    $exists = Database::fetchOne('SELECT id FROM bot_logs WHERE update_id = ? LIMIT 1', [$updateId]);
    if ($exists) {
        http_response_code(200);
        exit('Duplicate ignored');
    }

    $userRow = $fromId > 0 ? Database::fetchOne('SELECT id FROM users WHERE telegram_user_id = ? LIMIT 1', [$fromId]) : null;
    $command = str_starts_with($msgText, '/') ? explode(' ', $msgText)[0] : null;

    Database::insert(
        'INSERT INTO bot_logs (update_id, telegram_user_id, user_id, command, message_text, payload_json, response_status)
         VALUES (?, ?, ?, ?, ?, ?, "processing")',
        [$updateId, $fromId, $userRow ? (int) $userRow['id'] : null, $command, $msgText, $rawBody]
    );

    $handler = new BotHandler();
    $handler->handle($update);

    Database::execute('UPDATE bot_logs SET response_status = "ok" WHERE update_id = ?', [$updateId]);
} catch (Throwable $e) {
    Logger::error('Webhook error: ' . $e->getMessage(), ['update_id' => $updateId]);
    try {
        Database::execute('UPDATE bot_logs SET response_status = "error" WHERE update_id = ?', [$updateId]);
    } catch (Throwable $ignored) {
    }
}

http_response_code(200);
echo 'OK';
