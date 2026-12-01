<?php
/**
 * Contoh Konfigurasi Telegram Bot API
 * Salin file ini menjadi telegram.php dan isi token dari @BotFather.
 */

declare(strict_types=1);

return [
    'bot_token'      => getenv('TELEGRAM_BOT_TOKEN') ?: '',
    'webhook_secret' => getenv('TELEGRAM_WEBHOOK_SECRET') ?: '',
    'webhook_url'    => getenv('TELEGRAM_WEBHOOK_URL') ?: '',
];
