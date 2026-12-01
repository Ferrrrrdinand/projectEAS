<?php
require_once dirname(__DIR__) . '/core/bootstrap.php';
Auth::requireLogin();

$canEdit = Auth::hasRole(['owner', 'admin']);

if (Helper::isPost()) {
    Auth::requireRole(['owner', 'admin']);
    Csrf::requireValid();
    $action = $_POST['action'] ?? 'save';
    try {
        if ($action === 'delete') {
            ProductService::delete((int) $_POST['id'], Auth::id());
            Helper::setFlash('success', 'Produk berhasil dihapus.');
        } else {
            $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
            ProductService::save($id, $_POST, $_FILES['image'] ?? null, Auth::id());
            Helper::setFlash('success', $id ? 'Produk berhasil diperbarui.' : 'Produk berhasil ditambahkan.');
        }
    } catch (Throwable $e) {
        Helper::setFlash('danger', $e->getMessage());
    }
    Helper::redirect('admin/products.php');
}

$pageTitle = 'Manajemen Produk';
require_once __DIR__ . '/partials/header.php';

$filters = [
    'search'      => $_GET['search'] ?? '',
    'category_id' => $_GET['category_id'] ?? '',
    'brand_id'    => $_GET['brand_id'] ?? '',
];
$products   = ProductService::list($filters);
$categories = CategoryBrandService::listCategories(true);
$brands     = CategoryBrandService::listBrands(true);
?>

