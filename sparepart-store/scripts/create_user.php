<?php
/**
 * create_user.php — Membuat user baru atau menautkan Telegram ID lewat CLI.
 *
 * Contoh pemakaian:
 *   php scripts/create_user.php --name="Budi" --username=budi --password=rahasia123 --role=owner --telegram-id=123456789
 *   php scripts/create_user.php --username=budi --telegram-id=123456789   (hanya menautkan Telegram ID)
 *
 * Catatan: user yang dibuat di sini bisa langsung memakai bot Telegram karena
 * `telegram_user_id`-nya sudah terdaftar.
 */

declare(strict_types=1);

// Tolak akses lewat browser.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Script ini hanya boleh dijalankan dari CLI.\n");
}

require_once dirname(__DIR__) . '/core/bootstrap.php';

// getopt membaca opsi CLI. Tanda titik dua (:) berarti opsi tersebut butuh nilai.
$options = getopt('', ['name:', 'username:', 'password:', 'role:', 'telegram-id:', 'inactive']);
$username = trim((string) ($options['username'] ?? ''));

if ($username === '') {
    fwrite(STDERR, "Wajib: --username. Contoh: php scripts/create_user.php --name=Budi --username=budi --password=rahasia123 --role=owner --telegram-id=123456789\n");
    exit(1);
}

// Cek apakah username sudah dipakai: kalau ada, script akan meng-update.
$existing = Database::fetchOne('SELECT * FROM users WHERE username = ? LIMIT 1', [$username]);

// Role harus salah satu dari 4 nilai ENUM di database.
$role = (string) ($options['role'] ?? ($existing['role'] ?? 'kasir'));
if (!in_array($role, ['owner', 'admin', 'kasir', 'gudang'], true)) {
    fwrite(STDERR, "Role tidak valid. Pilih: owner, admin, kasir, gudang.\n");
    exit(1);
}

$telegramId = isset($options['telegram-id']) ? (int) $options['telegram-id'] : null;
$isActive = isset($options['inactive']) ? 0 : 1; // flag --inactive membuat akun nonaktif

if ($existing) {
    // ---------- MODE UPDATE ----------
    // Password lama dipertahankan bila --password tidak dikirim.
    $passwordHash = $existing['password_hash'];
    if (!empty($options['password'])) {
        $passwordHash = password_hash((string) $options['password'], PASSWORD_DEFAULT);
    }

    Database::execute(
        'UPDATE users SET name = ?, password_hash = ?, role = ?, telegram_user_id = ?, is_active = ? WHERE id = ?',
        [
            (string) ($options['name'] ?? $existing['name']),
            $passwordHash,
            $role,
            $telegramId ?? $existing['telegram_user_id'],
            $isActive,
            $existing['id'],
        ]
    );
    echo "User diperbarui: {$username} (id {$existing['id']})\n";
    exit(0);
}

// ---------- MODE INSERT ----------
// User baru wajib punya password (minimal 6 karakter) dan nama.
if (empty($options['password']) || strlen((string) $options['password']) < 6) {
    fwrite(STDERR, "User baru wajib punya --password minimal 6 karakter.\n");
    exit(1);
}
if (empty($options['name'])) {
    fwrite(STDERR, "User baru wajib punya --name.\n");
    exit(1);
}

$id = Database::insert(
    'INSERT INTO users (name, username, password_hash, role, telegram_user_id, is_active)
     VALUES (?, ?, ?, ?, ?, ?)',
    [
        trim((string) $options['name']),
        $username,
        password_hash((string) $options['password'], PASSWORD_DEFAULT),
        $role,
        $telegramId,
        $isActive,
    ]
);

echo "User dibuat: {$username} (id {$id})\n";
