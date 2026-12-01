<?php
Auth::requireLogin();
$currentUser = Auth::user();
$currentPage = basename($_SERVER['PHP_SELF']);
$storeName = Helper::getSetting('store_name', 'Sparepart Store');
$flash = Helper::getFlash();

$canPos       = Auth::hasRole(['owner', 'admin', 'kasir']);
$canInventory = Auth::hasRole(['owner', 'admin', 'gudang']);
$canAdmin     = Auth::hasRole(['owner', 'admin']);
$isOwner      = Auth::hasRole(['owner']);
?>
<!DOCTYPE html>
<html lang="id" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= Helper::e($pageTitle ?? 'Dashboard') ?> — <?= Helper::e($storeName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= Helper::url('assets/css/style.css') ?>" rel="stylesheet">
</head>
<body>
<div class="app-wrapper">
    <aside class="sidebar" id="appSidebar">
        <div class="sidebar-brand">
            <span class="brand-badge"><i class="bi bi-cpu-fill"></i></span>
            <span class="text-truncate"><?= Helper::e($storeName) ?></span>
        </div>
        <nav class="nav flex-column pb-4">
            <div class="sidebar-section">Utama</div>
            <a class="nav-link <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>" href="<?= Helper::url('admin/dashboard.php') ?>">
                <i class="bi bi-speedometer2"></i> Dashboard
            </a>
            <?php if ($canPos): ?>
            <a class="nav-link <?= $currentPage === 'pos.php' ? 'active' : '' ?>" href="<?= Helper::url('admin/pos.php') ?>">
                <i class="bi bi-calculator"></i> Kasir (POS Web)
            </a>
            <?php endif; ?>

            <div class="sidebar-section">Katalog &amp; Stok</div>
            <a class="nav-link <?= $currentPage === 'products.php' ? 'active' : '' ?>" href="<?= Helper::url('admin/products.php') ?>">
                <i class="bi bi-box-seam"></i> Produk
            </a>
            <?php if ($canAdmin): ?>
            <a class="nav-link <?= $currentPage === 'categories.php' ? 'active' : '' ?>" href="<?= Helper::url('admin/categories.php') ?>">
                <i class="bi bi-tags"></i> Kategori
            </a>
            <a class="nav-link <?= $currentPage === 'brands.php' ? 'active' : '' ?>" href="<?= Helper::url('admin/brands.php') ?>">
                <i class="bi bi-award"></i> Brand
            </a>
            <?php endif; ?>
            <?php if ($canInventory): ?>
            <a class="nav-link <?= $currentPage === 'inventory.php' ? 'active' : '' ?>" href="<?= Helper::url('admin/inventory.php') ?>">
                <i class="bi bi-arrow-left-right"></i> Inventaris
            </a>
            <a class="nav-link <?= $currentPage === 'stock_opname.php' ? 'active' : '' ?>" href="<?= Helper::url('admin/stock_opname.php') ?>">
                <i class="bi bi-clipboard-check"></i> Stok Opname
            </a>
            <a class="nav-link <?= $currentPage === 'suppliers.php' ? 'active' : '' ?>" href="<?= Helper::url('admin/suppliers.php') ?>">
                <i class="bi bi-truck"></i> Supplier
            </a>
            <a class="nav-link <?= $currentPage === 'purchases.php' ? 'active' : '' ?>" href="<?= Helper::url('admin/purchases.php') ?>">
                <i class="bi bi-bag-plus"></i> Pembelian
            </a>
            <?php endif; ?>

            <div class="sidebar-section">Penjualan &amp; Keuangan</div>
            <?php if ($canPos): ?>
            <a class="nav-link <?= $currentPage === 'transactions.php' ? 'active' : '' ?>" href="<?= Helper::url('admin/transactions.php') ?>">
                <i class="bi bi-receipt"></i> Transaksi
            </a>
            <a class="nav-link <?= $currentPage === 'customers.php' ? 'active' : '' ?>" href="<?= Helper::url('admin/customers.php') ?>">
                <i class="bi bi-people"></i> Pelanggan
            </a>
            <a class="nav-link <?= $currentPage === 'payments.php' ? 'active' : '' ?>" href="<?= Helper::url('admin/payments.php') ?>">
                <i class="bi bi-credit-card"></i> Pembayaran
            </a>
            <a class="nav-link <?= $currentPage === 'returns.php' ? 'active' : '' ?>" href="<?= Helper::url('admin/returns.php') ?>">
                <i class="bi bi-arrow-return-left"></i> Retur
            </a>
            <?php endif; ?>
            <?php if ($canAdmin): ?>
            <a class="nav-link <?= $currentPage === 'expenses.php' ? 'active' : '' ?>" href="<?= Helper::url('admin/expenses.php') ?>">
                <i class="bi bi-cash-stack"></i> Pengeluaran
            </a>
            <a class="nav-link <?= $currentPage === 'reports.php' ? 'active' : '' ?>" href="<?= Helper::url('admin/reports.php') ?>">
                <i class="bi bi-graph-up-arrow"></i> Laporan
            </a>
            <?php endif; ?>

            <?php if ($canAdmin): ?>
            <div class="sidebar-section">Sistem</div>
            <a class="nav-link <?= $currentPage === 'users.php' ? 'active' : '' ?>" href="<?= Helper::url('admin/users.php') ?>">
                <i class="bi bi-person-badge"></i> Manajemen Pengguna
            </a>
            <?php endif; ?>
            <?php if ($isOwner): ?>
            <a class="nav-link <?= $currentPage === 'settings.php' ? 'active' : '' ?>" href="<?= Helper::url('admin/settings.php') ?>">
                <i class="bi bi-gear"></i> Pengaturan
            </a>
            <?php endif; ?>
        </nav>
    </aside>

    <div class="main-content">
        <header class="topbar">
            <div class="d-flex align-items-center gap-3">
                <button class="btn btn-outline-secondary btn-sm d-lg-none" id="sidebarToggle" type="button">
                    <i class="bi bi-list"></i>
                </button>
                <h5 class="mb-0 fw-semibold"><?= Helper::e($pageTitle ?? 'Dashboard') ?></h5>
            </div>
            <div class="d-flex align-items-center gap-3">
                <span class="badge bg-dark border border-secondary text-uppercase">
                    <i class="bi bi-shield-check text-warning me-1"></i><?= Helper::e($currentUser['role']) ?>
                </span>
                <span class="small text-secondary d-none d-sm-inline"><?= Helper::e($currentUser['name']) ?></span>
                <a href="<?= Helper::url('admin/logout.php') ?>" class="btn btn-outline-danger btn-sm">
                    <i class="bi bi-box-arrow-right"></i> <span class="d-none d-md-inline">Keluar</span>
                </a>
            </div>
        </header>

        <main class="p-3 p-md-4 flex-grow-1">
            <?php if ($flash): ?>
            <div class="alert alert-<?= Helper::e($flash['type']) ?> alert-dismissible fade show" role="alert">
                <?= Helper::e($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>