<div class="card card-dark p-3 mb-3">
    <form method="get" class="row g-2 align-items-end">
        <div class="col-md-4">
            <label class="form-label small">Cari Nama / SKU / Barcode</label>
            <input type="text" name="search" class="form-control form-control-sm" value="<?= Helper::e($filters['search']) ?>">
        </div>
        <div class="col-md-3">
            <label class="form-label small">Kategori</label>
            <select name="category_id" class="form-select form-select-sm">
                <option value="">Semua Kategori</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= (string) $filters['category_id'] === (string) $c['id'] ? 'selected' : '' ?>><?= Helper::e($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small">Brand</label>
            <select name="brand_id" class="form-select form-select-sm">
                <option value="">Semua Brand</option>
                <?php foreach ($brands as $b): ?>
                    <option value="<?= (int) $b['id'] ?>" <?= (string) $filters['brand_id'] === (string) $b['id'] ? 'selected' : '' ?>><?= Helper::e($b['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-sm btn-outline-light flex-grow-1">Filter</button>
            <?php if ($canEdit): ?>
                <button type="button" class="btn btn-sm btn-accent" data-bs-toggle="modal" data-bs-target="#productModal" onclick="resetProductForm()">+ Produk</button>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card card-dark p-3">
    <div class="table-responsive">
        <table class="table table-dark-custom table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>SKU / Barcode</th>
                    <th>Produk</th>
                    <th>Kategori / Brand</th>
                    <th class="text-end">Modal</th>
                    <th class="text-end">Jual</th>
                    <th class="text-center">Stok</th>
                    <th>Status</th>
                    <?php if ($canEdit): ?><th class="text-end">Aksi</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($products)): ?>
                    <tr><td colspan="8" class="text-center text-secondary py-4">Tidak ada data produk.</td></tr>
                <?php else: ?>
                    <?php foreach ($products as $p): ?>
                    <tr>
                        <td>
                            <div class="fw-semibold small"><?= Helper::e($p['sku']) ?></div>
                            <div class="text-secondary" style="font-size:0.72rem;"><?= Helper::e($p['barcode'] ?: '-') ?></div>
                        </td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <?php if ($p['image_path']): ?>
                                    <img src="<?= Helper::url($p['image_path']) ?>" alt="" width="36" height="36" class="rounded object-fit-cover">
                                <?php endif; ?>
                                <div>
                                    <div class="fw-semibold"><?= Helper::e($p['name']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td class="small"><?= Helper::e($p['category_name']) ?> / <?= Helper::e($p['brand_name']) ?></td>
                        <td class="text-end small"><?= Helper::formatRupiah($p['cost_price']) ?></td>
                        <td class="text-end fw-semibold"><?= Helper::formatRupiah($p['sell_price']) ?></td>
                        <td class="text-center">
                            <span class="badge <?= (int) $p['stock'] <= (int) $p['min_stock'] ? 'bg-danger' : 'bg-success' ?>">
                                <?= (int) $p['stock'] ?> <?= Helper::e($p['unit']) ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge <?= $p['status'] === 'active' ? 'bg-primary' : 'bg-secondary' ?>">
                                <?= $p['status'] === 'active' ? 'Aktif' : 'Nonaktif' ?>
                            </span>
                        </td>
                        <?php if ($canEdit): ?>
                        <td class="text-end text-nowrap">
                            <button class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#productModal" onclick='editProduct(<?= json_encode($p) ?>)'>Edit</button>
                            <form method="post" class="d-inline" onsubmit="return confirm('Hapus produk ini?')">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                            </form>
                        </td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($canEdit): ?>
<div class="modal fade" id="productModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="post" enctype="multipart/form-data" class="modal-content">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" id="prodId">
            <input type="hidden" name="existing_image" id="prodExistingImage">
            <div class="modal-header">
                <h5 class="modal-title" id="prodModalTitle">Tambah Produk</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body row g-3">
                <div class="col-md-6">
                    <label class="form-label small">SKU *</label>
                    <input type="text" name="sku" id="prodSku" class="form-control" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label small">Barcode (Opsional)</label>
                    <input type="text" name="barcode" id="prodBarcode" class="form-control">
                </div>
                <div class="col-12">
                    <label class="form-label small">Nama Produk *</label>
                    <input type="text" name="name" id="prodName" class="form-control" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label small">Kategori *</label>
                    <select name="category_id" id="prodCategory" class="form-select" required>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"><?= Helper::e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small">Brand *</label>
                    <select name="brand_id" id="prodBrand" class="form-select" required>
                        <?php foreach ($brands as $b): ?>
                            <option value="<?= (int) $b['id'] ?>"><?= Helper::e($b['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Harga Modal (Rp)</label>
                    <input type="number" name="cost_price" id="prodCost" class="form-control" min="0" step="100" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Harga Jual (Rp)</label>
                    <input type="number" name="sell_price" id="prodSell" class="form-control" min="0" step="100" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Status</label>
                    <select name="status" id="prodStatus" class="form-select">
                        <option value="active">Aktif</option>
                        <option value="inactive">Nonaktif</option>
                    </select>
                </div>
                <div class="col-md-4" id="prodStockWrap">
                    <label class="form-label small">Stok Awal</label>
                    <input type="number" name="stock" id="prodStock" class="form-control" value="0" min="0">
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Minimum Stok</label>
                    <input type="number" name="min_stock" id="prodMinStock" class="form-control" value="5" min="0">
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Satuan</label>
                    <input type="text" name="unit" id="prodUnit" class="form-control" value="pcs">
                </div>
                <div class="col-12">
                    <label class="form-label small">Gambar Produk (JPG/PNG/WEBP, maks 2MB)</label>
                    <input type="file" name="image" class="form-control" accept="image/*">
                </div>
                <div class="col-12">
                    <label class="form-label small">Deskripsi</label>
                    <textarea name="description" id="prodDesc" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-accent">Simpan Produk</button>
            </div>
        </form>
    </div>
</div>
<script>
function resetProductForm() {
    document.getElementById('prodModalTitle').textContent = 'Tambah Produk';
    document.getElementById('prodId').value = '';
    document.getElementById('prodSku').value = '';
    document.getElementById('prodBarcode').value = '';
    document.getElementById('prodName').value = '';
    document.getElementById('prodCost').value = 0;
    document.getElementById('prodSell').value = 0;
    document.getElementById('prodStock').value = 0;
    document.getElementById('prodStockWrap').style.display = '';
    document.getElementById('prodMinStock').value = 5;
    document.getElementById('prodUnit').value = 'pcs';
    document.getElementById('prodDesc').value = '';
    document.getElementById('prodStatus').value = 'active';
    document.getElementById('prodExistingImage').value = '';
}
function editProduct(p) {
    document.getElementById('prodModalTitle').textContent = 'Edit Produk';
    document.getElementById('prodId').value = p.id;
    document.getElementById('prodSku').value = p.sku;
    document.getElementById('prodBarcode').value = p.barcode || '';
    document.getElementById('prodName').value = p.name;
    document.getElementById('prodCategory').value = p.category_id;
    document.getElementById('prodBrand').value = p.brand_id;
    document.getElementById('prodCost').value = p.cost_price;
    document.getElementById('prodSell').value = p.sell_price;
    document.getElementById('prodStockWrap').style.display = 'none';
    document.getElementById('prodMinStock').value = p.min_stock;
    document.getElementById('prodUnit').value = p.unit;
    document.getElementById('prodDesc').value = p.description || '';
    document.getElementById('prodStatus').value = p.status;
    document.getElementById('prodExistingImage').value = p.image_path || '';
}
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/partials/footer.php'; ?>
