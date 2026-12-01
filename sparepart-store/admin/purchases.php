<?php
require_once dirname(__DIR__) . '/core/bootstrap.php';
Auth::requireRole(['owner', 'admin', 'gudang']);

if (Helper::isPost()) {
    Csrf::requireValid();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'receive') {
            PurchaseService::receive((int) $_POST['purchase_id'], (int) Auth::id());
            Helper::setFlash('success', 'Barang pembelian diterima dan stok otomatis bertambah.');
        } elseif ($action === 'create') {
            $items = json_decode($_POST['items_json'] ?? '[]', true);
            PurchaseService::create((int) $_POST['supplier_id'], $items, (int) Auth::id(), [
                'receive_now'    => !empty($_POST['receive_now']),
                'payment_status' => $_POST['payment_status'] ?? 'unpaid',
                'notes'          => $_POST['notes'] ?? '',
            ]);
            Helper::setFlash('success', 'Transaksi pembelian berhasil dibuat.');
        }
    } catch (Throwable $e) {
        Helper::setFlash('danger', $e->getMessage());
    }
    Helper::redirect('admin/purchases.php');
}

$pageTitle = 'Pembelian & Penerimaan Barang';
require_once __DIR__ . '/partials/header.php';
$purchases = PurchaseService::list();
$suppliers = SupplierService::list(true);
$products  = ProductService::list(['status' => 'active']);
$viewPo    = !empty($_GET['view']) ? PurchaseService::find((int) $_GET['view']) : null;
?>

