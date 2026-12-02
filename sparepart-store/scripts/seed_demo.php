<?php
/**
 * Isi data demo ke database lewat REST API.
 *
 * Jalankan dari terminal:
 *   php scripts/seed_demo.php
 *
 * Membaca APP_URL dan API_KEY dari .env. Aman dijalankan berulang:
 * supplier/pelanggan/produk dicocokkan berdasarkan nama/SKU, dan transaksi
 * contoh hanya dibuat jika belum ada transaksi sama sekali.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/Env.php';

Env::load(dirname(__DIR__) . '/.env');

$baseUrl = rtrim((string) Env::get('APP_URL', 'http://localhost'), '/') . '/api';
$apiKey  = (string) Env::get('API_KEY', '');

if ($apiKey === '') {
    fwrite(STDERR, "API_KEY belum diisi di .env\n");
    exit(1);
}

/**
 * Helper HTTP: panggil endpoint REST API dan kembalikan status + body.
 *
 * @param string     $method  GET / POST / DELETE
 * @param string     $path    Path relatif, mis. '/products'
 * @param array|null $payload Data JSON yang dikirim (null = tanpa body)
 * @return array{status:int, body:mixed}
 */
function api(string $method, string $path, ?array $payload = null): array
{
    global $baseUrl, $apiKey;

    $ch = curl_init($baseUrl . $path);
    $headers = [
        'Accept: application/json',
        'X-API-Key: ' . $apiKey,
        'X-User-Id: 1',
    ];

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_TIMEOUT        => 30,
    ]);

    if ($payload !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE));
    }

    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $raw    = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error  = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        fwrite(STDERR, "Gagal menghubungi API: {$error}\n");
        exit(1);
    }

    $body = json_decode($raw, true);
    if ($status >= 400) {
        fwrite(STDERR, "[{$method} {$path}] HTTP {$status}: {$raw}\n");
    }

    return ['status' => $status, 'body' => $body];
}

/**
 * Pastikan respons API sukses (HTTP < 400 dan ok = true).
 * Bila gagal, script berhenti agar data demo tidak setengah jadi.
 */
function check(array $res, string $label): array
{
    if ($res['status'] >= 400 || !is_array($res['body']) || empty($res['body']['ok'])) {
        fwrite(STDERR, "GAGAL: {$label}\n");
        exit(1);
    }

    return $res['body']['data'] ?? [];
}

echo "API: {$baseUrl}\n\n";

// ---------------------------------------------------------------------------
// 1. Supplier — dibuat hanya bila namanya belum ada (idempotent).
//    $supplierByName dipakai sebagai peta nama -> id untuk langkah berikutnya.
// ---------------------------------------------------------------------------
$supplierData = [
    ['name' => 'PT Digital Nusantara', 'contact_person' => 'Rudi Hartono', 'phone' => '021-5550101', 'email' => 'sales@digitalnusantara.co.id', 'address' => 'Jakarta Pusat'],
    ['name' => 'CV Sumber Komputer', 'contact_person' => 'Lina Marlina', 'phone' => '022-7770202', 'email' => 'order@sumberkomputer.id', 'address' => 'Bandung'],
];

$suppliers = check(api('GET', '/suppliers'), 'daftar supplier');
$supplierByName = [];
foreach ($suppliers as $s) {
    $supplierByName[$s['name']] = (int) $s['id'];
}

foreach ($supplierData as $s) {
    if (isset($supplierByName[$s['name']])) {
        echo "- Supplier sudah ada: {$s['name']}\n";
        continue;
    }
    $row = check(api('POST', '/suppliers', $s), 'tambah supplier ' . $s['name']);
    $supplierByName[$s['name']] = (int) $row['id'];
    echo "+ Supplier dibuat: {$s['name']}\n";
}

// ---------------------------------------------------------------------------
// 2. Pelanggan — pola sama: cocokkan berdasarkan nama agar aman diulang.
// ---------------------------------------------------------------------------
$customerData = [
    ['name' => 'Budi Santoso', 'phone' => '0812-3456-7890', 'address' => 'Jl. Merdeka No. 10, Jakarta'],
    ['name' => 'Siti Rahmawati', 'phone' => '0813-2233-4455', 'address' => 'Jl. Asia Afrika No. 25, Bandung'],
    ['name' => 'Andi Pratama', 'phone' => '0857-8899-1122', 'address' => 'Jl. Pemuda No. 7, Surabaya'],
];

$customers = check(api('GET', '/customers'), 'daftar pelanggan');
$customerByName = [];
foreach ($customers as $c) {
    $customerByName[$c['name']] = (int) $c['id'];
}

foreach ($customerData as $c) {
    if (isset($customerByName[$c['name']])) {
        echo "- Pelanggan sudah ada: {$c['name']}\n";
        continue;
    }
    $row = check(api('POST', '/customers', $c), 'tambah pelanggan ' . $c['name']);
    $customerByName[$c['name']] = (int) $row['id'];
    echo "+ Pelanggan dibuat: {$c['name']}\n";
}

