<?php
require_once dirname(__DIR__) . '/core/bootstrap.php';
Auth::requireRole(['owner', 'admin', 'gudang']);
$canEdit = Auth::hasRole(['owner', 'admin']);

if (Helper::isPost()) {
    Auth::requireRole(['owner', 'admin']);
    Csrf::requireValid();
    $action = $_POST['action'] ?? 'save';
    try {
        if ($action === 'delete') {
            SupplierService::delete((int) $_POST['id'], Auth::id());
            Helper::setFlash('success', 'Supplier dihapus.');
        } else {
            $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
            SupplierService::save($id, $_POST, Auth::id());
            Helper::setFlash('success', $id ? 'Supplier diperbarui.' : 'Supplier ditambahkan.');
        }
    } catch (Throwable $e) {
        Helper::setFlash('danger', $e->getMessage());
    }
    Helper::redirect('admin/suppliers.php');
}

$pageTitle = 'Data Supplier';
require_once __DIR__ . '/partials/header.php';
$suppliers = SupplierService::list();
?>
<?php if ($canEdit): ?>
<div class="d-flex justify-content-end mb-3">
    <button class="btn btn-accent btn-sm" data-bs-toggle="modal" data-bs-target="#supModal" onclick="resetSup()">+ Tambah Supplier</button>
</div>
<?php endif; ?>

<div class="card card-dark p-3">
    <div class="table-responsive">
        <table class="table table-dark-custom table-hover align-middle mb-0">
            <thead>
                <tr><th>Nama Supplier</th><th>PIC</th><th>Telepon / Email</th><th>Alamat</th><th class="text-center">Pembelian</th><?php if ($canEdit): ?><th class="text-end">Aksi</th><?php endif; ?></tr>
            </thead>
            <tbody>
                <?php if (empty($suppliers)): ?>
                    <tr><td colspan="6" class="text-center text-secondary py-4">Belum ada data supplier.</td></tr>
                <?php else: foreach ($suppliers as $s): ?>
                    <tr>
                        <td class="fw-semibold"><?= Helper::e($s['name']) ?></td>
                        <td class="small"><?= Helper::e($s['contact_person']) ?></td>
                        <td class="small"><?= Helper::e($s['phone']) ?><br><span class="text-secondary"><?= Helper::e($s['email']) ?></span></td>
                        <td class="small text-secondary"><?= Helper::e($s['address']) ?></td>
                        <td class="text-center"><span class="badge bg-dark border border-secondary"><?= (int) $s['purchase_count'] ?></span></td>
                        <?php if ($canEdit): ?>
                        <td class="text-end text-nowrap">
                            <button class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#supModal" onclick='editSup(<?= json_encode($s) ?>)'>Edit</button>
                            <form method="post" class="d-inline" onsubmit="return confirm('Hapus supplier ini?')">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                            </form>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($canEdit): ?>
<div class="modal fade" id="supModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" id="supId">
            <div class="modal-header"><h5 class="modal-title" id="supTitle">Tambah Supplier</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-2"><label class="form-label small">Nama Supplier *</label><input type="text" name="name" id="supName" class="form-control" required></div>
                <div class="mb-2"><label class="form-label small">Contact Person (PIC)</label><input type="text" name="contact_person" id="supCp" class="form-control"></div>
                <div class="row g-2 mb-2">
                    <div class="col-6"><label class="form-label small">Telepon</label><input type="text" name="phone" id="supPhone" class="form-control"></div>
                    <div class="col-6"><label class="form-label small">Email</label><input type="email" name="email" id="supEmail" class="form-control"></div>
                </div>
                <div class="mb-2"><label class="form-label small">Alamat</label><textarea name="address" id="supAddr" class="form-control" rows="2"></textarea></div>
                <div class="mb-0"><label class="form-label small">Catatan</label><textarea name="notes" id="supNotes" class="form-control" rows="2"></textarea></div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-accent">Simpan</button></div>
        </form>
    </div>
</div>
<script>
function resetSup(){ document.getElementById('supTitle').textContent='Tambah Supplier'; document.getElementById('supId').value=''; document.getElementById('supName').value=''; document.getElementById('supCp').value=''; document.getElementById('supPhone').value=''; document.getElementById('supEmail').value=''; document.getElementById('supAddr').value=''; document.getElementById('supNotes').value=''; }
function editSup(s){ document.getElementById('supTitle').textContent='Edit Supplier'; document.getElementById('supId').value=s.id; document.getElementById('supName').value=s.name; document.getElementById('supCp').value=s.contact_person||''; document.getElementById('supPhone').value=s.phone||''; document.getElementById('supEmail').value=s.email||''; document.getElementById('supAddr').value=s.address||''; document.getElementById('supNotes').value=s.notes||''; }
</script>
<?php endif; ?>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
