<?php
require_once dirname(__DIR__) . '/core/bootstrap.php';
Auth::requireRole(['owner', 'admin', 'kasir']);

$userId = (int) Auth::id();

// AJAX endpoint pencarian produk untuk POS
if (isset($_GET['ajax_search'])) {
    $rows = ProductService::searchForPos($_GET['ajax_search'], 15);
    Helper::jsonResponse(['ok' => true, 'products' => $rows]);
}

// Handle POST: Buka/Tutup Sesi Kasir atau Proses Transaksi
if (Helper::isPost()) {
    Csrf::requireValid();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'open_session') {
            PosService::openCashSession($userId, (float) ($_POST['opening_balance'] ?? 0), $_POST['notes'] ?? '');
            Helper::setFlash('success', 'Sesi kasir berhasil dibuka.');
            Helper::redirect('admin/pos.php');
        } elseif ($action === 'close_session') {
            PosService::closeCashSession((int) $_POST['session_id'], $userId, (float) ($_POST['closing_balance'] ?? 0), $_POST['notes'] ?? '');
            Helper::setFlash('success', 'Sesi kasir berhasil ditutup.');
            Helper::redirect('admin/pos.php');
        } elseif ($action === 'checkout') {
            $items = json_decode($_POST['cart_json'] ?? '[]', true);
            $payments = json_decode($_POST['payments_json'] ?? '[]', true);
            $trx = PosService::createSale($items, $payments, $userId, [
                'customer_id'     => !empty($_POST['customer_id']) ? (int) $_POST['customer_id'] : null,
                'discount_amount' => (float) ($_POST['discount_amount'] ?? 0),
                'notes'           => $_POST['notes'] ?? '',
                'channel'         => 'pos_web',
            ]);
            Helper::setFlash('success', 'Transaksi ' . $trx['invoice_number'] . ' berhasil disimpan!');
            Helper::redirect('admin/transactions.php?view=' . $trx['id']);
        }
    } catch (Throwable $e) {
        Helper::setFlash('danger', $e->getMessage());
        Helper::redirect('admin/pos.php');
    }
}

$pageTitle = 'Kasir (POS Web)';
require_once __DIR__ . '/partials/header.php';

$openSession = PosService::getOpenCashSession($userId);
$customers = CustomerService::list();
$taxEnabled = Helper::getSetting('tax_enabled', '0') === '1';
$taxRate = (float) Helper::getSetting('tax_rate', '11');
?>

