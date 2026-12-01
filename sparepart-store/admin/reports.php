<?php
require_once dirname(__DIR__) . '/core/bootstrap.php';
Auth::requireRole(['owner', 'admin']);

$period = $_GET['period'] ?? 'custom';
$today = date('Y-m-d');
if ($period === 'daily') {
    $dateFrom = $today;
    $dateTo = $today;
} elseif ($period === 'weekly') {
    $dateFrom = date('Y-m-d', strtotime('-6 days'));
    $dateTo = $today;
} elseif ($period === 'monthly') {
    $dateFrom = date('Y-m-01');
    $dateTo = $today;
} elseif ($period === 'yearly') {
    $dateFrom = date('Y-01-01');
    $dateTo = $today;
} else {
    $dateFrom = $_GET['date_from'] ?? date('Y-m-01');
    $dateTo   = $_GET['date_to'] ?? $today;
}

$summary      = ReportService::summary($dateFrom, $dateTo);
$topProducts  = ReportService::topProducts($dateFrom, $dateTo, 'DESC', 10);
$slowProducts = ReportService::topProducts($dateFrom, $dateTo, 'ASC', 10);
$cashiers     = ReportService::cashierPerformance($dateFrom, $dateTo);

// Ekspor CSV (kompatibel langsung dengan Microsoft Excel)
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan-keuangan-' . $dateFrom . '-sd-' . $dateTo . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['LAPORAN PENJUALAN & KEUANGAN', $dateFrom . ' s/d ' . $dateTo]);
    fputcsv($out, ['Total Transaksi', $summary['total_transactions']]);
    fputcsv($out, ['Total Omzet', $summary['total_revenue']]);
    fputcsv($out, ['Keuntungan Kotor', $summary['gross_profit']]);
    fputcsv($out, ['Total Pembelian (Received)', $summary['total_purchases']]);
    fputcsv($out, ['Total Pengeluaran', $summary['total_expenses']]);
    fputcsv($out, ['Laba Bersih Estimasi', $summary['net_profit']]);
    fputcsv($out, []);
    fputcsv($out, ['PRODUK TERLARIS']);
    fputcsv($out, ['SKU', 'Nama Produk', 'Qty Terjual', 'Total Penjualan']);
    foreach ($topProducts as $tp) {
        fputcsv($out, [$tp['sku'], $tp['name'], $tp['qty_sold'], $tp['total_sales']]);
    }
    fclose($out);
    exit;
}

$pageTitle = 'Laporan & Analitik';
require_once __DIR__ . '/partials/header.php';
?>

