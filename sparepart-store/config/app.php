<?php
/**
 * Konfigurasi Umum Aplikasi
 */

declare(strict_types=1);

define('APP_NAME', Env::get('APP_NAME', 'Sparepart Store Backend'));
define('APP_VERSION', '2.0.0');
define('APP_ENV', Env::get('APP_ENV', 'production'));
define('APP_URL', rtrim((string) Env::get('APP_URL', ''), '/'));
define('APP_TIMEZONE', Env::get('APP_TIMEZONE', 'Asia/Jakarta'));

// BASE_URL dipertahankan untuk kompatibilitas helper lama.
define('BASE_URL', Env::get('APP_BASE_PATH', ''));

define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_PATH', ROOT_PATH . '/uploads');
define('LOG_PATH', ROOT_PATH . '/logs');

date_default_timezone_set(APP_TIMEZONE);

// Pengaturan error reporting (APP_DEBUG=false di produksi)
define('APP_DEBUG', Env::bool('APP_DEBUG', false));
if (APP_DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
}
