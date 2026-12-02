<?php
/**
 * webhook.php — Endpoint yang dipanggil Telegram setiap ada pesan/klik tombol.
 *
 * Alur kerja:
 *   1. Verifikasi header rahasia (memastikan request benar dari Telegram).
 *   2. Baca body JSON berisi objek "update".
 *   3. Cegah pemrosesan ganda memakai update_id (Telegram bisa mengirim ulang).
 *   4. Catat update ke tabel bot_logs, lalu serahkan ke BotHandler.
 *   5. Selalu balas HTTP 200 agar Telegram tidak mengulang kiriman terus-menerus.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/bootstrap.php';
require_once __DIR__ . '/TelegramApi.php';
require_once __DIR__ . '/BotHandler.php';

$tgConfig = require ROOT_PATH . '/config/telegram.php';
$expectedSecret = (string) ($tgConfig['webhook_secret'] ?? '');

// ---- 1. Verifikasi secret token ----
if ($expectedSecret !== '') {
    $headerSecret = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
    // hash_equals = perbandingan aman dari timing attack.
    if (!hash_equals($expectedSecret, $headerSecret)) {
        http_response_code(403);
        exit('Forbidden');
    }
}

// ---- 2. Baca body ----
// php://input berisi data mentah yang dikirim Telegram (JSON).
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

// Info ringkas untuk log: ID update, pengirim, dan isi pesan/tombol.
$updateId = (int) $update['update_id'];
$fromId = (int) ($update['callback_query']['from']['id'] ?? $update['message']['from']['id'] ?? 0);
$msgText = (string) ($update['callback_query']['data'] ?? $update['message']['text'] ?? '');

try {
    // ---- 3. Cegah duplikasi ----
    $exists = Database::fetchOne('SELECT id FROM bot_logs WHERE update_id = ? LIMIT 1', [$updateId]);
    if ($exists) {
        http_response_code(200);
        exit('Duplicate ignored');
    }

    $userRow = $fromId > 0 ? Database::fetchOne('SELECT id FROM users WHERE telegram_user_id = ? LIMIT 1', [$fromId]) : null;
    // Perintah dianggap perintah bila diawali '/', mis. "/produk 6" -> "/produk".
    $command = str_starts_with($msgText, '/') ? explode(' ', $msgText)[0] : null;

    Database::insert(
        'INSERT INTO bot_logs (update_id, telegram_user_id, user_id, command, message_text, payload_json, response_status)
         VALUES (?, ?, ?, ?, ?, ?, "processing")',
        [$updateId, $fromId, $userRow ? (int) $userRow['id'] : null, $command, $msgText, $rawBody]
    );

    // ---- 4. Proses lewat BotHandler ----
    $handler = new BotHandler();
    $handler->handle($update);

    Database::execute('UPDATE bot_logs SET response_status = "ok" WHERE update_id = ?', [$updateId]);
} catch (Throwable $e) {
    // Error dicatat, tetapi webhook tetap membalas 200 supaya Telegram tidak retry.
    Logger::error('Webhook error: ' . $e->getMessage(), ['update_id' => $updateId]);
    try {
        Database::execute('UPDATE bot_logs SET response_status = "error" WHERE update_id = ?', [$updateId]);
    } catch (Throwable $ignored) {
        // diamkan: kegagalan mencatat status tidak boleh memicu error baru
    }
}

// ---- 5. Balasan wajib ----
http_response_code(200);
echo 'OK';
