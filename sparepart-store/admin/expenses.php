<?php
require_once dirname(__DIR__) . '/core/bootstrap.php';
Auth::requireRole(['owner', 'admin']);

if (Helper::isPost()) {
    Csrf::requireValid();
    $action = $_POST['action'] ?? 'create';
    try {
        if ($action === 'delete') {
            ExpenseService::delete((int) $_POST['id'], (int) Auth::id());
            Helper::setFlash('success', 'Pengeluaran dihapus.');
        } else {
            ExpenseService::create($_POST, (int) Auth::id(), $_FILES['receipt'] ?? null);
            Helper::setFlash('success', 'Pengeluaran berhasil dicatat.');
        }
    } catch (Throwable $e) {
        Helper::setFlash('danger', $e->getMessage());
    }
    Helper::redirect('admin/expenses.php');
}

$pageTitle = 'Pengeluaran Operasional';
require_once __DIR__ . '/partials/header.php';
$dateFrom = $_GET['date_from'] ?? date('Y-m-01');
$dateTo   = $_GET['date_to'] ?? date('Y-m-d');
$expenses = ExpenseService::list($dateFrom, $dateTo);
$totalExp = array_sum(array_column($expenses, 'amount'));
?>

<div class="row g-3 mb-3">
    <div class="col-lg-5">
        <div class="card card-dark p-3 h-100">
            <h6 class="fw-semibold mb-3">Catat Pengeluaran Baru</h6>
            <form method="post" enctype="multipart/form-data">
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="create">
                <div class="mb-2">
                    <label class="form-label small">Kategori *</label>
                    <input type="text" name="category" class="form-control form-control-sm" placeholder="Listrik, Sewa, Gaji, Packing, dll." required>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small">Nominal (Rp) *</label>
                        <input type="number" name="amount" class="form-control form-control-sm" min="1" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small">Metode</label>
                        <select name="payment_method" class="form-select form-select-sm">
                            <option value="cash">Tunai</option>
                            <option value="bank_transfer">Transfer Bank</option>
                            <option value="qris">QRIS</option>
                        </select>
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label small">Deskripsi *</label>
                    <input type="text" name="description" class="form-control form-control-sm" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small">Bukti Nota (Opsional)</label>
                    <input type="file" name="receipt" class="form-control form-control-sm" accept="image/*">
                </div>
                <button type="submit" class="btn btn-accent btn-sm w-100">Simpan Pengeluaran</button>
            </form>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card card-dark p-3 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-semibold mb-0">Rekap Pengeluaran</h6>
                <span class="badge bg-danger fs-6">Total: <?= Helper::formatRupiah($totalExp) ?></span>
            </div>
            <form method="get" class="row g-2 mb-3">
                <div class="col-5"><input type="date" name="date_from" class="form-control form-control-sm" value="<?= Helper::e($dateFrom) ?>"></div>
                <div class="col-5"><input type="date" name="date_to" class="form-control form-control-sm" value="<?= Helper::e($dateTo) ?>"></div>
                <div class="col-2"><button type="submit" class="btn btn-sm btn-outline-light w-100">Filter</button></div>
            </form>
            <div class="table-responsive">
                <table class="table table-dark-custom table-sm align-middle mb-0">
                    <thead><tr><th>No. Bukti</th><th>Tanggal</th><th>Kategori</th><th>Deskripsi</th><th class="text-end">Nominal</th><th></th></tr></thead>
                    <tbody>
                        <?php if (empty($expenses)): ?>
                            <tr><td colspan="6" class="text-center text-secondary py-3">Tidak ada pengeluaran pada periode ini.</td></tr>
                        <?php else: foreach ($expenses as $ex): ?>
                            <tr>
                                <td class="small fw-semibold"><?= Helper::e($ex['expense_number']) ?></td>
                                <td class="small text-secondary"><?= date('d/m/Y', strtotime($ex['expense_date'])) ?></td>
                                <td><span class="badge bg-secondary"><?= Helper::e($ex['category']) ?></span></td>
                                <td class="small"><?= Helper::e($ex['description']) ?></td>
                                <td class="text-end fw-semibold text-danger"><?= Helper::formatRupiah($ex['amount']) ?></td>
                                <td class="text-end">
                                    <form method="post" class="d-inline" onsubmit="return confirm('Hapus catatan pengeluaran ini?')">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $ex['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-1">&times;</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
