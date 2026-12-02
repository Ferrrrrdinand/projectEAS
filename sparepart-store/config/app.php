<?php
/**
 * app.php — Konfigurasi umum aplikasi.
 *
 * define() membuat konstanta global (sekali didefinisikan, tidak bisa diubah).
 * Semua nilai diambil dari .env sehingga kode tidak perlu diubah saat pindah server.
 */

declare(strict_types=1);

// Identitas aplikasi.
define('APP_NAME', Env::get('APP_NAME', 'Sparepart Store Backend'));
define('APP_VERSION', '2.0.0');
define('APP_ENV', Env::get('APP_ENV', 'production'));
define('APP_URL', rtrim((string) Env::get('APP_URL', ''), '/'));
define('APP_TIMEZONE', Env::get('APP_TIMEZONE', 'Asia/Jakarta'));

// BASE_URL dipertahankan untuk kompatibilitas helper lama (Helper::url()).
define('BASE_URL', Env::get('APP_BASE_PATH', ''));

// Lokasi folder penting: root proyek, folder upload gambar, dan folder log.
define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_PATH', ROOT_PATH . '/uploads');
define('LOG_PATH', ROOT_PATH . '/logs');

// Semua date()/time() memakai zona waktu ini (penting untuk nomor dokumen & laporan harian).
date_default_timezone_set(APP_TIMEZONE);

/**
 * Pengaturan error reporting.
 * - Saat APP_DEBUG=true  : semua error ditampilkan (untuk pengembangan).
 * - Saat APP_DEBUG=false : error hanya dicatat ke log (aman untuk produksi,
 *   karena pesan error tidak boleh terlihat oleh pengguna umum).
 */
define('APP_DEBUG', Env::bool('APP_DEBUG', false));
if (APP_DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
}