// ---------------------------------------------------------------------------
// 3. Produk — SKU dipakai sebagai kunci unik.
//    category_id & brand_id dicari dari nama kategori/merek yang sudah ada.
// ---------------------------------------------------------------------------
$productData = [
    ['sku' => 'CPU-INT-I5-12400F', 'name' => 'Intel Core i5-12400F', 'category' => 'Processor', 'brand' => 'Intel', 'cost_price' => 1850000, 'sell_price' => 2150000, 'stock' => 8, 'min_stock' => 2, 'unit' => 'pcs'],
    ['sku' => 'MB-ASUS-B660M', 'name' => 'ASUS Prime B660M-A DDR4', 'category' => 'Motherboard', 'brand' => 'ASUS', 'cost_price' => 1450000, 'sell_price' => 1699000, 'stock' => 6, 'min_stock' => 2, 'unit' => 'pcs'],
    ['sku' => 'RAM-KNG-16-DDR4', 'name' => 'Kingston Fury Beast 16GB DDR4 3200', 'category' => 'RAM', 'brand' => 'Kingston', 'cost_price' => 650000, 'sell_price' => 785000, 'stock' => 12, 'min_stock' => 4, 'unit' => 'pcs'],
    ['sku' => 'SSD-SAM-980-1TB', 'name' => 'Samsung 980 NVMe 1TB', 'category' => 'SSD', 'brand' => 'Samsung', 'cost_price' => 950000, 'sell_price' => 1150000, 'stock' => 10, 'min_stock' => 3, 'unit' => 'pcs'],
    ['sku' => 'HDD-SEA-1TB', 'name' => 'Seagate Barracuda 1TB', 'category' => 'HDD', 'brand' => 'Seagate', 'cost_price' => 520000, 'sell_price' => 625000, 'stock' => 15, 'min_stock' => 5, 'unit' => 'pcs'],
    ['sku' => 'VGA-MSI-RTX3060', 'name' => 'MSI GeForce RTX 3060 Ventus 12GB', 'category' => 'VGA', 'brand' => 'MSI', 'cost_price' => 3900000, 'sell_price' => 4450000, 'stock' => 4, 'min_stock' => 2, 'unit' => 'pcs'],
    ['sku' => 'PSU-CRS-650', 'name' => 'Corsair CV650 650W 80+ Bronze', 'category' => 'Power Supply', 'brand' => 'Corsair', 'cost_price' => 675000, 'sell_price' => 799000, 'stock' => 9, 'min_stock' => 3, 'unit' => 'pcs'],
    ['sku' => 'CASE-CM-MB511', 'name' => 'Cooler Master MasterBox MB511', 'category' => 'Casing', 'brand' => 'Cooler Master', 'cost_price' => 550000, 'sell_price' => 675000, 'stock' => 7, 'min_stock' => 2, 'unit' => 'pcs'],
    ['sku' => 'COOL-DC-AK620', 'name' => 'DeepCool AK620 Air Cooler', 'category' => 'Cooling System', 'brand' => 'DeepCool', 'cost_price' => 620000, 'sell_price' => 749000, 'stock' => 8, 'min_stock' => 2, 'unit' => 'pcs'],
    ['sku' => 'MON-SAM-24', 'name' => 'Samsung LS24 24" IPS', 'category' => 'Monitor', 'brand' => 'Samsung', 'cost_price' => 1250000, 'sell_price' => 1499000, 'stock' => 5, 'min_stock' => 2, 'unit' => 'pcs'],
    ['sku' => 'KB-LOG-K120', 'name' => 'Logitech K120 Keyboard', 'category' => 'Keyboard', 'brand' => 'Logitech', 'cost_price' => 120000, 'sell_price' => 159000, 'stock' => 20, 'min_stock' => 5, 'unit' => 'pcs'],
    ['sku' => 'MS-LOG-M90', 'name' => 'Logitech M90 Mouse', 'category' => 'Mouse', 'brand' => 'Logitech', 'cost_price' => 65000, 'sell_price' => 89000, 'stock' => 25, 'min_stock' => 5, 'unit' => 'pcs'],
    ['sku' => 'KBL-HDMI-2M', 'name' => 'Kabel HDMI 2 Meter', 'category' => 'Kabel dan Aksesori', 'brand' => 'Generic / OEM', 'cost_price' => 25000, 'sell_price' => 45000, 'stock' => 30, 'min_stock' => 10, 'unit' => 'pcs'],
];

$categories = check(api('GET', '/categories'), 'daftar kategori');
$categoryByName = [];
foreach ($categories as $c) {
    $categoryByName[$c['name']] = (int) $c['id'];
}

$brands = check(api('GET', '/brands'), 'daftar brand');
$brandByName = [];
foreach ($brands as $b) {
    $brandByName[$b['name']] = (int) $b['id'];
}

