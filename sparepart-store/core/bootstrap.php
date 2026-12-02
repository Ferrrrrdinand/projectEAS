<?php
/**
 * bootstrap.php — Titik masuk (bootstrap) aplikasi backend.
 *
 * File ini selalu di-require paling awal oleh REST API (api/index.php) maupun
 * webhook Telegram (bot/webhook.php). Tugasnya hanya menyiapkan "pondasi":
 *   1. Memuat variabel dari file .env ke memori.
 *   2. Memuat konfigurasi aplikasi (config/app.php).
 *   3. Memuat class inti: Database, Logger, Helper, Auth.
 *   4. Mendaftarkan autoloader agar class di folder modules/ otomatis ditemukan.
 *
 * Catatan sintaks:
 *   - `declare(strict_types=1);` memaksa PHP memeriksa tipe data secara ketat,
 *     misal fungsi bertipe int tidak boleh diberi string angka.
 *   - `require_once` = sisipkan file, tetapi hanya sekali walau dipanggil berkali-kali.
 */

declare(strict_types=1);

// 1. Muat loader .env (class Env) lalu bacakan file .env.
require_once dirname(__DIR__) . '/core/Env.php';

// getenv() dipakai agar saat testing/deployment bisa menunjuk file env lain.
$envFile = getenv('ENV_FILE');
Env::load($envFile !== false && $envFile !== '' ? $envFile : dirname(__DIR__) . '/.env');

// 2. Konfigurasi aplikasi. Di dalam config/app.php didefinisikan konstanta
//    ROOT_PATH, BASE_URL, UPLOAD_PATH, dan LOG_PATH.
require_once dirname(__DIR__) . '/config/app.php';

// 3. Class inti yang dipakai hampir di semua tempat.
require_once ROOT_PATH . '/core/Database.php'; // koneksi PDO + helper query
require_once ROOT_PATH . '/core/Logger.php';   // audit log & error log
require_once ROOT_PATH . '/core/Helper.php';   // format rupiah, nomor dokumen, dll.
require_once ROOT_PATH . '/core/Auth.php';     // autentikasi API (X-API-Key)

/**
 * 4. Autoload sederhana untuk folder modules/.
 *
 * PHP akan memanggil closure ini otomatis ketika menemukan class yang belum
 * dikenal (misal `new ProductService()`), lalu mencoba meng-require
 * modules/ProductService.php. Jadi tidak perlu require manual satu per satu.
 */
spl_autoload_register(function (string $className): void {
    $moduleFile = ROOT_PATH . '/modules/' . $className . '.php';
    if (is_file($moduleFile)) {
        require_once $moduleFile;
    }
});
