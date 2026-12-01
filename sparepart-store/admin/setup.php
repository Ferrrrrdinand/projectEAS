<?php
require_once dirname(__DIR__) . '/core/bootstrap.php';
Auth::startSession();

// Hanya aktif jika belum ada user sama sekali di database
$countRow = Database::fetchOne('SELECT COUNT(*) AS cnt FROM users');
if ((int) ($countRow['cnt'] ?? 0) > 0) {
    Helper::redirect('admin/login.php');
}

$error = '';
if (Helper::isPost()) {
    Csrf::requireValid();
    $name = trim($_POST['name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '') ?: null;
    $password = $_POST['password'] ?? '';
    $tgId = trim($_POST['telegram_user_id'] ?? '') ?: null;

    if ($name === '' || $username === '' || strlen($password) < 8) {
        $error = 'Nama, username, dan password (min. 8 karakter) wajib diisi.';
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        Database::insert(
            'INSERT INTO users (name, username, email, password_hash, role, telegram_user_id, is_active)
             VALUES (?, ?, ?, ?, "owner", ?, 1)',
            [$name, $username, $email, $hash, $tgId]
        );
        Helper::setFlash('success', 'Akun Owner berhasil dibuat! Silakan login.');
        Helper::redirect('admin/login.php');
    }
}
?>
<!DOCTYPE html>
<html lang="id" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup Awal Owner — <?= Helper::e(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?= Helper::url('assets/css/style.css') ?>" rel="stylesheet">
</head>
<body class="d-flex align-items-center justify-content-center p-3">
    <div class="card card-dark p-4 shadow-lg" style="max-width: 460px; width: 100%;">
        <h4 class="fw-bold mb-1">Setup Awal Sistem</h4>
        <p class="text-secondary small mb-3">Buat akun <strong>Owner</strong> pertama untuk mengelola toko.</p>
        <?php if ($error): ?>
            <div class="alert alert-danger py-2"><?= Helper::e($error) ?></div>
        <?php endif; ?>
        <form method="post">
            <?= Csrf::field() ?>
            <div class="mb-3">
                <label class="form-label">Nama Lengkap</label>
                <input type="text" name="name" class="form-control" required>
            </div>
            <div class="mb-3">
                <label class="form-label">Username</label>
                <input type="text" name="username" class="form-control" required>
            </div>
            <div class="mb-3">
                <label class="form-label">Email (Opsional)</label>
                <input type="email" name="email" class="form-control">
            </div>
            <div class="mb-3">
                <label class="form-label">Telegram User ID (Opsional)</label>
                <input type="number" name="telegram_user_id" class="form-control" placeholder="Contoh: 123456789">
            </div>
            <div class="mb-4">
                <label class="form-label">Password (min. 8 karakter)</label>
                <input type="password" name="password" class="form-control" minlength="8" required>
            </div>
            <button type="submit" class="btn btn-accent w-100 py-2">Buat Akun Owner</button>
        </form>
    </div>
</body>
</html>
