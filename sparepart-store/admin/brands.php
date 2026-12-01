<?php
require_once dirname(__DIR__) . '/core/bootstrap.php';
Auth::requireRole(['owner', 'admin']);

if (Helper::isPost()) {
    Csrf::requireValid();
    $action = $_POST['action'] ?? 'save';
    try {
        if ($action === 'delete') {
            CategoryBrandService::deleteBrand((int) $_POST['id']);
            Helper::setFlash('success', 'Brand berhasil dihapus.');
        } else {
            $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
            CategoryBrandService::saveBrand($id, $_POST['name'] ?? '', $_POST['description'] ?? '', (int) ($_POST['is_active'] ?? 1));
            Helper::setFlash('success', $id ? 'Brand diperbarui.' : 'Brand ditambahkan.');
        }
    } catch (Throwable $e) {
        Helper::setFlash('danger', $e->getMessage());
    }
    Helper::redirect('admin/brands.php');
}

$pageTitle = 'Brand / Merek';
require_once __DIR__ . '/partials/header.php';
$brands = CategoryBrandService::listBrands();
?>

<div class="d-flex justify-content-end mb-3">
    <button class="btn btn-accent btn-sm" data-bs-toggle="modal" data-bs-target="#brandModal" onclick="resetBrand()">+ Tambah Brand</button>
</div>

<div class="card card-dark p-3">
    <div class="table-responsive">
        <table class="table table-dark-custom table-hover align-middle mb-0">
            <thead>
                <tr><th>Nama Brand</th><th>Deskripsi</th><th class="text-center">Jumlah Produk</th><th>Status</th><th class="text-end">Aksi</th></tr>
            </thead>
            <tbody>
                <?php foreach ($brands as $b): ?>
                <tr>
                    <td class="fw-semibold"><?= Helper::e($b['name']) ?></td>
                    <td class="small text-secondary"><?= Helper::e($b['description']) ?></td>
                    <td class="text-center"><span class="badge bg-dark border border-secondary"><?= (int) $b['product_count'] ?></span></td>
                    <td><span class="badge <?= $b['is_active'] ? 'bg-success' : 'bg-secondary' ?>"><?= $b['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
                    <td class="text-end">
                        <button class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#brandModal" onclick='editBrand(<?= json_encode($b) ?>)'>Edit</button>
                        <form method="post" class="d-inline" onsubmit="return confirm('Hapus brand ini?')">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="brandModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" id="brandId">
            <div class="modal-header"><h5 class="modal-title" id="brandTitle">Tambah Brand</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label">Nama Brand</label><input type="text" name="name" id="brandName" class="form-control" required></div>
                <div class="mb-3"><label class="form-label">Deskripsi</label><textarea name="description" id="brandDesc" class="form-control" rows="2"></textarea></div>
                <div class="mb-0"><label class="form-label">Status</label><select name="is_active" id="brandActive" class="form-select"><option value="1">Aktif</option><option value="0">Nonaktif</option></select></div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-accent">Simpan</button></div>
        </form>
    </div>
</div>
<script>
function resetBrand(){ document.getElementById('brandTitle').textContent='Tambah Brand'; document.getElementById('brandId').value=''; document.getElementById('brandName').value=''; document.getElementById('brandDesc').value=''; document.getElementById('brandActive').value='1'; }
function editBrand(b){ document.getElementById('brandTitle').textContent='Edit Brand'; document.getElementById('brandId').value=b.id; document.getElementById('brandName').value=b.name; document.getElementById('brandDesc').value=b.description||''; document.getElementById('brandActive').value=b.is_active; }
</script>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
