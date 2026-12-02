<?php
/**
 * Helper.php — Kumpulan fungsi bantu (utility) yang dipakai di banyak tempat.
 *
 * Isinya: escape HTML, format rupiah, slug, URL, redirect, flash message,
 * pembacaan setting toko, pembuatan nomor dokumen, respons JSON, dan upload gambar.
 */

declare(strict_types=1);

class Helper
{
    /**
     * Escape teks agar aman ditampilkan di HTML (mencegah XSS).
     * Contoh: "<script>" menjadi "&lt;script&gt;".
     */
    public static function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Format angka menjadi rupiah tanpa desimal.
     * Contoh: 45000.5 => "Rp 45.001".
     */
    public static function formatRupiah(float|int|string $amount): string
    {
        return 'Rp ' . number_format((float) $amount, 0, ',', '.');
    }

    /**
     * Ubah teks menjadi slug ramah URL (huruf kecil, spasi jadi tanda hubung).
     * Bila hasilnya kosong, pakai "item-<timestamp>" sebagai cadangan.
     */
    public static function slugify(string $text): string
    {
        $text = strtolower(trim($text));                 // kecilkan huruf & rapikan spasi
        $text = preg_replace('/[^a-z0-9]+/', '-', $text); // selain huruf/angka jadi '-'
        return trim((string) $text, '-') ?: 'item-' . time();
    }

    /**
     * Bentuk URL lengkap dari path relatif, memakai konstanta BASE_URL.
     */
    public static function url(string $path = ''): string
    {
        $base = rtrim(BASE_URL, '/');
        $path = ltrim($path, '/');
        return $base . '/' . $path;
    }

    /**
     * Redirect (pindah halaman) lalu hentikan eksekusi.
     * Tipe `never` berarti fungsi ini tidak pernah kembali ke pemanggil.
     */
    public static function redirect(string $path): never
    {
        header('Location: ' . self::url($path));
        exit;
    }

    /** Apakah request saat ini memakai metode POST? */
    public static function isPost(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    }

    /**
     * Simpan pesan sekali-tampil (flash message) ke session.
     * Dipakai untuk menampilkan notifikasi sukses/gagal setelah redirect.
     */
    public static function setFlash(string $type, string $message): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    }

    /** Ambil flash message lalu hapus dari session (hanya tampil sekali). */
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

    /**
     * Baca nilai dari tabel `settings` (nama toko, pajak, dsb).
     *
     * Variabel static $cache menyimpan hasil query pertama, sehingga tabel
     * settings hanya dibaca sekali per request (hemat query).
     */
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
                // Diabaikan bila tabel settings belum dibuat (misal saat instalasi awal).
            }
        }
        return $cache[$key] ?? $default;
    }

    /**
     * Buat nomor dokumen berurutan per hari, contoh: INV-20261202-0001.
     *
     * Langkah: ambil nomor terakhir hari ini dengan prefix sama, ambil angka
     * urutnya lewat regex, lalu tambah 1. sprintf('%04d') membuat 4 digit (0001).
     */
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

    /**
     * Kirim respons JSON lalu hentikan skrip.
     * Header Content-Type memberi tahu client (bot/aplikasi) bahwa isinya JSON.
     */
    public static function jsonResponse(array $data, int $statusCode = 200): never
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Simpan file gambar yang di-upload dan kembalikan path relatifnya.
     *
     * Validasi berlapis:
     *   1. Ekstensi file harus jpg/jpeg/png/webp.
     *   2. Ukuran maksimal 2 MB.
     *   3. Tipe MIME asli dicek dengan finfo (bukan hanya dari nama file).
     */
    public static function uploadImage(array $file, string $subDir = 'products'): ?string
    {
        // Tidak ada file / upload gagal: tidak dianggap error, cukup null.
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

        // Pastikan folder tujuan ada, lalu simpan dengan nama unik.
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