<div class="card card-dark p-3 mb-3 no-print">
    <form method="get" class="row g-2 align-items-end">
        <div class="col-md-2">
            <label class="form-label small">Preset Periode</label>
            <select name="period" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="custom" <?= $period === 'custom' ? 'selected' : '' ?>>Kustom</option>
                <option value="daily" <?= $period === 'daily' ? 'selected' : '' ?>>Harian (Hari Ini)</option>
                <option value="weekly" <?= $period === 'weekly' ? 'selected' : '' ?>>Mingguan (7 Hari)</option>
                <option value="monthly" <?= $period === 'monthly' ? 'selected' : '' ?>>Bulanan</option>
                <option value="yearly" <?= $period === 'yearly' ? 'selected' : '' ?>>Tahunan</option>
            </select>
        </div>
        <div class="col-md-3"><label class="form-label small">Dari Tanggal</label><input type="date" name="date_from" class="form-control form-control-sm" value="<?= Helper::e($dateFrom) ?>"></div>
        <div class="col-md-3"><label class="form-label small">Sampai Tanggal</label><input type="date" name="date_to" class="form-control form-control-sm" value="<?= Helper::e($dateTo) ?>"></div>
        <div class="col-md-4 d-flex gap-2">
            <button type="submit" class="btn btn-sm btn-accent flex-grow-1">Terapkan</button>
            <a href="?date_from=<?= urlencode($dateFrom) ?>&date_to=<?= urlencode($dateTo) ?>&export=csv" class="btn btn-sm btn-outline-success">Ekspor Excel/CSV</a>
            <button type="button" onclick="window.print()" class="btn btn-sm btn-outline-light">Cetak PDF</button>
        </div>
    </form>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4 col-xl-2"><div class="card card-dark p-3"><div class="small text-secondary">Transaksi</div><h5 class="fw-bold mb-0"><?= (int) $summary['total_transactions'] ?></h5></div></div>
    <div class="col-md-4 col-xl-2"><div class="card card-dark p-3"><div class="small text-secondary">Total Omzet</div><h5 class="fw-bold mb-0 text-warning"><?= Helper::formatRupiah($summary['total_revenue']) ?></h5></div></div>
    <div class="col-md-4 col-xl-2"><div class="card card-dark p-3"><div class="small text-secondary">Laba Kotor</div><h5 class="fw-bold mb-0 text-success"><?= Helper::formatRupiah($summary['gross_profit']) ?></h5></div></div>
    <div class="col-md-4 col-xl-2"><div class="card card-dark p-3"><div class="small text-secondary">Total Pembelian</div><h5 class="fw-bold mb-0"><?= Helper::formatRupiah($summary['total_purchases']) ?></h5></div></div>
    <div class="col-md-4 col-xl-2"><div class="card card-dark p-3"><div class="small text-secondary">Pengeluaran</div><h5 class="fw-bold mb-0 text-danger"><?= Helper::formatRupiah($summary['total_expenses']) ?></h5></div></div>
    <div class="col-md-4 col-xl-2"><div class="card card-dark p-3"><div class="small text-secondary">Laba Bersih Est.</div><h5 class="fw-bold mb-0 <?= $summary['net_profit'] >= 0 ? 'text-success' : 'text-danger' ?>"><?= Helper::formatRupiah($summary['net_profit']) ?></h5></div></div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card card-dark p-3 h-100">
            <h6 class="fw-semibold mb-3">Produk Terlaris</h6>
            <table class="table table-dark-custom table-sm mb-0">
                <thead><tr><th>SKU</th><th>Produk</th><th class="text-center">Terjual</th><th class="text-end">Omzet</th></tr></thead>
                <tbody>
                    <?php foreach ($topProducts as $tp): ?>
                    <tr>
                        <td class="small text-secondary"><?= Helper::e($tp['sku']) ?></td>
                        <td class="small"><?= Helper::e($tp['name']) ?></td>
                        <td class="text-center fw-bold"><?= (int) $tp['qty_sold'] ?></td>
                        <td class="text-end small"><?= Helper::formatRupiah($tp['total_sales']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card card-dark p-3 h-100">
            <h6 class="fw-semibold mb-3">Performa Kasir</h6>
            <table class="table table-dark-custom table-sm mb-3">
                <thead><tr><th>Nama Kasir</th><th>Role</th><th class="text-center">Transaksi</th><th class="text-end">Total Omzet</th></tr></thead>
                <tbody>
                    <?php foreach ($cashiers as $cs): ?>
                    <tr>
                        <td class="small fw-semibold"><?= Helper::e($cs['name']) ?></td>
                        <td><span class="badge bg-secondary"><?= Helper::e($cs['role']) ?></span></td>
                        <td class="text-center"><?= (int) $cs['total_trx'] ?></td>
                        <td class="text-end fw-semibold text-warning"><?= Helper::formatRupiah($cs['total_revenue']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <h6 class="fw-semibold mb-2 mt-3">Produk Paling Sedikit Terjual</h6>
            <table class="table table-dark-custom table-sm mb-0">
                <thead><tr><th>Produk</th><th class="text-center">Terjual</th><th class="text-center">Stok</th></tr></thead>
                <tbody>
                    <?php foreach (array_slice($slowProducts, 0, 5) as $sp): ?>
                    <tr>
                        <td class="small"><?= Helper::e($sp['name']) ?></td>
                        <td class="text-center"><?= (int) $sp['qty_sold'] ?></td>
                        <td class="text-center text-secondary"><?= (int) $sp['stock'] ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
