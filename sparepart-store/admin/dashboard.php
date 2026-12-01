<?php
require_once dirname(__DIR__) . '/core/bootstrap.php';
$pageTitle = 'Dashboard';
require_once __DIR__ . '/partials/header.php';

$today = date('Y-m-d');
$monthStart = date('Y-m-01');

$todayStats = ReportService::summary($today, $today);
$monthStats = ReportService::summary($monthStart, $today);
$lowStocks  = ProductService::list(['low_stock' => true, 'status' => 'active', 'limit' => 8]);
$recentTrx  = PosService::list(['limit' => 8]);
$chartRows  = ReportService::dailySalesChart(14);

$chartLabels = array_map(fn($r) => date('d M', strtotime($r['sale_date'])), $chartRows);
$chartValues = array_map(fn($r) => (float) $r['revenue'], $chartRows);
?>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card card-dark stat-card p-3">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-secondary small">Omzet Hari Ini</div>
                    <h4 class="fw-bold mb-0 mt-1"><?= Helper::formatRupiah($todayStats['total_revenue']) ?></h4>
                    <div class="small text-secondary mt-1"><?= $todayStats['total_transactions'] ?> transaksi</div>
                </div>
                <div class="stat-icon"><i class="bi bi-cash-coin"></i></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card card-dark stat-card p-3">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-secondary small">Omzet Bulan Ini</div>
                    <h4 class="fw-bold mb-0 mt-1"><?= Helper::formatRupiah($monthStats['total_revenue']) ?></h4>
                    <div class="small text-secondary mt-1"><?= $monthStats['total_transactions'] ?> transaksi</div>
                </div>
                <div class="stat-icon"><i class="bi bi-graph-up"></i></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card card-dark stat-card p-3">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-secondary small">Laba Kotor Bulan Ini</div>
                    <h4 class="fw-bold mb-0 mt-1 text-success"><?= Helper::formatRupiah($monthStats['gross_profit']) ?></h4>
                    <div class="small text-secondary mt-1">Beban: <?= Helper::formatRupiah($monthStats['total_expenses']) ?></div>
                </div>
                <div class="stat-icon"><i class="bi bi-wallet2"></i></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card card-dark stat-card p-3">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-secondary small">Peringatan Stok Minimum</div>
                    <h4 class="fw-bold mb-0 mt-1 <?= count($lowStocks) > 0 ? 'text-danger' : 'text-success' ?>">
                        <?= count($lowStocks) ?> Produk
                    </h4>
                    <div class="small text-secondary mt-1"><a href="<?= Helper::url('admin/inventory.php') ?>" class="text-warning text-decoration-none">Cek Inventaris →</a></div>
                </div>
                <div class="stat-icon text-danger"><i class="bi bi-exclamation-triangle"></i></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-8">
        <div class="card card-dark p-3 h-100">
            <h6 class="fw-semibold mb-3"><i class="bi bi-bar-chart-line text-warning me-2"></i>Grafik Penjualan 14 Hari Terakhir</h6>
            <canvas id="salesChart" height="120"></canvas>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card card-dark p-3 h-100">
            <h6 class="fw-semibold mb-3"><i class="bi bi-box-seam text-danger me-2"></i>Stok Menipis</h6>
            <?php if (empty($lowStocks)): ?>
                <p class="text-secondary small mb-0">Semua stok aman di atas batas minimum.</p>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($lowStocks as $ls): ?>
                        <div class="list-group-item bg-transparent text-light border-secondary px-0 py-2 d-flex justify-content-between align-items-center">
                            <div class="text-truncate me-2">
                                <div class="small fw-semibold text-truncate"><?= Helper::e($ls['name']) ?></div>
                                <div class="text-secondary" style="font-size:0.75rem;"><?= Helper::e($ls['sku']) ?></div>
                            </div>
                            <span class="badge bg-danger"><?= (int) $ls['stock'] ?> / <?= (int) $ls['min_stock'] ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card card-dark p-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-semibold mb-0"><i class="bi bi-receipt text-warning me-2"></i>Transaksi Terbaru</h6>
        <a href="<?= Helper::url('admin/transactions.php') ?>" class="btn btn-sm btn-outline-light">Lihat Semua</a>
    </div>
    <div class="table-responsive">
        <table class="table table-dark-custom table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>No. Struk</th>
                    <th>Tanggal</th>
                    <th>Kasir</th>
                    <th>Channel</th>
                    <th class="text-end">Total</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recentTrx)): ?>
                    <tr><td colspan="6" class="text-center text-secondary py-3">Belum ada transaksi.</td></tr>
                <?php else: ?>
                    <?php foreach (array_slice($recentTrx, 0, 8) as $t): ?>
                        <tr>
                            <td class="fw-semibold"><?= Helper::e($t['invoice_number']) ?></td>
                            <td class="small text-secondary"><?= date('d/m/Y H:i', strtotime($t['transaction_date'])) ?></td>
                            <td><?= Helper::e($t['cashier_name']) ?></td>
                            <td>
                                <span class="badge <?= $t['channel'] === 'telegram_bot' ? 'bg-info text-dark' : 'bg-secondary' ?>">
                                    <?= $t['channel'] === 'telegram_bot' ? 'Telegram Bot' : 'POS Web' ?>
                                </span>
                            </td>
                            <td class="text-end fw-semibold"><?= Helper::formatRupiah($t['grand_total']) ?></td>
                            <td><span class="badge bg-success"><?= Helper::e($t['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const ctx = document.getElementById('salesChart');
    if (!ctx) return;
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?= json_encode($chartLabels) ?>,
            datasets: [{
                label: 'Omzet (Rp)',
                data: <?= json_encode($chartValues) ?>,
                borderColor: '#ff7a18',
                backgroundColor: 'rgba(255, 122, 24, 0.16)',
                fill: true,
                tension: 0.35
            }]
        },
        options: {
            plugins: { legend: { display: false } },
            scales: {
                x: { ticks: { color: '#94a3b8' }, grid: { color: '#293552' } },
                y: { ticks: { color: '#94a3b8' }, grid: { color: '#293552' } }
            }
        }
    });
});
</script>

<?php require_once __DIR__ . '/partials/footer.php'; ?>
