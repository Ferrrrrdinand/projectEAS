<?php
/**
 * Env.php — Pembaca file .env tanpa library Composer.
 *
 * Format file yang didukung:
 *   KEY=value
 *   KEY="value dengan spasi"
 *   KEY=value  # komentar setelah tanda pagar
 *   # baris komentar penuh
 *
 * Semua nilai disimpan di properti static $values sehingga bisa dibaca
 * lewat Env::get(), Env::required(), Env::bool(), dan Env::int().
 */

declare(strict_types=1);

class Env
{
    /** @var array<string,string> Pasangan key => value hasil parsing .env */
    private static array $values = [];

    /** Penanda agar file .env tidak dibaca dua kali. */
    private static bool $loaded = false;

    /**
     * Baca file .env dan simpan isinya ke memori.
     *
     * @param string $path Lokasi file .env
     */
    public static function load(string $path): void
    {
        // Jika sudah pernah dimuat, hentikan (mencegah parsing ganda).
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;

        // File tidak ada / tidak bisa dibaca: berhenti diam-diam.
        if (!is_file($path) || !is_readable($path)) {
            return;
        }

        // file() membaca file menjadi array baris.
        // FILE_IGNORE_NEW_LINES menghapus "\n", FILE_SKIP_EMPTY_LINES melewati baris kosong.
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

        foreach ($lines as $line) {
            $line = trim($line);

            // Lewati baris kosong dan baris komentar yang diawali '#'.
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            // Cari tanda '=' pertama; jika tidak ada, baris tidak valid.
            $pos = strpos($line, '=');
            if ($pos === false) {
                continue;
            }

            // Potong menjadi nama variabel (kiri '=') dan nilai (kanan '=').
            $key = trim(substr($line, 0, $pos));
            $value = trim(substr($line, $pos + 1));

            // Nama variabel hanya boleh huruf, angka, dan garis bawah.
            if ($key === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
                continue;
            }

            // Cek apakah nilai dibungkus tanda kutip ganda atau tunggal.
            $quoted = (str_starts_with($value, '"') && str_ends_with($value, '"'))
                || (str_starts_with($value, "'") && str_ends_with($value, "'"));

            if ($quoted && strlen($value) >= 2) {
                // Buang tanda kutip pembuka dan penutup.
                $value = substr($value, 1, -1);
            } elseif (($hashPos = strpos($value, ' #')) !== false) {
                // Nilai tanpa kutip: buang komentar setelah ' #'.
                $value = rtrim(substr($value, 0, $hashPos));
            }

            self::$values[$key] = $value;
            $_ENV[$key] = $value; // supaya konsisten dengan cara baca PHP standar
        }
    }

    /**
     * Ambil nilai konfigurasi. Urutan pencarian: hasil .env, lalu environment OS.
     */
    public static function get(string $key, ?string $default = null): ?string
    {
        if (array_key_exists($key, self::$values)) {
            return self::$values[$key];
        }
        $env = getenv($key);
        return $env === false ? $default : (string) $env;
    }

    /**
     * Ambil nilai yang wajib ada. Jika kosong, lempar exception agar error
     * konfigurasi cepat terlihat (fail fast).
     */
    public static function required(string $key): string
    {
        $value = self::get($key);
        if ($value === null || trim($value) === '') {
            throw new RuntimeException("Konfigurasi wajib '{$key}' belum diisi di file .env");
        }
        return $value;
    }

    /**
     * Baca nilai sebagai boolean: "1", "true", "yes", "on" dianggap true.
     */
    public static function bool(string $key, bool $default = false): bool
    {
        $value = self::get($key);
        if ($value === null) {
            return $default;
        }
        return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * Baca nilai sebagai integer dengan nilai cadangan bila kosong.
     */
    public static function int(string $key, int $default = 0): int
    {
        $value = self::get($key);
        return $value === null || $value === '' ? $default : (int) $value;
    }
}
