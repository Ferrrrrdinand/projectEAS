<?php
/**
 * Logger.php — Pencatatan kejadian (audit log) dan log error.
 *
 * Dua jenis log:
 *   1. Audit log  -> disimpan ke tabel `audit_logs` (siapa melakukan apa).
 *   2. Error log  -> ditulis ke file logs/app.log (untuk debugging).
 *
 * Semua penulisan log dibungkus try/catch supaya kegagalan logging tidak
 * pernah menggagalkan proses bisnis utama.
 */

declare(strict_types=1);

class Logger
{
    /**
     * Catat aksi penting ke tabel audit_logs.
     *
     * @param int|null    $userId    Pelaku aksi
     * @param string      $action    Nama aksi, mis. "create_product"
     * @param string|null $tableName Tabel yang disentuh
     * @param int|null    $recordId  ID baris yang disentuh
     * @param array|null  $oldValues Data sebelum perubahan
     * @param array|null  $newValues Data sesudah perubahan
     */
    public static function audit(
        ?int $userId,
        string $action,
        ?string $tableName = null,
        ?int $recordId = null,
        ?array $oldValues = null,
        ?array $newValues = null
    ): void {
        try {
            // Informasi tambahan dari request (bila ada).
            $ip = $_SERVER['REMOTE_ADDR'] ?? null;
            $ua = isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : null;

            Database::insert(
                'INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values, ip_address, user_agent)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $userId,
                    $action,
                    $tableName,
                    $recordId,
                    // Nilai array diubah menjadi JSON agar bisa disimpan di kolom teks.
                    $oldValues !== null ? json_encode($oldValues, JSON_UNESCAPED_UNICODE) : null,
                    $newValues !== null ? json_encode($newValues, JSON_UNESCAPED_UNICODE) : null,
                    $ip,
                    $ua,
                ]
            );
        } catch (Throwable $e) {
            // Bila audit gagal, catat ke file log sebagai upaya terakhir.
            self::error('Gagal menulis audit_logs: ' . $e->getMessage());
        }
    }

    /**
     * Tulis pesan error ke logs/app.log.
     *
     * FILE_APPEND = tambahkan di akhir file (bukan menimpa).
     * LOCK_EX     = kunci file agar dua request tidak menulis bersamaan.
     * Tanda @ di depan fungsi mematikan pesan warning PHP bila gagal.
     */
    public static function error(string $message, array $context = []): void
    {
        if (!is_dir(LOG_PATH)) {
            @mkdir(LOG_PATH, 0755, true);
        }

        $line = sprintf(
            "[%s] ERROR: %s %s\n",
            date('Y-m-d H:i:s'),
            $message,
            $context ? json_encode($context, JSON_UNESCAPED_UNICODE) : ''
        );

        @file_put_contents(LOG_PATH . '/app.log', $line, FILE_APPEND | LOCK_EX);
    }
}
