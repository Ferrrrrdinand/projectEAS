<?php
/**
 * Helper Umum: XSS Escape, Format Uang, Nomor Dokumen, Flash Message, Upload
 */

declare(strict_types=1);

class Helper
{
    public static function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function formatRupiah(float|int|string $amount): string
    {
        return 'Rp ' . number_format((float) $amount, 0, ',', '.');
    }

    public static function slugify(string $text): string
    {
        $text = strtolower(trim($text));
        $text = preg_replace('/[^a-z0-9]+/', '-', $text);
        return trim((string) $text, '-') ?: 'item-' . time();
    }

    public static function url(string $path = ''): string
    {
        $base = rtrim(BASE_URL, '/');
        $path = ltrim($path, '/');
        return $base . '/' . $path;
    }

    public static function redirect(string $path): never
    {
        header('Location: ' . self::url($path));
        exit;
    }

    public static function isPost(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    }

    public static function setFlash(string $type, string $message): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    }

    public static function getFlash(): ?array
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (!empty($_SESSION['flash'])) {
            $flash = $_SESSION['flash'];
            unset($_SESSION['flash']);
            return $flash;
        }
        return null;
    }

    public static function getSetting(string $key, string $default = ''): string
    {
        static $cache = null;
        if ($cache === null) {
            $cache = [];
            try {
                $rows = Database::fetchAll('SELECT setting_key, setting_value FROM settings');
                foreach ($rows as $row) {
                    $cache[$row['setting_key']] = (string) ($row['setting_value'] ?? '');
                }
            } catch (Throwable $e) {
                // Abaikan jika tabel belum dibuat
            }
        }
        return $cache[$key] ?? $default;
    }

    public static function generateDocNumber(string $prefix, string $table, string $column): string
    {
        $datePart = date('Ymd');
        $like = $prefix . '-' . $datePart . '-%';
        $row = Database::fetchOne(
            "SELECT {$column} AS doc_no FROM {$table} WHERE {$column} LIKE ? ORDER BY id DESC LIMIT 1",
            [$like]
        );
        $nextSeq = 1;
        if ($row && preg_match('/-(\d+)$/', $row['doc_no'], $m)) {
            $nextSeq = ((int) $m[1]) + 1;
        }
        return sprintf('%s-%s-%04d', $prefix, $datePart, $nextSeq);
    }

    public static function jsonResponse(array $data, int $statusCode = 200): never
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function uploadImage(array $file, string $subDir = 'products'): ?string
    {
        if (empty($file['tmp_name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return null;
        }
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExt, true)) {
            throw new RuntimeException('Format gambar harus JPG, PNG, atau WEBP.');
        }
        if ($file['size'] > 2 * 1024 * 1024) {
            throw new RuntimeException('Ukuran gambar maksimal 2 MB.');
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        $allowedMime = ['image/jpeg', 'image/png', 'image/webp'];
        if (!in_array($mime, $allowedMime, true)) {
            throw new RuntimeException('File gambar tidak valid.');
        }

        $targetDir = UPLOAD_PATH . '/' . $subDir;
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }
        $filename = uniqid($subDir . '_', true) . '.' . $ext;
        $targetPath = $targetDir . '/' . $filename;
        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            throw new RuntimeException('Gagal menyimpan file gambar.');
        }
        return 'uploads/' . $subDir . '/' . $filename;
    }
}
