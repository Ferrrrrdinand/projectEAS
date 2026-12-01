<?php
require_once dirname(__DIR__) . '/core/bootstrap.php';
Auth::requireRole(['owner', 'admin']);

if (Helper::isPost()) {
    Csrf::requireValid();
    $action = $_POST['action'] ?? 'save';
    try {
        if ($action === 'delete') {
            CategoryBrandService::deleteCategory((int) $_POST['id']);
            Helper::setFlash('success', 'Kategori berhasil dihapus.');
        } else {
            $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
            CategoryBrandService::saveCategory($id, $_POST['name'] ?? '', $_POST['description'] ?? '', (int) ($_POST['is_active'] ?? 1));
            Helper::setFlash('success', $id ? 'Kategori diperbarui.' : 'Kategori ditambahkan.');
        }
    } catch (Throwable $e) {
        Helper::setFlash('danger', $e->getMessage());
    }
    Helper::redirect('admin/categories.php');
}

$pageTitle = 'Kategori Sparepart';
require_once __DIR__ . '/partials/header.php';
$categories = CategoryBrandService::listCategories();
?>

<div class="d-flex justify-content-end mb-3">
    <button class="btn btn-accent btn-sm" data-bs-toggle="modal" data-bs-target="#catModal" onclick="resetCat()">+ Tambah Kategori</button>
</div>

<div class="card card-dark p-3">
    <div class="table-responsive">
        <table class="table table-dark-custom table-hover align-middle mb-0">
            <thead>
                <tr><th>Nama Kategori</th><th>Deskripsi</th><th class="text-center">Jumlah Produk</th><th>Status</th><th class="text-end">Aksi</th></tr>
            </thead>
            <tbody>
                <?php foreach ($categories as $c): ?>
                <tr>
                    <td class="fw-semibold"><?= Helper::e($c['name']) ?></td>
                    <td class="small text-secondary"><?= Helper::e($c['description']) ?></td>
                    <td class="text-center"><span class="badge bg-dark border border-secondary"><?= (int) $c['product_count'] ?></span></td>
                    <td><span class="badge <?= $c['is_active'] ? 'bg-success' : 'bg-secondary' ?>"><?= $c['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
                    <td class="text-end">
                        <button class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#catModal" onclick='editCat(<?= json_encode($c) ?>)'>Edit</button>
                        <form method="post" class="d-inline" onsubmit="return confirm('Hapus kategori ini?')">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="catModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" id="catId">
            <div class="modal-header"><h5 class="modal-title" id="catTitle">Tambah Kategori</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label">Nama Kategori</label><input type="text" name="name" id="catName" class="form-control" required></div>
                <div class="mb-3"><label class="form-label">Deskripsi</label><textarea name="description" id="catDesc" class="form-control" rows="2"></textarea></div>
                <div class="mb-0"><label class="form-label">Status</label><select name="is_active" id="catActive" class="form-select"><option value="1">Aktif</option><option value="0">Nonaktif</option></select></div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-accent">Simpan</button></div>
        </form>
    </div>
</div>
<script>
function resetCat(){ document.getElementById('catTitle').textContent='Tambah Kategori'; document.getElementById('catId').value=''; document.getElementById('catName').value=''; document.getElementById('catDesc').value=''; document.getElementById('catActive').value='1'; }
function editCat(c){ document.getElementById('catTitle').textContent='Edit Kategori'; document.getElementById('catId').value=c.id; document.getElementById('catName').value=c.name; document.getElementById('catDesc').value=c.description||''; document.getElementById('catActive').value=c.is_active; }
</script>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
