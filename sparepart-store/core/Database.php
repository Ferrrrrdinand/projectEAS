<?php
/**
 * Database.php — Pembungkus tunggal (singleton) koneksi database MySQL via PDO.
 *
 * Kenapa singleton? Agar seluruh aplikasi memakai SATU koneksi yang sama,
 * tidak membuka koneksi baru di setiap pemanggilan fungsi.
 *
 * PDO (PHP Data Objects) dipakai karena mendukung prepared statement,
 * yaitu query dengan placeholder "?" sehingga aman dari SQL Injection.
 */

declare(strict_types=1);

class Database
{
    /** @var PDO|null Koneksi yang disimpan selama request berjalan. */
    private static ?PDO $instance = null;

    /**
     * Ambil (atau buat) koneksi PDO.
     *
     * DSN = alamat database. Bisa lewat socket Unix (lebih cepat di shared
     * hosting) atau lewat host:port biasa.
     */
    public static function getInstance(): PDO
    {
        if (self::$instance === null) {
            // Konfigurasi diambil dari config/database.php yang membaca .env.
            $cfg = require ROOT_PATH . '/config/database.php';
            $socket = trim((string) ($cfg['socket'] ?? ''));

            $dsn = $socket !== ''
                ? sprintf('mysql:unix_socket=%s;dbname=%s;charset=%s', $socket, $cfg['database'], $cfg['charset'] ?? 'utf8mb4')
                : sprintf(
                    'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                    $cfg['host'],
                    $cfg['port'],
                    $cfg['database'],
                    $cfg['charset'] ?? 'utf8mb4'
                );

            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,  // error DB jadi exception
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,        // hasil query berupa array asosiatif
                PDO::ATTR_EMULATE_PREPARES   => false,                   // gunakan prepared statement asli MySQL
            ];

            self::$instance = new PDO($dsn, $cfg['username'], $cfg['password'], $options);
        }

        return self::$instance;
    }

    /**
     * Jalankan SELECT yang mengembalikan banyak baris.
     *
     * @param string $sql    Query dengan placeholder "?"
     * @param array  $params Nilai pengganti placeholder, berurutan
     * @return array<int,array<string,mixed>>
     */
    public static function fetchAll(string $sql, array $params = []): array
    {
        $stmt = self::getInstance()->prepare($sql); // siapkan query
        $stmt->execute($params);                    // isi placeholder & jalankan
        return $stmt->fetchAll();
    }

    /**
     * Jalankan SELECT yang hanya butuh satu baris (misal cari user by id).
     * Mengembalikan null bila tidak ada baris.
     */
    public static function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = self::getInstance()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Jalankan INSERT/UPDATE/DELETE lalu kembalikan jumlah baris terpengaruh.
     */
    public static function execute(string $sql, array $params = []): int
    {
        $stmt = self::getInstance()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    /**
     * Jalankan INSERT dan kembalikan ID baris baru (auto increment).
     */
    public static function insert(string $sql, array $params = []): int
    {
        $pdo = self::getInstance();
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $pdo->lastInsertId();
    }
}