$products = check(api('GET', '/products?limit=500'), 'daftar produk');
$productBySku = [];
foreach ($products as $p) {
    $productBySku[$p['sku']] = $p;
}

foreach ($productData as $p) {
    if (isset($productBySku[$p['sku']])) {
        echo "- Produk sudah ada: {$p['sku']}\n";
        continue;
    }
    if (!isset($categoryByName[$p['category']], $brandByName[$p['brand']])) {
        fwrite(STDERR, "Kategori/brand tidak ditemukan untuk {$p['sku']}\n");
        exit(1);
    }

    $payload = [
        'sku'         => $p['sku'],
        'name'        => $p['name'],
        'category_id' => $categoryByName[$p['category']],
        'brand_id'    => $brandByName[$p['brand']],
        'cost_price'  => $p['cost_price'],
        'sell_price'  => $p['sell_price'],
        'stock'       => $p['stock'],
        'min_stock'   => $p['min_stock'],
        'unit'        => $p['unit'],
        'description' => $p['name'],
        'status'      => 'active',
    ];

    $row = check(api('POST', '/products', $payload), 'tambah produk ' . $p['sku']);
    $productBySku[$p['sku']] = $row;
    echo "+ Produk dibuat: {$p['sku']} — {$p['name']} (stok {$p['stock']})\n";
}

// ---------------------------------------------------------------------------
// 4. Transaksi penjualan contoh — hanya dibuat sekali (bila belum ada transaksi),
//    supaya stok dan laporan tidak bertambah setiap script dijalankan.
// ---------------------------------------------------------------------------
// Baca setting pajak agar nominal pembayaran contoh sama dengan grand total
// yang dihitung server (bila tax_enabled = 1).
$settingRows = check(api('GET', '/settings'), 'daftar setting');
$settings = [];
foreach ($settingRows as $st) {
    $settings[$st['setting_key']] = (string) ($st['setting_value'] ?? '');
}
$taxEnabled = ($settings['tax_enabled'] ?? '0') === '1';
$taxRate = (float) ($settings['tax_rate'] ?? 11);

$transactions = check(api('GET', '/transactions'), 'daftar transaksi');
if ($transactions !== []) {
    echo "\n- Transaksi sudah ada (" . count($transactions) . "), contoh penjualan dilewati.\n";
} else {
    $demoSales = [
        [
            'customer' => 'Budi Santoso',
            'items'    => [['sku' => 'CPU-INT-I5-12400F', 'qty' => 1], ['sku' => 'RAM-KNG-16-DDR4', 'qty' => 2], ['sku' => 'SSD-SAM-980-1TB', 'qty' => 1]],
            'notes'    => 'Demo: rakitan PC kantor',
        ],
        [
            'customer' => 'Siti Rahmawati',
            'items'    => [['sku' => 'KB-LOG-K120', 'qty' => 2], ['sku' => 'MS-LOG-M90', 'qty' => 2], ['sku' => 'KBL-HDMI-2M', 'qty' => 1]],
            'notes'    => 'Demo: aksesori',
        ],
        [
            'customer' => 'Andi Pratama',
            'items'    => [['sku' => 'PSU-CRS-650', 'qty' => 1], ['sku' => 'CASE-CM-MB511', 'qty' => 1], ['sku' => 'MON-SAM-24', 'qty' => 1]],
            'notes'    => 'Demo: upgrade casing + monitor',
        ],
    ];

    foreach ($demoSales as $sale) {
        // Ubah daftar SKU menjadi format yang diminta API: product_id + qty.
        $items = [];
        $total = 0;
        foreach ($sale['items'] as $item) {
            $product = $productBySku[$item['sku']] ?? null;
            if (!$product) {
                fwrite(STDERR, "Produk {$item['sku']} tidak ditemukan untuk transaksi demo.\n");
                exit(1);
            }
            $items[] = ['product_id' => (int) $product['id'], 'qty' => $item['qty']];
            $total += (float) $product['sell_price'] * $item['qty'];
        }

        // Pajak mengikuti setting server (dibulatkan ke atas agar tidak kurang bayar).
        if ($taxEnabled) {
            $total += round($total * ($taxRate / 100), 2);
        }

        $payload = [
            'customer_id' => $customerByName[$sale['customer']] ?? null,
            'items'       => $items,
            'payments'    => [['method' => 'cash', 'amount' => ceil($total)]],
            'notes'       => $sale['notes'],
            'user_id'     => 1,
        ];

        $trx = check(api('POST', '/sales', $payload), 'transaksi demo ' . $sale['customer']);
        $invoice = $trx['invoice_number'] ?? '(tanpa nomor)';
        echo "+ Transaksi dibuat: {$invoice} — {$sale['customer']}\n";
    }
}

echo "\nSelesai. Data demo siap dipakai di bot: /stok, /produk, /menu, /laporan.\n";
