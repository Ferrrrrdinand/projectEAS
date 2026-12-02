<?php
/**
 * Loader .env sederhana (tanpa dependency Composer).
 * Format: KEY=value, dukung nilai dalam tanda kutip dan komentar baris (#).
 */

declare(strict_types=1);

class Env
{
    /** @var array<string,string> */
    private static array $values = [];
    private static bool $loaded = false;

    public static function load(string $path): void
    {
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;

        if (!is_file($path) || !is_readable($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $pos = strpos($line, '=');
            if ($pos === false) {
                continue;
            }

            $key = trim(substr($line, 0, $pos));
            $value = trim(substr($line, $pos + 1));

            if ($key === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
                continue;
            }

            // Hapus komentar inline hanya jika nilainya tidak dikutip.
            $quoted = (str_starts_with($value, '"') && str_ends_with($value, '"'))
                || (str_starts_with($value, "'") && str_ends_with($value, "'"));

            if ($quoted && strlen($value) >= 2) {
                $value = substr($value, 1, -1);
            } elseif (($hashPos = strpos($value, ' #')) !== false) {
                $value = rtrim(substr($value, 0, $hashPos));
            }

            self::$values[$key] = $value;
            $_ENV[$key] = $value;
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        if (array_key_exists($key, self::$values)) {
            return self::$values[$key];
        }
        $env = getenv($key);
        return $env === false ? $default : (string) $env;
    }

    public static function required(string $key): string
    {
        $value = self::get($key);
        if ($value === null || trim($value) === '') {
            throw new RuntimeException("Konfigurasi wajib '{$key}' belum diisi di file .env");
        }
        return $value;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = self::get($key);
        if ($value === null) {
            return $default;
        }
        return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true);
    }

    public static function int(string $key, int $default = 0): int
    {
        $value = self::get($key);
        return $value === null || $value === '' ? $default : (int) $value;
    }
}
