<?php
/**
 * telegram.php — Konfigurasi bot Telegram.
 *
 * bot_token      : token rahasia dari @BotFather (jangan pernah di-commit).
 * bot_username   : username bot, mis. PROJECT_EAS_BOT.
 * webhook_secret : kunci verifikasi header X-Telegram-Bot-Api-Secret-Token.
 * webhook_url    : URL publik endpoint webhook.
 * register_code  : kode rahasia untuk perintah /daftar (naik jadi owner).
 */

declare(strict_types=1);

return [
    'bot_token'      => Env::get('TELEGRAM_BOT_TOKEN', ''),
    'bot_username'   => Env::get('TELEGRAM_BOT_USERNAME', ''),
    'webhook_secret' => Env::get('TELEGRAM_WEBHOOK_SECRET', ''),
    'webhook_url'    => Env::get('TELEGRAM_WEBHOOK_URL', ''),
    'register_code'  => Env::get('TELEGRAM_REGISTER_CODE', ''),
];