<div class="card card-dark p-3 mb-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <?php if ($openSession): ?>
                <span class="badge bg-success me-2">Sesi Kasir Aktif</span>
                <span class="small text-secondary">Dibuka: <?= date('d/m/Y H:i', strtotime($openSession['opened_at'])) ?> | Modal Awal: <?= Helper::formatRupiah($openSession['opening_balance']) ?></span>
            <?php else: ?>
                <span class="badge bg-warning text-dark me-2">Sesi Kasir Belum Dibuka</span>
                <span class="small text-secondary">Anda tetap bisa bertransaksi, atau buka sesi untuk pencatatan kas laci.</span>
            <?php endif; ?>
        </div>
        <div>
            <?php if ($openSession): ?>
                <button class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#closeSessionModal">Tutup Sesi Kasir</button>
            <?php else: ?>
                <button class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#openSessionModal">Buka Sesi Kasir</button>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card card-dark p-3 h-100">
            <div class="input-group mb-3">
                <span class="input-group-text bg-dark border-secondary"><i class="bi bi-search"></i></span>
                <input type="text" id="posSearch" class="form-control" placeholder="Cari nama sparepart, SKU, atau scan barcode...">
            </div>
            <div class="table-responsive">
                <table class="table table-dark-custom table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>SKU</th>
                            <th>Produk</th>
                            <th class="text-end">Harga</th>
                            <th class="text-center">Stok</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody id="posSearchResults">
                        <tr><td colspan="5" class="text-center text-secondary py-4">Ketik kata kunci produk untuk mulai mencari...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card card-dark p-3">
            <h6 class="fw-semibold mb-3"><i class="bi bi-cart3 text-warning me-2"></i>Keranjang Belanja</h6>
            <form method="post" id="posCheckoutForm">
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="checkout">
                <input type="hidden" name="cart_json" id="cartJsonInput">
                <input type="hidden" name="payments_json" id="paymentsJsonInput">

                <div class="mb-2">
                    <label class="form-label small">Pelanggan (Opsional)</label>
                    <select name="customer_id" class="form-select form-select-sm">
                        <option value="">-- Pelanggan Umum (Walk-in) --</option>
                        <?php foreach ($customers as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"><?= Helper::e($c['name']) ?> (<?= Helper::e($c['phone']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="table-responsive mb-3" style="max-height: 240px;">
                    <table class="table table-dark-custom table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Item</th>
                                <th width="80">Qty</th>
                                <th class="text-end">Subtotal</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="posCartBody">
                            <tr><td colspan="4" class="text-center text-secondary py-3">Keranjang kosong</td></tr>
                        </tbody>
                    </table>
                </div>

                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small">Diskon Total (Rp)</label>
                        <input type="number" name="discount_amount" id="posDiscount" class="form-control form-control-sm" value="0" min="0">
                    </div>
                    <div class="col-6">
                        <label class="form-label small">Metode Pembayaran</label>
                        <select id="posPayMethod" class="form-select form-select-sm">
                            <option value="cash">Tunai (Cash)</option>
                            <option value="qris">QRIS</option>
                            <option value="bank_transfer">Transfer Bank</option>
                            <option value="debit_credit">Debit / Kredit</option>
                        </select>
                    </div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small">Jumlah Bayar (Rp)</label>
                        <input type="number" id="posPayAmount" class="form-control form-control-sm" value="0" min="0">
                    </div>
                    <div class="col-6">
                        <label class="form-label small">No. Referensi (Opsional)</label>
                        <input type="text" id="posPayRef" class="form-control form-control-sm" placeholder="Ref QRIS/Transfer">
                    </div>
                </div>

                <div class="border-top border-secondary pt-2 mb-3 small">
                    <div class="d-flex justify-content-between"><span>Subtotal:</span><strong id="lblSubtotal">Rp 0</strong></div>
                    <?php if ($taxEnabled): ?>
                    <div class="d-flex justify-content-between"><span>Pajak (<?= $taxRate ?>%):</span><strong id="lblTax">Rp 0</strong></div>
                    <?php endif; ?>
                    <div class="d-flex justify-content-between fs-6 text-warning mt-1"><span>Grand Total:</span><strong id="lblGrandTotal">Rp 0</strong></div>
                    <div class="d-flex justify-content-between text-success"><span>Kembalian:</span><strong id="lblChange">Rp 0</strong></div>
                </div>

                <div class="mb-3">
                    <input type="text" name="notes" class="form-control form-control-sm" placeholder="Catatan transaksi (opsional)">
                </div>

                <button type="submit" class="btn btn-accent w-100 py-2" id="btnCheckout">
                    <i class="bi bi-check2-circle me-1"></i> Simpan &amp; Cetak Struk
                </button>
            </form>
        </div>
    </div>
</div>

<!-- Modal Buka Sesi -->
<div class="modal fade" id="openSessionModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="open_session">
            <div class="modal-header"><h5 class="modal-title">Buka Sesi Kasir</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Modal Awal Laci (Rp)</label>
                    <input type="number" name="opening_balance" class="form-control" value="0" min="0" required>
                </div>
                <div class="mb-0">
                    <label class="form-label">Catatan</label>
                    <input type="text" name="notes" class="form-control">
                </div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-accent">Buka Sesi</button></div>
        </form>
    </div>
</div>

<!-- Modal Tutup Sesi -->
<?php if ($openSession): ?>
<div class="modal fade" id="closeSessionModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="close_session">
            <input type="hidden" name="session_id" value="<?= (int) $openSession['id'] ?>">
            <div class="modal-header"><h5 class="modal-title">Tutup Sesi Kasir</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Total Uang Tunai Aktual di Laci (Rp)</label>
                    <input type="number" name="closing_balance" class="form-control" min="0" required>
                </div>
                <div class="mb-0">
                    <label class="form-label">Catatan</label>
                    <input type="text" name="notes" class="form-control">
                </div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-danger">Tutup Sesi</button></div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
const TAX_ENABLED = <?= $taxEnabled ? 'true' : 'false' ?>;
const TAX_RATE = <?= $taxRate ?>;
let cart = [];

function fmtRp(n) {
    return 'Rp ' + Math.round(n).toLocaleString('id-ID');
}

function renderCart() {
    const tbody = document.getElementById('posCartBody');
    if (cart.length === 0) {
        tbody.innerHTML = '<tr><td colspan="4" class="text-center text-secondary py-3">Keranjang kosong</td></tr>';
    } else {
        tbody.innerHTML = cart.map((item, idx) => `
            <tr>
                <td>
                    <div class="small fw-semibold">${item.name}</div>
                    <div class="text-secondary" style="font-size:0.72rem;">${fmtRp(item.price)}</div>
                </td>
                <td>
                    <input type="number" class="form-control form-control-sm" value="${item.qty}" min="1" max="${item.stock}" onchange="updateQty(${idx}, this.value)">
                </td>
                <td class="text-end small fw-semibold">${fmtRp(item.price * item.qty)}</td>
                <td><button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" onclick="removeItem(${idx})">&times;</button></td>
            </tr>
        `).join('');
    }
    recalcTotals();
}

function recalcTotals() {
    const subtotal = cart.reduce((s, i) => s + (i.price * i.qty), 0);
    const discount = Math.max(0, parseFloat(document.getElementById('posDiscount').value || 0));
    const afterDisc = Math.max(0, subtotal - discount);
    const tax = TAX_ENABLED ? Math.round(afterDisc * (TAX_RATE / 100)) : 0;
    const grand = afterDisc + tax;
    const paid = parseFloat(document.getElementById('posPayAmount').value || 0);
    const change = Math.max(0, paid - grand);

    document.getElementById('lblSubtotal').textContent = fmtRp(subtotal);
    const lblTax = document.getElementById('lblTax');
    if (lblTax) lblTax.textContent = fmtRp(tax);
    document.getElementById('lblGrandTotal').textContent = fmtRp(grand);
    document.getElementById('lblChange').textContent = fmtRp(change);
}

function addToCart(p) {
    if (p.stock <= 0) { alert('Stok produk habis!'); return; }
    const existing = cart.find(i => i.product_id === p.id);
    if (existing) {
        if (existing.qty + 1 > p.stock) { alert('Melebihi stok tersedia!'); return; }
        existing.qty += 1;
    } else {
        cart.push({ product_id: p.id, name: p.name, price: parseFloat(p.sell_price), qty: 1, stock: parseInt(p.stock) });
    }
    renderCart();
}

function updateQty(idx, val) {
    const q = Math.max(1, Math.min(cart[idx].stock, parseInt(val || 1)));
    cart[idx].qty = q;
    renderCart();
}

function removeItem(idx) {
    cart.splice(idx, 1);
    renderCart();
}

let searchTimer = null;
document.getElementById('posSearch').addEventListener('input', (e) => {
    clearTimeout(searchTimer);
    const q = e.target.value.trim();
    if (!q) return;
    searchTimer = setTimeout(async () => {
        const res = await fetch('pos.php?ajax_search=' + encodeURIComponent(q));
        const data = await res.json();
        const tbody = document.getElementById('posSearchResults');
        if (!data.products || data.products.length === 0) {
            tbody.innerHTML = '<tr><td colspan="5" class="text-center text-secondary py-3">Produk tidak ditemukan.</td></tr>';
            return;
        }
        tbody.innerHTML = data.products.map(p => `
            <tr>
                <td class="small text-secondary">${p.sku}</td>
                <td><div class="fw-semibold small">${p.name}</div><div class="text-secondary" style="font-size:0.72rem;">${p.brand_name} • ${p.category_name}</div></td>
                <td class="text-end small fw-semibold">${fmtRp(p.sell_price)}</td>
                <td class="text-center"><span class="badge ${p.stock > 0 ? 'bg-success' : 'bg-danger'}">${p.stock}</span></td>
                <td class="text-end"><button type="button" class="btn btn-sm btn-accent" onclick='addToCart(${JSON.stringify(p)})'>+ Tambah</button></td>
            </tr>
        `).join('');
    }, 250);
});

document.getElementById('posDiscount').addEventListener('input', recalcTotals);
document.getElementById('posPayAmount').addEventListener('input', recalcTotals);

document.getElementById('posCheckoutForm').addEventListener('submit', (e) => {
    if (cart.length === 0) {
        e.preventDefault();
        alert('Keranjang belanja masih kosong!');
        return;
    }
    document.getElementById('cartJsonInput').value = JSON.stringify(cart.map(i => ({ product_id: i.product_id, qty: i.qty })));
    document.getElementById('paymentsJsonInput').value = JSON.stringify([{
        method: document.getElementById('posPayMethod').value,
        amount: parseFloat(document.getElementById('posPayAmount').value || 0),
        reference: document.getElementById('posPayRef').value.trim()
    }]);
});
</script>

<?php require_once __DIR__ . '/partials/footer.php'; ?>
