<?php
/**
 * Konfigurasi Umum Aplikasi
 */

declare(strict_types=1);

define('APP_NAME', 'Sparepart Store Management System');
define('APP_VERSION', '1.0.0');
define('APP_TIMEZONE', 'Asia/Jakarta');

// Sesuaikan BASE_URL jika diletakkan di subfolder, mis. '/sparepart-store' atau '' untuk root domain
define('BASE_URL', '');

define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_PATH', ROOT_PATH . '/uploads');
define('LOG_PATH', ROOT_PATH . '/logs');

date_default_timezone_set(APP_TIMEZONE);

// Pengaturan error reporting (set false di produksi)
define('APP_DEBUG', false);
if (APP_DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
}
