<?php
/**
 * index.php — Halaman akar backend.
 *
 * Aplikasi ini backend-only: tidak ada tampilan HTML. Saat alamat utama dibuka,
 * server hanya mengembalikan JSON berisi identitas layanan dan daftar endpoint
 * utama, sehingga mudah dicek apakah aplikasi hidup.
 */

declare(strict_types=1);

// Muat semua pondasi (env, config, database, helper, autoload modules).
require_once __DIR__ . '/core/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
http_response_code(200);

// json_encode mengubah array PHP menjadi teks JSON untuk client.
echo json_encode([
    'ok'        => true,
    'service'   => APP_NAME . ' API',
    'version'   => APP_VERSION,
    'docs'      => 'Lihat README.md',
    'endpoints' => [
        'health'  => '/api/health',
        'api'     => '/api/{resource}',
        'webhook' => '/bot/webhook.php',
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
