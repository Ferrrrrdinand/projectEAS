<?php
require_once dirname(__DIR__) . '/core/bootstrap.php';
Auth::requireRole(['owner', 'admin', 'kasir']);

$pageTitle = 'Riwayat Pembayaran';
require_once __DIR__ . '/partials/header.php';

$method = $_GET['method'] ?? '';
$where = '1=1';
$params = [];
if ($method !== '') {
    $where = 'p.payment_method = ?';
    $params[] = $method;
}

$payments = Database::fetchAll(
    "SELECT p.*, t.invoice_number, t.grand_total, u.name AS cashier_name
     FROM payments p
     JOIN transactions t ON t.id = p.transaction_id
     JOIN users u ON u.id = p.created_by
     WHERE {$where}
     ORDER BY p.id DESC
     LIMIT 200",
    $params
);
?>

<div class="card card-dark p-3 mb-3">
    <form method="get" class="row g-2 align-items-end">
        <div class="col-md-4">
            <label class="form-label small">Filter Metode Pembayaran</label>
            <select name="method" class="form-select form-select-sm">
                <option value="">Semua Metode</option>
                <option value="cash" <?= $method === 'cash' ? 'selected' : '' ?>>Tunai (Cash)</option>
                <option value="qris" <?= $method === 'qris' ? 'selected' : '' ?>>QRIS</option>
                <option value="bank_transfer" <?= $method === 'bank_transfer' ? 'selected' : '' ?>>Transfer Bank</option>
                <option value="debit_credit" <?= $method === 'debit_credit' ? 'selected' : '' ?>>Debit / Kredit</option>
            </select>
        </div>
        <div class="col-md-2"><button type="submit" class="btn btn-sm btn-accent w-100">Filter</button></div>
    </form>
</div>

<div class="card card-dark p-3">
    <div class="table-responsive">
        <table class="table table-dark-custom table-hover align-middle mb-0">
            <thead>
                <tr><th>Waktu Bayar</th><th>No. Struk</th><th>Metode</th><th>Referensi</th><th class="text-end">Nominal</th><th>Status</th><th>Kasir</th></tr>
            </thead>
            <tbody>
                <?php if (empty($payments)): ?>
                    <tr><td colspan="7" class="text-center text-secondary py-4">Belum ada data pembayaran.</td></tr>
                <?php else: foreach ($payments as $p): ?>
                    <tr>
                        <td class="small text-secondary"><?= date('d/m/Y H:i', strtotime($p['paid_at'])) ?></td>
                        <td class="fw-semibold"><a href="<?= Helper::url('admin/transactions.php?view=' . (int) $p['transaction_id']) ?>" class="text-warning"><?= Helper::e($p['invoice_number']) ?></a></td>
                        <td><span class="badge bg-dark border border-secondary text-uppercase"><?= Helper::e($p['payment_method']) ?></span></td>
                        <td class="small text-secondary"><?= Helper::e($p['reference_number'] ?: '-') ?></td>
                        <td class="text-end fw-semibold"><?= Helper::formatRupiah($p['amount']) ?></td>
                        <td><span class="badge bg-success"><?= Helper::e($p['status']) ?></span></td>
                        <td class="small"><?= Helper::e($p['cashier_name']) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
