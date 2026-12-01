<?php
require_once dirname(__DIR__) . '/core/bootstrap.php';
Auth::requireRole(['owner', 'admin', 'kasir', 'gudang']);

if (Helper::isPost()) {
    Csrf::requireValid();
    try {
        ReturnService::create($_POST, (int) Auth::id());
        Helper::setFlash('success', 'Retur barang berhasil diproses.');
        Helper::redirect('admin/returns.php');
    } catch (Throwable $e) {
        Helper::setFlash('danger', $e->getMessage());
        Helper::redirect('admin/returns.php');
    }
}

$pageTitle = 'Retur Penjualan';
require_once __DIR__ . '/partials/header.php';

$searchInvoice = trim($_GET['invoice'] ?? '');
$foundTrx = $searchInvoice !== '' ? PosService::findByInvoice($searchInvoice) : null;
$returns = ReturnService::list();
?>

<div class="card card-dark p-3 mb-3">
    <h6 class="fw-semibold mb-2">Cari Transaksi Asal untuk Retur</h6>
    <form method="get" class="d-flex gap-2">
        <input type="text" name="invoice" class="form-control form-control-sm" placeholder="Masukkan Nomor Struk (mis. INV-20261201-0001)" value="<?= Helper::e($searchInvoice) ?>">
        <button type="submit" class="btn btn-sm btn-accent text-nowrap">Cari Struk</button>
    </form>

    <?php if ($searchInvoice !== '' && !$foundTrx): ?>
        <div class="alert alert-warning mt-3 mb-0 py-2 small">Nomor struk tidak ditemukan.</div>
    <?php elseif ($foundTrx): ?>
        <form method="post" class="mt-3 border-top border-secondary pt-3">
            <?= Csrf::field() ?>
            <input type="hidden" name="transaction_id" value="<?= (int) $foundTrx['id'] ?>">
            <div class="row g-2">
                <div class="col-md-4">
                    <label class="form-label small">Item yang Diretur *</label>
                    <select name="transaction_detail_id" class="form-select form-select-sm" required>
                        <?php foreach ($foundTrx['details'] as $d): ?>
                            <option value="<?= (int) $d['id'] ?>"><?= Helper::e($d['product_name_snapshot']) ?> (Qty beli: <?= (int) $d['qty'] ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small">Qty Retur *</label>
                    <input type="number" name="qty_returned" class="form-control form-control-sm" value="1" min="1" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small">Kondisi Barang</label>
                    <select name="item_condition" class="form-select form-select-sm">
                        <option value="good">Baik (Bisa dijual lagi)</option>
                        <option value="damaged">Rusak Fisik</option>
                        <option value="defective">Cacat Pabrik / Garansi</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small">Dana Dikembalikan (Rp)</label>
                    <input type="number" name="refund_amount" class="form-control form-control-sm" value="0" min="0" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small">Metode Pengembalian</label>
                    <select name="refund_method" class="form-select form-select-sm">
                        <option value="cash">Tunai</option>
                        <option value="bank_transfer">Transfer Bank</option>
                        <option value="qris">QRIS</option>
                        <option value="store_credit">Tukar Barang / Store Credit</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small">Alasan Retur *</label>
                    <input type="text" name="reason" class="form-control form-control-sm" required>
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="restock" value="1" id="restockCheck" checked>
                        <label class="form-check-label small" for="restockCheck">Kembalikan ke stok (jika kondisi baik)</label>
                    </div>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-sm btn-danger">Proses Retur</button>
                </div>
            </div>
        </form>
    <?php endif; ?>
</div>

<div class="card card-dark p-3">
    <h6 class="fw-semibold mb-3">Riwayat Retur Barang</h6>
    <div class="table-responsive">
        <table class="table table-dark-custom table-hover table-sm align-middle mb-0">
            <thead>
                <tr><th>No. Retur</th><th>No. Struk</th><th>Produk</th><th class="text-center">Qty</th><th>Kondisi</th><th class="text-end">Refund</th><th>Alasan</th><th>Tanggal</th></tr>
            </thead>
            <tbody>
                <?php if (empty($returns)): ?>
                    <tr><td colspan="8" class="text-center text-secondary py-4">Belum ada data retur.</td></tr>
                <?php else: foreach ($returns as $r): ?>
                    <tr>
                        <td class="fw-semibold small"><?= Helper::e($r['return_number']) ?></td>
                        <td class="small text-warning"><?= Helper::e($r['invoice_number']) ?></td>
                        <td class="small"><?= Helper::e($r['product_name']) ?></td>
                        <td class="text-center"><?= (int) $r['qty_returned'] ?></td>
                        <td><span class="badge bg-secondary"><?= Helper::e($r['item_condition']) ?></span></td>
                        <td class="text-end fw-semibold"><?= Helper::formatRupiah($r['refund_amount']) ?></td>
                        <td class="small text-secondary"><?= Helper::e($r['reason']) ?></td>
                        <td class="small text-secondary"><?= date('d/m/Y', strtotime($r['return_date'])) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
