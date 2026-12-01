<?php
require_once dirname(__DIR__) . '/core/bootstrap.php';
Auth::requireRole(['owner', 'admin', 'gudang']);

if (Helper::isPost()) {
    Csrf::requireValid();
    try {
        $productId = (int) ($_POST['product_id'] ?? 0);
        $type = $_POST['movement_type'] ?? 'in';
        $qty = (int) ($_POST['qty'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');
        if ($type === 'out') {
            $qty = -abs($qty);
        } elseif ($type === 'in') {
            $qty = abs($qty);
        }
        InventoryService::adjustStock($productId, $type, $qty, $notes ?: 'Penyesuaian manual', (int) Auth::id(), 'manual');
        Helper::setFlash('success', 'Pergerakan stok berhasil dicatat.');
    } catch (Throwable $e) {
        Helper::setFlash('danger', $e->getMessage());
    }
    Helper::redirect('admin/inventory.php');
}

$pageTitle = 'Inventaris & Riwayat Stok';
require_once __DIR__ . '/partials/header.php';
$products  = ProductService::list(['status' => 'active']);
$lowStocks = ProductService::list(['low_stock' => true, 'status' => 'active']);
$movements = InventoryService::listMovements(!empty($_GET['product_id']) ? (int) $_GET['product_id'] : null, 150);
?>

<div class="row g-3 mb-4">
    <div class="col-lg-5">
        <div class="card card-dark p-3 h-100">
            <h6 class="fw-semibold mb-3"><i class="bi bi-sliders text-warning me-2"></i>Penyesuaian Stok Manual</h6>
            <form method="post">
                <?= Csrf::field() ?>
                <div class="mb-2">
                    <label class="form-label small">Produk</label>
                    <select name="product_id" class="form-select form-select-sm" required>
                        <?php foreach ($products as $p): ?>
                            <option value="<?= (int) $p['id'] ?>"><?= Helper::e($p['sku'] . ' - ' . $p['name'] . " (Stok: {$p['stock']})") ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small">Jenis</label>
                        <select name="movement_type" class="form-select form-select-sm">
                            <option value="in">Stok Masuk (+)</option>
                            <option value="out">Stok Keluar (-)</option>
                            <option value="adjustment">Penyesuaian (+/-)</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small">Jumlah</label>
                        <input type="number" name="qty" class="form-control form-control-sm" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small">Catatan</label>
                    <input type="text" name="notes" class="form-control form-control-sm" placeholder="Alasan perubahan stok" required>
                </div>
                <button type="submit" class="btn btn-accent btn-sm w-100">Simpan Perubahan Stok</button>
            </form>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card card-dark p-3 h-100">
            <h6 class="fw-semibold mb-3"><i class="bi bi-exclamation-triangle text-danger me-2"></i>Peringatan Stok Minimum (<?= count($lowStocks) ?>)</h6>
            <div class="table-responsive" style="max-height:240px;">
                <table class="table table-dark-custom table-sm align-middle mb-0">
                    <thead><tr><th>SKU</th><th>Produk</th><th class="text-center">Stok</th><th class="text-center">Min</th></tr></thead>
                    <tbody>
                        <?php if (empty($lowStocks)): ?>
                            <tr><td colspan="4" class="text-center text-secondary py-3">Semua stok aman.</td></tr>
                        <?php else: foreach ($lowStocks as $ls): ?>
                            <tr>
                                <td class="small"><?= Helper::e($ls['sku']) ?></td>
                                <td><?= Helper::e($ls['name']) ?></td>
                                <td class="text-center"><span class="badge bg-danger"><?= (int) $ls['stock'] ?></span></td>
                                <td class="text-center text-secondary"><?= (int) $ls['min_stock'] ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="card card-dark p-3">
    <h6 class="fw-semibold mb-3">Riwayat Perubahan Stok</h6>
    <div class="table-responsive">
        <table class="table table-dark-custom table-hover table-sm align-middle mb-0">
            <thead>
                <tr><th>Waktu</th><th>Produk</th><th>Tipe</th><th class="text-center">Perubahan</th><th class="text-center">Sebelum → Sesudah</th><th>Catatan</th><th>Oleh</th></tr>
            </thead>
            <tbody>
                <?php foreach ($movements as $m): ?>
                <tr>
                    <td class="small text-secondary"><?= date('d/m/Y H:i', strtotime($m['created_at'])) ?></td>
                    <td><div class="small fw-semibold"><?= Helper::e($m['product_name']) ?></div><div class="text-secondary" style="font-size:0.72rem;"><?= Helper::e($m['sku']) ?></div></td>
                    <td><span class="badge bg-secondary"><?= Helper::e($m['movement_type']) ?></span></td>
                    <td class="text-center fw-bold <?= $m['qty_change'] > 0 ? 'text-success' : 'text-danger' ?>"><?= $m['qty_change'] > 0 ? '+' . $m['qty_change'] : $m['qty_change'] ?></td>
                    <td class="text-center small"><?= (int) $m['stock_before'] ?> → <?= (int) $m['stock_after'] ?></td>
                    <td class="small text-secondary"><?= Helper::e($m['notes']) ?></td>
                    <td class="small"><?= Helper::e($m['user_name']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
