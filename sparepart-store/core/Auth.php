<?php
/**
 * Auth.php — Menyimpan "siapa pelaku" (actor) pada request yang sedang berjalan.
 *
 * REST API tidak memakai session/login seperti aplikasi web, jadi identitas
 * pelaku dikirim dari luar lewat header `X-User-Id` dan disimpan di sini.
 * Nilainya dipakai untuk mengisi kolom `created_by`/`user_id` di tabel dan
 * untuk mencatat audit log.
 */

declare(strict_types=1);

class Auth
{
    /** @var int|null ID user yang sedang melakukan aksi (null = sistem/anonymous). */
    private static ?int $actorId = null;

    /**
     * Tetapkan pelaku. Nilai <= 0 atau null dianggap tidak ada pelaku.
     */
    public static function setActor(?int $userId): void
    {
        self::$actorId = $userId !== null && $userId > 0 ? $userId : null;
    }

    /** Ambil ID pelaku yang sedang aktif. */
    public static function id(): ?int
    {
        return self::$actorId;
    }
}
