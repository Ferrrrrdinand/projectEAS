<?php
require_once dirname(__DIR__) . '/core/bootstrap.php';
Auth::requireRole(['owner', 'admin', 'gudang']);

if (Helper::isPost()) {
    Csrf::requireValid();
    try {
        $items = [];
        foreach (($_POST['physical_stock'] ?? []) as $prodId => $phys) {
            if ($phys === '') continue;
            $items[] = [
                'product_id'     => (int) $prodId,
                'physical_stock' => (int) $phys,
                'notes'          => $_POST['item_notes'][$prodId] ?? '',
            ];
        }
        InventoryService::createOpname($items, (int) Auth::id(), $_POST['notes'] ?? '');
        Helper::setFlash('success', 'Stok opname berhasil disimpan dan stok telah disesuaikan.');
    } catch (Throwable $e) {
        Helper::setFlash('danger', $e->getMessage());
    }
    Helper::redirect('admin/stock_opname.php');
}

$pageTitle = 'Stok Opname';
require_once __DIR__ . '/partials/header.php';
$products = ProductService::list(['status' => 'active']);
$opnames  = InventoryService::listOpnames();
$viewOp   = !empty($_GET['view']) ? InventoryService::getOpnameDetails((int) $_GET['view']) : null;
?>

<?php if ($viewOp): ?>
<div class="card card-dark p-3 mb-3">
    <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="mb-0 fw-semibold">Detail Hasil Stok Opname</h6>
        <a href="<?= Helper::url('admin/stock_opname.php') ?>" class="btn btn-sm btn-outline-light">Tutup</a>
    </div>
    <table class="table table-dark-custom table-sm mb-0">
        <thead><tr><th>SKU</th><th>Produk</th><th class="text-center">Stok Sistem</th><th class="text-center">Stok Fisik</th><th class="text-center">Selisih</th><th>Catatan</th></tr></thead>
        <tbody>
            <?php foreach ($viewOp as $d): ?>
            <tr>
                <td class="small"><?= Helper::e($d['sku']) ?></td>
                <td><?= Helper::e($d['product_name']) ?></td>
                <td class="text-center"><?= (int) $d['system_stock'] ?></td>
                <td class="text-center"><?= (int) $d['physical_stock'] ?></td>
                <td class="text-center fw-bold <?= (int)$d['difference'] < 0 ? 'text-danger' : ((int)$d['difference'] > 0 ? 'text-success' : '') ?>"><?= (int) $d['difference'] ?></td>
                <td class="small text-secondary"><?= Helper::e($d['notes']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card card-dark p-3">
            <h6 class="fw-semibold mb-3">Input Stok Opname Baru</h6>
            <form method="post">
                <?= Csrf::field() ?>
                <div class="table-responsive" style="max-height:380px;">
                    <table class="table table-dark-custom table-sm align-middle mb-0">
                        <thead><tr><th>Produk</th><th class="text-center">Sistem</th><th width="100">Fisik</th><th>Catatan</th></tr></thead>
                        <tbody>
                            <?php foreach ($products as $p): ?>
                            <tr>
                                <td><div class="small fw-semibold"><?= Helper::e($p['name']) ?></div><div class="text-secondary" style="font-size:0.72rem;"><?= Helper::e($p['sku']) ?></div></td>
                                <td class="text-center"><?= (int) $p['stock'] ?></td>
                                <td><input type="number" name="physical_stock[<?= (int) $p['id'] ?>]" class="form-control form-control-sm" value="<?= (int) $p['stock'] ?>" min="0"></td>
                                <td><input type="text" name="item_notes[<?= (int) $p['id'] ?>]" class="form-control form-control-sm" placeholder="Opsional"></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="mt-3">
                    <input type="text" name="notes" class="form-control form-control-sm mb-2" placeholder="Catatan sesi opname">
                    <button type="submit" class="btn btn-accent btn-sm w-100" onclick="return confirm('Simpan stok opname dan sesuaikan stok sistem?')">Simpan &amp; Sesuaikan Stok</button>
                </div>
            </form>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card card-dark p-3">
            <h6 class="fw-semibold mb-3">Riwayat Stok Opname</h6>
            <table class="table table-dark-custom table-sm align-middle mb-0">
                <thead><tr><th>No. Opname</th><th>Tanggal</th><th>Petugas</th><th></th></tr></thead>
                <tbody>
                    <?php if (empty($opnames)): ?>
                        <tr><td colspan="4" class="text-center text-secondary py-3">Belum ada riwayat opname.</td></tr>
                    <?php else: foreach ($opnames as $op): ?>
                        <tr>
                            <td class="small fw-semibold"><?= Helper::e($op['opname_number']) ?></td>
                            <td class="small text-secondary"><?= date('d/m/Y', strtotime($op['opname_date'])) ?></td>
                            <td class="small"><?= Helper::e($op['user_name']) ?></td>
                            <td class="text-end"><a href="?view=<?= (int) $op['id'] ?>" class="btn btn-sm btn-outline-light py-0">Detail</a></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
