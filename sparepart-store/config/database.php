<?php
/**
 * Konfigurasi Database MySQL / MariaDB (PDO) — dibaca dari .env
 */

declare(strict_types=1);

return [
    'host'     => Env::get('DB_HOST', '127.0.0.1'),
    'port'     => Env::get('DB_PORT', '3306'),
    'socket'   => Env::get('DB_SOCKET', ''),
    'database' => Env::get('DB_DATABASE', 'sparepart_store'),
    'username' => Env::get('DB_USERNAME', 'root'),
    'password' => Env::get('DB_PASSWORD', ''),
    'charset'  => Env::get('DB_CHARSET', 'utf8mb4'),
];
