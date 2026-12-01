<?php
require_once dirname(__DIR__) . '/core/bootstrap.php';
Auth::requireRole(['owner', 'admin', 'kasir']);

$pageTitle = 'Riwayat Transaksi';
require_once __DIR__ . '/partials/header.php';

$viewId = !empty($_GET['view']) ? (int) $_GET['view'] : null;
$detailTrx = $viewId ? PosService::find($viewId) : null;

$filters = [
    'date_from' => $_GET['date_from'] ?? '',
    'date_to'   => $_GET['date_to'] ?? '',
    'channel'   => $_GET['channel'] ?? '',
    'search'    => $_GET['search'] ?? '',
];
$transactions = PosService::list($filters);
?>

<?php if ($detailTrx): ?>
<div class="card card-dark p-4 mb-4">
    <div class="d-flex justify-content-between align-items-start mb-3">
        <div>
            <h5 class="fw-bold mb-1">Struk Transaksi: <?= Helper::e($detailTrx['invoice_number']) ?></h5>
            <div class="small text-secondary">
                Tanggal: <?= date('d/m/Y H:i', strtotime($detailTrx['transaction_date'])) ?> |
                Kasir: <?= Helper::e($detailTrx['cashier_name']) ?> |
                Channel: <?= $detailTrx['channel'] === 'telegram_bot' ? 'Telegram Bot' : 'POS Web' ?>
            </div>
        </div>
        <div class="d-flex gap-2 no-print">
            <button onclick="window.print()" class="btn btn-sm btn-accent"><i class="bi bi-printer me-1"></i> Cetak Struk</button>
            <a href="<?= Helper::url('admin/transactions.php') ?>" class="btn btn-sm btn-outline-light">Tutup</a>
        </div>
    </div>
    <div class="table-responsive mb-3">
        <table class="table table-dark-custom table-sm align-middle">
            <thead><tr><th>SKU</th><th>Produk</th><th class="text-center">Qty</th><th class="text-end">Harga</th><th class="text-end">Subtotal</th></tr></thead>
            <tbody>
                <?php foreach ($detailTrx['details'] as $d): ?>
                <tr>
                    <td class="small text-secondary"><?= Helper::e($d['sku_snapshot']) ?></td>
                    <td><?= Helper::e($d['product_name_snapshot']) ?></td>
                    <td class="text-center"><?= (int) $d['qty'] ?></td>
                    <td class="text-end"><?= Helper::formatRupiah($d['unit_price']) ?></td>
                    <td class="text-end fw-semibold"><?= Helper::formatRupiah($d['subtotal']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="row justify-content-end">
        <div class="col-md-5 small">
            <div class="d-flex justify-content-between"><span>Subtotal:</span><span><?= Helper::formatRupiah($detailTrx['subtotal']) ?></span></div>
            <div class="d-flex justify-content-between"><span>Diskon:</span><span>-<?= Helper::formatRupiah($detailTrx['discount_amount']) ?></span></div>
            <div class="d-flex justify-content-between"><span>Pajak:</span><span><?= Helper::formatRupiah($detailTrx['tax_amount']) ?></span></div>
            <div class="d-flex justify-content-between fs-6 fw-bold text-warning border-top border-secondary pt-1 mt-1">
                <span>Grand Total:</span><span><?= Helper::formatRupiah($detailTrx['grand_total']) ?></span>
            </div>
            <div class="d-flex justify-content-between"><span>Dibayar:</span><span><?= Helper::formatRupiah($detailTrx['paid_amount']) ?></span></div>
            <div class="d-flex justify-content-between text-success"><span>Kembalian:</span><span><?= Helper::formatRupiah($detailTrx['change_amount']) ?></span></div>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="card card-dark p-3 mb-3 no-print">
    <form method="get" class="row g-2 align-items-end">
        <div class="col-md-3"><label class="form-label small">Cari No. Struk / Pelanggan</label><input type="text" name="search" class="form-control form-control-sm" value="<?= Helper::e($filters['search']) ?>"></div>
        <div class="col-md-2"><label class="form-label small">Dari Tanggal</label><input type="date" name="date_from" class="form-control form-control-sm" value="<?= Helper::e($filters['date_from']) ?>"></div>
        <div class="col-md-2"><label class="form-label small">Sampai Tanggal</label><input type="date" name="date_to" class="form-control form-control-sm" value="<?= Helper::e($filters['date_to']) ?>"></div>
        <div class="col-md-3">
            <label class="form-label small">Channel</label>
            <select name="channel" class="form-select form-select-sm">
                <option value="">Semua</option>
                <option value="pos_web" <?= $filters['channel'] === 'pos_web' ? 'selected' : '' ?>>POS Web</option>
                <option value="telegram_bot" <?= $filters['channel'] === 'telegram_bot' ? 'selected' : '' ?>>Telegram Bot</option>
            </select>
        </div>
        <div class="col-md-2"><button type="submit" class="btn btn-sm btn-accent w-100">Filter</button></div>
    </form>
</div>

<div class="card card-dark p-3 no-print">
    <div class="table-responsive">
        <table class="table table-dark-custom table-hover align-middle mb-0">
            <thead>
                <tr><th>No. Struk</th><th>Tanggal</th><th>Kasir</th><th>Pelanggan</th><th>Channel</th><th class="text-end">Total</th><th>Status</th><th class="text-end">Aksi</th></tr>
            </thead>
            <tbody>
                <?php if (empty($transactions)): ?>
                    <tr><td colspan="8" class="text-center text-secondary py-4">Belum ada transaksi.</td></tr>
                <?php else: foreach ($transactions as $t): ?>
                    <tr>
                        <td class="fw-semibold"><?= Helper::e($t['invoice_number']) ?></td>
                        <td class="small text-secondary"><?= date('d/m/Y H:i', strtotime($t['transaction_date'])) ?></td>
                        <td><?= Helper::e($t['cashier_name']) ?></td>
                        <td class="small"><?= Helper::e($t['customer_name'] ?: 'Umum') ?></td>
                        <td><span class="badge <?= $t['channel'] === 'telegram_bot' ? 'bg-info text-dark' : 'bg-secondary' ?>"><?= $t['channel'] === 'telegram_bot' ? 'Telegram' : 'POS Web' ?></span></td>
                        <td class="text-end fw-semibold"><?= Helper::formatRupiah($t['grand_total']) ?></td>
                        <td><span class="badge bg-success"><?= Helper::e($t['status']) ?></span></td>
                        <td class="text-end"><a href="?view=<?= (int) $t['id'] ?>" class="btn btn-sm btn-outline-light">Detail / Struk</a></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/partials/footer.php'; ?>
