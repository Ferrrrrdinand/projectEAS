<?php
require_once dirname(__DIR__) . '/core/bootstrap.php';
Auth::startSession();

if (Auth::check()) {
    Helper::redirect('admin/dashboard.php');
}

// Jika belum ada user sama sekali, arahkan ke setup awal
try {
    $countRow = Database::fetchOne('SELECT COUNT(*) AS cnt FROM users');
    if ((int) ($countRow['cnt'] ?? 0) === 0) {
        Helper::redirect('admin/setup.php');
    }
} catch (Throwable $e) {
    // Biarkan tampil jika DB belum dikonfigurasi agar pesan error terlihat saat submit
}

$error = '';
if (Helper::isPost()) {
    Csrf::requireValid();
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    if (Auth::login($username, $password)) {
        Helper::redirect('admin/dashboard.php');
    }
    $error = 'Username atau password salah, atau akun tidak aktif.';
}
$flash = Helper::getFlash();
?>
<!DOCTYPE html>
<html lang="id" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — <?= Helper::e(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= Helper::url('assets/css/style.css') ?>" rel="stylesheet">
</head>
<body class="d-flex align-items-center justify-content-center p-3">
    <div class="card card-dark p-4 shadow-lg" style="max-width: 420px; width: 100%;">
        <div class="text-center mb-4">
            <div class="brand-badge mx-auto mb-2" style="width:52px;height:52px;font-size:1.5rem;">
                <i class="bi bi-cpu-fill"></i>
            </div>
            <h4 class="fw-bold mb-0"><?= Helper::e(APP_NAME) ?></h4>
            <p class="text-secondary small">Masuk ke Dashboard &amp; POS</p>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= Helper::e($flash['type']) ?> py-2"><?= Helper::e($flash['message']) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger py-2"><?= Helper::e($error) ?></div>
        <?php endif; ?>

        <form method="post">
            <?= Csrf::field() ?>
            <div class="mb-3">
                <label class="form-label">Username</label>
                <input type="text" name="username" class="form-control" autofocus required>
            </div>
            <div class="mb-4">
                <label class="form-label">Password</label>
                <input type="password" name="password" class="form-control" required>
            </div>
            <button type="submit" class="btn btn-accent w-100 py-2">
                <i class="bi bi-box-arrow-in-right me-1"></i> Masuk
            </button>
        </form>
    </div>
</body>
</html>
