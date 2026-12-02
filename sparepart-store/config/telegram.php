<?php
/**
 * Konfigurasi Telegram Bot API — dibaca dari .env
 */

declare(strict_types=1);

return [
    'bot_token'      => Env::get('TELEGRAM_BOT_TOKEN', ''),
    'bot_username'   => Env::get('TELEGRAM_BOT_USERNAME', ''),
    'webhook_secret' => Env::get('TELEGRAM_WEBHOOK_SECRET', ''),
    'webhook_url'    => Env::get('TELEGRAM_WEBHOOK_URL', ''),
    'register_code'  => Env::get('TELEGRAM_REGISTER_CODE', ''),
];
