<?php
require_once dirname(__DIR__) . '/core/bootstrap.php';
require_once ROOT_PATH . '/bot/TelegramApi.php';
Auth::requireRole(['owner']);

if (Helper::isPost()) {
    Csrf::requireValid();
    $action = $_POST['action'] ?? 'save_settings';
    try {
        if ($action === 'set_webhook') {
            $tg = new TelegramApi();
            $res = $tg->setWebhook();
            if (!empty($res['ok'])) {
                Helper::setFlash('success', 'Webhook Telegram berhasil didaftarkan: ' . ($res['description'] ?? 'OK'));
            } else {
                Helper::setFlash('danger', 'Gagal setWebhook: ' . ($res['description'] ?? 'Periksa token & URL HTTPS di config/telegram.php'));
            }
        } else {
            foreach (($_POST['settings'] ?? []) as $key => $val) {
                Database::execute(
                    'UPDATE settings SET setting_value = ? WHERE setting_key = ?',
                    [trim((string) $val), (string) $key]
                );
            }
            Logger::audit(Auth::id(), 'update_settings', 'settings');
            Helper::setFlash('success', 'Pengaturan berhasil disimpan.');
        }
    } catch (Throwable $e) {
        Helper::setFlash('danger', $e->getMessage());
    }
    Helper::redirect('admin/settings.php');
}

$pageTitle = 'Pengaturan Sistem';
require_once __DIR__ . '/partials/header.php';
$rows = Database::fetchAll('SELECT * FROM settings ORDER BY setting_group, id');
$tgConfig = require ROOT_PATH . '/config/telegram.php';
?>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card card-dark p-3">
            <h6 class="fw-semibold mb-3">Pengaturan Toko, Pajak &amp; POS</h6>
            <form method="post">
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="save_settings">
                <div class="row g-3">
                    <?php foreach ($rows as $r): ?>
                    <div class="col-md-6">
                        <label class="form-label small text-uppercase text-secondary"><?= Helper::e($r['setting_key']) ?></label>
                        <?php if ($r['setting_key'] === 'tax_enabled' || $r['setting_key'] === 'telegram_low_stock_alert'): ?>
                            <select name="settings[<?= Helper::e($r['setting_key']) ?>]" class="form-select form-select-sm">
                                <option value="0" <?= $r['setting_value'] === '0' ? 'selected' : '' ?>>Nonaktif (0)</option>
                                <option value="1" <?= $r['setting_value'] === '1' ? 'selected' : '' ?>>Aktif (1)</option>
                            </select>
                        <?php else: ?>
                            <input type="text" name="settings[<?= Helper::e($r['setting_key']) ?>]" class="form-control form-control-sm" value="<?= Helper::e($r['setting_value']) ?>">
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <button type="submit" class="btn btn-accent mt-3">Simpan Pengaturan</button>
            </form>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card card-dark p-3">
            <h6 class="fw-semibold mb-2"><i class="bi bi-telegram text-info me-2"></i>Integrasi Webhook Telegram</h6>
            <p class="small text-secondary">Konfigurasi token dan URL webhook diatur pada file <code>config/telegram.php</code> agar aman dan tidak terekspos ke browser.</p>
            <ul class="small list-unstyled mb-3">
                <li>Bot Token: <strong><?= !empty($tgConfig['bot_token']) ? 'Terkonfigurasi' : '<span class="text-danger">Belum diisi</span>' ?></strong></li>
                <li>Webhook Secret: <strong><?= !empty($tgConfig['webhook_secret']) ? 'Terkonfigurasi' : '<span class="text-danger">Belum diisi</span>' ?></strong></li>
                <li>Webhook URL: <code class="small"><?= Helper::e($tgConfig['webhook_url'] ?: 'Belum diisi') ?></code></li>
            </ul>
            <form method="post">
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="set_webhook">
                <button type="submit" class="btn btn-outline-info btn-sm w-100">Daftarkan / Refresh Webhook Telegram</button>
            </form>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