<?php if ($viewPo): ?>
<div class="card card-dark p-3 mb-3">
    <div class="d-flex justify-content-between align-items-center mb-2">
        <h5 class="mb-0 fw-bold">Detail Pembelian: <?= Helper::e($viewPo['purchase_number']) ?></h5>
        <a href="<?= Helper::url('admin/purchases.php') ?>" class="btn btn-sm btn-outline-light">Tutup</a>
    </div>
    <div class="small text-secondary mb-3">Supplier: <?= Helper::e($viewPo['supplier_name']) ?> | Status: <strong><?= Helper::e($viewPo['status']) ?></strong></div>
    <table class="table table-dark-custom table-sm">
        <thead><tr><th>SKU</th><th>Produk</th><th class="text-center">Qty</th><th class="text-end">Harga Beli</th><th class="text-end">Subtotal</th></tr></thead>
        <tbody>
            <?php foreach ($viewPo['details'] as $d): ?>
            <tr>
                <td class="small"><?= Helper::e($d['sku']) ?></td>
                <td><?= Helper::e($d['product_name']) ?></td>
                <td class="text-center"><?= (int) $d['qty'] ?></td>
                <td class="text-end"><?= Helper::formatRupiah($d['unit_cost']) ?></td>
                <td class="text-end fw-semibold"><?= Helper::formatRupiah($d['subtotal']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<div class="d-flex justify-content-end mb-3">
    <button class="btn btn-accent btn-sm" data-bs-toggle="modal" data-bs-target="#poModal">+ Buat Pembelian (PO)</button>
</div>

<div class="card card-dark p-3">
    <div class="table-responsive">
        <table class="table table-dark-custom table-hover align-middle mb-0">
            <thead>
                <tr><th>No. PO</th><th>Tanggal</th><th>Supplier</th><th>Dibuat Oleh</th><th class="text-end">Total</th><th>Status</th><th class="text-end">Aksi</th></tr>
            </thead>
            <tbody>
                <?php if (empty($purchases)): ?>
                    <tr><td colspan="7" class="text-center text-secondary py-4">Belum ada data pembelian.</td></tr>
                <?php else: foreach ($purchases as $pu): ?>
                    <tr>
                        <td class="fw-semibold"><?= Helper::e($pu['purchase_number']) ?></td>
                        <td class="small text-secondary"><?= date('d/m/Y H:i', strtotime($pu['purchase_date'])) ?></td>
                        <td><?= Helper::e($pu['supplier_name']) ?></td>
                        <td class="small"><?= Helper::e($pu['user_name']) ?></td>
                        <td class="text-end fw-semibold"><?= Helper::formatRupiah($pu['grand_total']) ?></td>
                        <td>
                            <span class="badge <?= $pu['status'] === 'received' ? 'bg-success' : 'bg-warning text-dark' ?>">
                                <?= Helper::e($pu['status']) ?>
                            </span>
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="?view=<?= (int) $pu['id'] ?>" class="btn btn-sm btn-outline-light">Detail</a>
                            <?php if ($pu['status'] === 'ordered'): ?>
                            <form method="post" class="d-inline" onsubmit="return confirm('Konfirmasi penerimaan barang? Stok akan otomatis bertambah.')">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="action" value="receive">
                                <input type="hidden" name="purchase_id" value="<?= (int) $pu['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-success">Terima Barang</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="poModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content" id="poForm">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="items_json" id="poItemsJson">
            <div class="modal-header"><h5 class="modal-title">Buat Pembelian Baru</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small">Supplier *</label>
                        <select name="supplier_id" class="form-select" required>
                            <option value="">-- Pilih Supplier --</option>
                            <?php foreach ($suppliers as $s): ?>
                                <option value="<?= (int) $s['id'] ?>"><?= Helper::e($s['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Status Pembayaran</label>
                        <select name="payment_status" class="form-select">
                            <option value="paid">Lunas</option>
                            <option value="unpaid">Belum Lunas (Hutang)</option>
                            <option value="partial">Sebagian</option>
                        </select>
                    </div>
                </div>

                <div class="row g-2 align-items-end mb-2">
                    <div class="col-md-5">
                        <label class="form-label small">Produk</label>
                        <select id="poProdSelect" class="form-select form-select-sm">
                            <?php foreach ($products as $p): ?>
                                <option value="<?= (int) $p['id'] ?>" data-cost="<?= (float) $p['cost_price'] ?>"><?= Helper::e($p['sku'] . ' - ' . $p['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2"><label class="form-label small">Qty</label><input type="number" id="poQty" class="form-control form-control-sm" value="1" min="1"></div>
                    <div class="col-md-3"><label class="form-label small">Harga Beli</label><input type="number" id="poCost" class="form-control form-control-sm" value="0" min="0"></div>
                    <div class="col-md-2"><button type="button" class="btn btn-sm btn-outline-warning w-100" onclick="addPoItem()">+ Tambah</button></div>
                </div>

                <table class="table table-dark-custom table-sm mb-3">
                    <thead><tr><th>Produk</th><th>Qty</th><th class="text-end">Harga Beli</th><th class="text-end">Subtotal</th><th></th></tr></thead>
                    <tbody id="poItemsBody"></tbody>
                </table>

                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="receive_now" value="1" id="poReceiveNow" checked>
                    <label class="form-check-label small" for="poReceiveNow">Langsung terima barang (otomatis tambah stok sekarang)</label>
                </div>
                <input type="text" name="notes" class="form-control form-control-sm" placeholder="Catatan pembelian (opsional)">
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-accent">Simpan Pembelian</button></div>
        </form>
    </div>
</div>
<script>
let poItems = [];
document.getElementById('poProdSelect').addEventListener('change', (e) => {
    const opt = e.target.selectedOptions[0];
    if (opt) document.getElementById('poCost').value = opt.dataset.cost || 0;
});
function addPoItem() {
    const sel = document.getElementById('poProdSelect');
    const opt = sel.selectedOptions[0];
    if (!opt) return;
    const qty = Math.max(1, parseInt(document.getElementById('poQty').value || 1));
    const cost = Math.max(0, parseFloat(document.getElementById('poCost').value || 0));
    poItems.push({ product_id: parseInt(sel.value), name: opt.text, qty, unit_cost: cost });
    renderPoItems();
}
function renderPoItems() {
    document.getElementById('poItemsBody').innerHTML = poItems.map((it, idx) => `
        <tr>
            <td class="small">${it.name}</td>
            <td>${it.qty}</td>
            <td class="text-end">Rp ${it.unit_cost.toLocaleString('id-ID')}</td>
            <td class="text-end">Rp ${(it.qty * it.unit_cost).toLocaleString('id-ID')}</td>
            <td><button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" onclick="poItems.splice(${idx},1);renderPoItems()">&times;</button></td>
        </tr>
    `).join('');
}
document.getElementById('poForm').addEventListener('submit', (e) => {
    if (poItems.length === 0) { e.preventDefault(); alert('Tambahkan minimal 1 produk!'); return; }
    document.getElementById('poItemsJson').value = JSON.stringify(poItems);
});
</script>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
