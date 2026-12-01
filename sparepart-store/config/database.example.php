<?php
/**
 * Contoh Konfigurasi Database MySQL / MariaDB (PDO)
 * Salin file ini menjadi database.php dan isi kredensial Anda.
 */

declare(strict_types=1);

return [
    'host'     => getenv('DB_HOST') ?: '127.0.0.1',
    'port'     => getenv('DB_PORT') ?: '3306',
    'database' => getenv('DB_NAME') ?: 'sparepart_store',
    'username' => getenv('DB_USER') ?: 'root',
    'password' => getenv('DB_PASS') ?: '',
    'charset'  => 'utf8mb4',
];
