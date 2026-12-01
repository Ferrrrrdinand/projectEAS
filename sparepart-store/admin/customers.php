<?php
require_once dirname(__DIR__) . '/core/bootstrap.php';
Auth::requireRole(['owner', 'admin', 'kasir']);

if (Helper::isPost()) {
    Csrf::requireValid();
    $action = $_POST['action'] ?? 'save';
    try {
        if ($action === 'delete') {
            Auth::requireRole(['owner', 'admin']);
            CustomerService::delete((int) $_POST['id'], Auth::id());
            Helper::setFlash('success', 'Pelanggan dihapus.');
        } else {
            $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
            CustomerService::save($id, $_POST, Auth::id());
            Helper::setFlash('success', $id ? 'Data pelanggan diperbarui.' : 'Pelanggan ditambahkan.');
        }
    } catch (Throwable $e) {
        Helper::setFlash('danger', $e->getMessage());
    }
    Helper::redirect('admin/customers.php');
}

$pageTitle = 'Data Pelanggan';
require_once __DIR__ . '/partials/header.php';
$search = $_GET['search'] ?? '';
$customers = CustomerService::list($search);
$viewId = !empty($_GET['view']) ? (int) $_GET['view'] : null;
$detailCustomer = $viewId ? CustomerService::find($viewId) : null;
?>

<?php if ($detailCustomer): ?>
<div class="card card-dark p-3 mb-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h5 class="mb-0 fw-bold"><?= Helper::e($detailCustomer['name']) ?></h5>
            <div class="small text-secondary"><?= Helper::e($detailCustomer['phone']) ?> • <?= Helper::e($detailCustomer['email']) ?> • <?= Helper::e($detailCustomer['address']) ?></div>
        </div>
        <a href="<?= Helper::url('admin/customers.php') ?>" class="btn btn-sm btn-outline-light">← Kembali</a>
    </div>
    <h6 class="small text-uppercase text-secondary">Riwayat Pembelian</h6>
    <div class="table-responsive">
        <table class="table table-dark-custom table-sm align-middle mb-0">
            <thead><tr><th>No. Struk</th><th>Tanggal</th><th>Kasir</th><th class="text-end">Total</th></tr></thead>
            <tbody>
                <?php if (empty($detailCustomer['transactions'])): ?>
                    <tr><td colspan="4" class="text-center text-secondary py-3">Belum ada transaksi.</td></tr>
                <?php else: foreach ($detailCustomer['transactions'] as $t): ?>
                    <tr>
                        <td><a href="<?= Helper::url('admin/transactions.php?view=' . (int) $t['id']) ?>" class="text-warning"><?= Helper::e($t['invoice_number']) ?></a></td>
                        <td class="small"><?= date('d/m/Y H:i', strtotime($t['transaction_date'])) ?></td>
                        <td class="small"><?= Helper::e($t['cashier_name']) ?></td>
                        <td class="text-end fw-semibold"><?= Helper::formatRupiah($t['grand_total']) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="card card-dark p-3 mb-3">
    <form method="get" class="d-flex gap-2">
        <input type="text" name="search" class="form-control form-control-sm" placeholder="Cari nama, telepon, atau email..." value="<?= Helper::e($search) ?>">
        <button type="submit" class="btn btn-sm btn-outline-light">Cari</button>
        <button type="button" class="btn btn-sm btn-accent text-nowrap" data-bs-toggle="modal" data-bs-target="#custModal" onclick="resetCust()">+ Pelanggan</button>
    </form>
</div>

<div class="card card-dark p-3">
    <div class="table-responsive">
        <table class="table table-dark-custom table-hover align-middle mb-0">
            <thead>
                <tr><th>Nama</th><th>Telepon / Email</th><th>Alamat</th><th class="text-center">Transaksi</th><th class="text-end">Total Belanja</th><th class="text-end">Aksi</th></tr>
            </thead>
            <tbody>
                <?php if (empty($customers)): ?>
                    <tr><td colspan="6" class="text-center text-secondary py-4">Belum ada data pelanggan.</td></tr>
                <?php else: foreach ($customers as $c): ?>
                    <tr>
                        <td class="fw-semibold"><?= Helper::e($c['name']) ?></td>
                        <td class="small"><?= Helper::e($c['phone']) ?><br><span class="text-secondary"><?= Helper::e($c['email']) ?></span></td>
                        <td class="small text-secondary"><?= Helper::e($c['address']) ?></td>
                        <td class="text-center"><span class="badge bg-dark border border-secondary"><?= (int) $c['total_transactions'] ?></span></td>
                        <td class="text-end fw-semibold text-warning"><?= Helper::formatRupiah($c['total_spent']) ?></td>
                        <td class="text-end text-nowrap">
                            <a href="?view=<?= (int) $c['id'] ?>" class="btn btn-sm btn-outline-info">Riwayat</a>
                            <button class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#custModal" onclick='editCust(<?= json_encode($c) ?>)'>Edit</button>
                            <?php if (Auth::hasRole(['owner', 'admin'])): ?>
                            <form method="post" class="d-inline" onsubmit="return confirm('Hapus pelanggan ini?')">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="custModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" id="custId">
            <div class="modal-header"><h5 class="modal-title" id="custTitle">Tambah Pelanggan</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-2"><label class="form-label small">Nama Pelanggan *</label><input type="text" name="name" id="custName" class="form-control" required></div>
                <div class="row g-2 mb-2">
                    <div class="col-6"><label class="form-label small">Telepon</label><input type="text" name="phone" id="custPhone" class="form-control"></div>
                    <div class="col-6"><label class="form-label small">Email</label><input type="email" name="email" id="custEmail" class="form-control"></div>
                </div>
                <div class="mb-2"><label class="form-label small">Alamat</label><textarea name="address" id="custAddr" class="form-control" rows="2"></textarea></div>
                <div class="mb-0"><label class="form-label small">Catatan</label><textarea name="notes" id="custNotes" class="form-control" rows="2"></textarea></div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-accent">Simpan</button></div>
        </form>
    </div>
</div>
<script>
function resetCust(){ document.getElementById('custTitle').textContent='Tambah Pelanggan'; document.getElementById('custId').value=''; document.getElementById('custName').value=''; document.getElementById('custPhone').value=''; document.getElementById('custEmail').value=''; document.getElementById('custAddr').value=''; document.getElementById('custNotes').value=''; }
function editCust(c){ document.getElementById('custTitle').textContent='Edit Pelanggan'; document.getElementById('custId').value=c.id; document.getElementById('custName').value=c.name; document.getElementById('custPhone').value=c.phone||''; document.getElementById('custEmail').value=c.email||''; document.getElementById('custAddr').value=c.address||''; document.getElementById('custNotes').value=c.notes||''; }
</script>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
