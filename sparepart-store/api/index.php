<?php
/**
 * index.php (folder api) — Router REST API.
 *
 * Cara kerja singkat:
 *   1. Terima request, pecah URL menjadi segmen, mis. /api/products/6/movements
 *      menjadi ['products', '6', 'movements'].
 *   2. Cek API key (kecuali endpoint /api/health yang memang publik).
 *   3. Pilih blok `case` sesuai segmen pertama (resource), lalu lihat method
 *      HTTP (GET/POST/PUT/DELETE) untuk menentukan aksi.
 *   4. Semua balasan berbentuk JSON dengan pola {"ok": true, "data": ...}.
 *
 * Pola penamaan: index 0 = resource, index 1 = id, index 2 = sub-aksi.
 * Semua endpoint selain /api/health memerlukan API key dari .env.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/bootstrap.php';
require_once ROOT_PATH . '/core/ApiAuth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

/**
 * Kirim respons JSON lalu hentikan skrip.
 * Tipe `never` menandakan fungsi ini tidak pernah kembali ke pemanggil.
 */
function respond(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Kirim respons gagal dengan format standar {"ok": false, "error": "..."}.
 * $extra dipakai untuk menambahkan data lain (mis. daftar field yang kurang).
 */
function fail(string $message, int $status = 400, array $extra = []): never
{
    respond(array_merge(['ok' => false, 'error' => $message], $extra), $status);
}

/**
 * Baca body request (JSON) dan ubah menjadi array PHP.
 *
 * `static $data` membuat hasil parsing disimpan sekali per request,
 * jadi body tidak perlu dibaca ulang berkali-kali.
 */
function input(): array
{
    static $data = null;
    if ($data !== null) {
        return $data;
    }
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        $data = [];
        return $data;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        fail('Body request harus JSON object yang valid.', 400);
    }
    $data = $decoded;
    return $data;
}

/**
 * Ambil satu field dari array, atau nilai default bila tidak ada.
 * mixed = boleh tipe apa saja (string, int, array, null).
 */
function field(array $data, string $key, mixed $default = null): mixed
{
    return array_key_exists($key, $data) ? $data[$key] : $default;
}

/**
 * Pastikan field wajib terisi. Bila ada yang kosong, balas HTTP 422
 * (Unprocessable Entity) beserta daftar field yang kurang.
 */
function requireFields(array $data, array $fields): void
{
    $missing = [];
    foreach ($fields as $f) {
        if (!isset($data[$f]) || (is_string($data[$f]) && trim($data[$f]) === '')) {
            $missing[] = $f;
        }
    }
    if ($missing) {
        fail('Field wajib belum diisi: ' . implode(', ', $missing), 422);
    }
}

/**
 * Tentukan ID pelaku aksi (untuk audit log).
 * Prioritas: header X-User-Id, lalu field user_id di body.
 * User diverifikasi dulu ke database agar tidak mencatat ID palsu.
 */
function actorId(?array $data = null): int
{
    $id = Auth::id();
    if ($id === null && $data !== null && !empty($data['user_id'])) {
        $id = (int) $data['user_id'];
    }
    if ($id === null || $id <= 0) {
        fail('Pelaku wajib diidentifikasi: kirim header X-User-Id atau field user_id.', 422);
    }
    $exists = Database::fetchOne('SELECT id FROM users WHERE id = ? LIMIT 1', [$id]);
    if (!$exists) {
        fail('User pelaku tidak ditemukan.', 422);
    }
    Auth::setActor($id);
    return $id;
}

/**
 * Ambil parameter angka dari query string (?limit=10), dengan default.
 * is_scalar dipakai agar aman bila parameter dikirim berupa array.
 */
function intParam(string $key, int $default = 0): int
{
    return isset($_GET[$key]) && is_scalar($_GET[$key]) ? (int) $_GET[$key] : $default;
}

/**
 * Pecah URL menjadi segmen path.
 * Contoh: /api/products/6/movements -> ['products', '6', 'movements'].
 * Bagian sebelum '/api' (folder tempat aplikasi dipasang) dibuang.
 */
function routeSegments(): array
{
    $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $pos = strpos($uri, '/api');
    $path = $pos !== false ? substr($uri, $pos + 4) : $uri;
    $path = '/' . trim($path, '/');
    return $path === '/' ? [] : array_values(array_filter(explode('/', $path), 'strlen'));
}

/**
 * Jalankan stored procedure yang mengembalikan satu baris (CALL ...).
 * closeCursor() wajib dipanggil agar hasil procedure tidak menyebabkan
 * error "Cannot execute queries while other unbuffered queries are active".
 */
function callProcedure(string $sql, array $params): ?array
{
    $stmt = Database::getInstance()->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    $stmt->closeCursor();
    return $row === false ? null : $row;
}

/**
 * Jalankan stored procedure yang mengembalikan banyak baris (CALL ...).
 */
function callProcedureAll(string $sql, array $params): array
{
    $stmt = Database::getInstance()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    $stmt->closeCursor();
    return $rows;
}

// ---------------------------------------------------------------------------
// Health check (tanpa API key)
// ---------------------------------------------------------------------------
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$segments = routeSegments();

if ($method === 'GET' && ($segments[0] ?? '') === 'health' && count($segments) === 1) {
    try {
        $db = Database::fetchOne('SELECT VERSION() AS version');
        respond([
            'ok'      => true,
            'service' => APP_NAME,
            'version' => APP_VERSION,
            'env'     => APP_ENV,
            'database' => ['connected' => true, 'server' => $db['version'] ?? null],
            'time'    => date('c'),
        ]);
    } catch (Throwable $e) {
        respond([
            'ok' => false,
            'error' => 'Database tidak dapat dihubungi.',
            'database' => ['connected' => false],
        ], 503);
    }
}

ApiAuth::authenticate();

try {
    $resource = $segments[0] ?? '';
    $id = isset($segments[1]) && ctype_digit((string) $segments[1]) ? (int) $segments[1] : null;
    $sub = $segments[2] ?? null;

    switch ($resource) {
        // -------------------------------------------------------------------
        // Root API
        // -------------------------------------------------------------------
        case '':
            respond([
                'ok' => true,
                'service' => APP_NAME,
                'version' => APP_VERSION,
                'resources' => [
                    'products', 'categories', 'brands', 'suppliers', 'customers',
                    'users', 'expenses', 'transactions', 'sales', 'purchases',
                    'returns', 'stock-opnames', 'stock-movements', 'settings',
                    'reports', 'audit-logs',
                ],
            ]);

        // -------------------------------------------------------------------
        // Products — daftar, detail, tambah, ubah, hapus, kartu stok, adjust stok
        // -------------------------------------------------------------------
        case 'products':
            if ($method === 'GET' && $id === null) {
                respond(['ok' => true, 'data' => ProductService::list([
                    'search' => trim((string) ($_GET['search'] ?? '')),
                    'category_id' => intParam('category_id'),
                    'brand_id' => intParam('brand_id'),
                    'status' => (string) ($_GET['status'] ?? ''),
                    'low_stock' => intParam('low_stock') === 1,
                    'limit' => min(500, max(0, intParam('limit'))),
                ])]);
            }
            if ($method === 'GET' && $id !== null && $sub === 'movements') {
                respond(['ok' => true, 'data' => InventoryService::listMovements($id, min(500, max(1, intParam('limit', 100))))]);
            }
            if ($method === 'GET' && $id !== null && $sub === null) {
                $product = ProductService::find($id);
                if (!$product) {
                    fail('Produk tidak ditemukan.', 404);
                }
                respond(['ok' => true, 'data' => $product]);
            }
            if ($method === 'POST' && $id === null) {
                $body = input();
                $newId = ProductService::save(null, $body, null, Auth::id());
                respond(['ok' => true, 'message' => 'Produk ditambahkan.', 'data' => ProductService::find($newId)], 201);
            }
            if (in_array($method, ['PUT', 'PATCH'], true) && $id !== null) {
                $existing = ProductService::find($id);
                if (!$existing) {
                    fail('Produk tidak ditemukan.', 404);
                }
                $body = input();
                // Field yang tidak dikirim tetap memakai nilai lama (aman untuk update sebagian).
                $merged = [
                    'sku'          => $body['sku'] ?? $existing['sku'],
                    'barcode'      => $body['barcode'] ?? $existing['barcode'],
                    'name'         => $body['name'] ?? $existing['name'],
                    'category_id'  => $body['category_id'] ?? $existing['category_id'],
                    'brand_id'     => $body['brand_id'] ?? $existing['brand_id'],
                    'cost_price'   => $body['cost_price'] ?? $existing['cost_price'],
                    'sell_price'   => $body['sell_price'] ?? $existing['sell_price'],
                    'min_stock'    => $body['min_stock'] ?? $existing['min_stock'],
                    'unit'         => $body['unit'] ?? $existing['unit'],
                    'description'  => $body['description'] ?? $existing['description'],
                    'status'       => $body['status'] ?? $existing['status'],
                    'existing_image' => $body['image_path'] ?? $existing['image_path'],
                ];
                ProductService::save($id, $merged, null, Auth::id());
                respond(['ok' => true, 'message' => 'Produk diperbarui.', 'data' => ProductService::find($id)]);
            }
            if ($method === 'DELETE' && $id !== null) {
                if (!ProductService::find($id)) {
                    fail('Produk tidak ditemukan.', 404);
                }
                ProductService::delete($id, Auth::id());
                respond(['ok' => true, 'message' => 'Produk dihapus.']);
            }
            if ($method === 'POST' && $id !== null && $sub === 'stock') {
                $body = input();
                $userId = actorId($body);
                $qty = (int) (field($body, 'qty_change', field($body, 'qty', 0)));
                $type = (string) field($body, 'movement_type', 'adjustment');
                $row = callProcedure(
                    'CALL sp_stock_adjust(?, ?, ?, ?, ?, ?, ?)',
                    [$id, $type, $qty, (string) field($body, 'notes', ''), $userId,
                     field($body, 'reference_type', 'manual'), field($body, 'reference_id')]
                );
                respond(['ok' => true, 'message' => 'Stok diperbarui.', 'data' => $row]);
            }
            break;

        // -------------------------------------------------------------------
        // Categories & brands — data master kategori dan merek
        // -------------------------------------------------------------------
        case 'categories':
            if ($method === 'GET' && $id === null) {
                respond(['ok' => true, 'data' => CategoryBrandService::listCategories(intParam('only_active') === 1)]);
            }
            if ($method === 'GET' && $id !== null) {
                $row = Database::fetchOne('SELECT * FROM categories WHERE id = ?', [$id]);
                $row ? respond(['ok' => true, 'data' => $row]) : fail('Kategori tidak ditemukan.', 404);
            }
            if ($method === 'POST' && $id === null) {
                $b = input();
                requireFields($b, ['name']);
                $newId = CategoryBrandService::saveCategory(null, (string) $b['name'], (string) field($b, 'description', ''), (int) field($b, 'is_active', 1));
                respond(['ok' => true, 'data' => ['id' => $newId]], 201);
            }
            if (in_array($method, ['PUT', 'PATCH'], true) && $id !== null) {
                $b = input();
                requireFields($b, ['name']);
                CategoryBrandService::saveCategory($id, (string) $b['name'], (string) field($b, 'description', ''), (int) field($b, 'is_active', 1));
                respond(['ok' => true, 'message' => 'Kategori diperbarui.']);
            }
            if ($method === 'DELETE' && $id !== null) {
                CategoryBrandService::deleteCategory($id);
                respond(['ok' => true, 'message' => 'Kategori dihapus.']);
            }
            break;

        case 'brands':
            if ($method === 'GET' && $id === null) {
                respond(['ok' => true, 'data' => CategoryBrandService::listBrands(intParam('only_active') === 1)]);
            }
            if ($method === 'GET' && $id !== null) {
                $row = Database::fetchOne('SELECT * FROM brands WHERE id = ?', [$id]);
                $row ? respond(['ok' => true, 'data' => $row]) : fail('Brand tidak ditemukan.', 404);
            }
            if ($method === 'POST' && $id === null) {
                $b = input();
                requireFields($b, ['name']);
                $newId = CategoryBrandService::saveBrand(null, (string) $b['name'], (string) field($b, 'description', ''), (int) field($b, 'is_active', 1));
                respond(['ok' => true, 'data' => ['id' => $newId]], 201);
            }
            if (in_array($method, ['PUT', 'PATCH'], true) && $id !== null) {
                $b = input();
                requireFields($b, ['name']);
                CategoryBrandService::saveBrand($id, (string) $b['name'], (string) field($b, 'description', ''), (int) field($b, 'is_active', 1));
                respond(['ok' => true, 'message' => 'Brand diperbarui.']);
            }
            if ($method === 'DELETE' && $id !== null) {
                CategoryBrandService::deleteBrand($id);
                respond(['ok' => true, 'message' => 'Brand dihapus.']);
            }
            break;

        // -------------------------------------------------------------------
        // Suppliers — data pemasok barang
        // -------------------------------------------------------------------
        case 'suppliers':
            if ($method === 'GET' && $id === null) {
                respond(['ok' => true, 'data' => SupplierService::list(intParam('only_active') === 1)]);
            }
            if ($method === 'GET' && $id !== null) {
                $row = Database::fetchOne('SELECT * FROM suppliers WHERE id = ?', [$id]);
                $row ? respond(['ok' => true, 'data' => $row]) : fail('Supplier tidak ditemukan.', 404);
            }
            if ($method === 'POST' && $id === null) {
                $b = input();
                requireFields($b, ['name']);
                $newId = SupplierService::save(null, $b, Auth::id());
                $row = Database::fetchOne('SELECT * FROM suppliers WHERE id = ?', [$newId]);
                respond(['ok' => true, 'data' => $row], 201);
            }
            if (in_array($method, ['PUT', 'PATCH'], true) && $id !== null) {
                if (!Database::fetchOne('SELECT id FROM suppliers WHERE id = ?', [$id])) {
                    fail('Supplier tidak ditemukan.', 404);
                }
                SupplierService::save($id, input(), Auth::id());
                respond(['ok' => true, 'message' => 'Supplier diperbarui.']);
            }
            if ($method === 'DELETE' && $id !== null) {
                SupplierService::delete($id, Auth::id());
                respond(['ok' => true, 'message' => 'Supplier dihapus.']);
            }
            break;

        // -------------------------------------------------------------------
        // Customers — data pelanggan
        // -------------------------------------------------------------------
        case 'customers':
            if ($method === 'GET' && $id === null) {
                respond(['ok' => true, 'data' => CustomerService::list(trim((string) ($_GET['search'] ?? '')))]);
            }
            if ($method === 'GET' && $id !== null) {
                $row = CustomerService::find($id);
                $row ? respond(['ok' => true, 'data' => $row]) : fail('Pelanggan tidak ditemukan.', 404);
            }
            if ($method === 'POST' && $id === null) {
                $b = input();
                requireFields($b, ['name']);
                $newId = CustomerService::save(null, $b, Auth::id());
                respond(['ok' => true, 'data' => CustomerService::find($newId)], 201);
            }
            if (in_array($method, ['PUT', 'PATCH'], true) && $id !== null) {
                if (!CustomerService::find($id)) {
                    fail('Pelanggan tidak ditemukan.', 404);
                }
                CustomerService::save($id, input(), Auth::id());
                respond(['ok' => true, 'data' => CustomerService::find($id)]);
            }
            if ($method === 'DELETE' && $id !== null) {
                CustomerService::delete($id, Auth::id());
                respond(['ok' => true, 'message' => 'Pelanggan dihapus.']);
            }
            break;

        // -------------------------------------------------------------------
        // Users — $publicUser sengaja tidak memuat password_hash agar
        // data sensitif tidak pernah dikirim lewat API.
        // -------------------------------------------------------------------
        case 'users':
            $publicUser = 'id, name, username, email, role, telegram_user_id, telegram_username, is_active, last_login_at, created_at, updated_at';
            if ($method === 'GET' && $id === null) {
                $role = trim((string) ($_GET['role'] ?? ''));
                $sql = "SELECT {$publicUser} FROM users" . ($role !== '' ? ' WHERE role = ?' : '') . ' ORDER BY id ASC';
                respond(['ok' => true, 'data' => Database::fetchAll($sql, $role !== '' ? [$role] : [])]);
            }
            if ($method === 'GET' && $id !== null) {
                $row = Database::fetchOne("SELECT {$publicUser} FROM users WHERE id = ?", [$id]);
                $row ? respond(['ok' => true, 'data' => $row]) : fail('User tidak ditemukan.', 404);
            }
            if ($method === 'POST' && $id === null) {
                $b = input();
                requireFields($b, ['name', 'username', 'password']);
                $role = (string) field($b, 'role', 'kasir');
                if (!in_array($role, ['owner', 'admin', 'kasir', 'gudang'], true)) {
                    fail('Role tidak valid.', 422);
                }
                if (strlen((string) $b['password']) < 6) {
                    fail('Password minimal 6 karakter.', 422);
                }
                $newId = Database::insert(
                    'INSERT INTO users (name, username, email, password_hash, role, telegram_user_id, telegram_username, is_active)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        trim((string) $b['name']),
                        trim((string) $b['username']),
                        trim((string) field($b, 'email', '')) ?: null,
                        password_hash((string) $b['password'], PASSWORD_DEFAULT),
                        $role,
                        !empty($b['telegram_user_id']) ? (int) $b['telegram_user_id'] : null,
                        trim((string) field($b, 'telegram_username', '')) ?: null,
                        (int) field($b, 'is_active', 1) === 0 ? 0 : 1,
                    ]
                );
                $row = Database::fetchOne("SELECT {$publicUser} FROM users WHERE id = ?", [$newId]);
                respond(['ok' => true, 'data' => $row], 201);
            }
            if (in_array($method, ['PUT', 'PATCH'], true) && $id !== null) {
                $existing = Database::fetchOne('SELECT * FROM users WHERE id = ?', [$id]);
                if (!$existing) {
                    fail('User tidak ditemukan.', 404);
                }
                $b = input();
                $role = (string) field($b, 'role', $existing['role']);
                if (!in_array($role, ['owner', 'admin', 'kasir', 'gudang'], true)) {
                    fail('Role tidak valid.', 422);
                }
                $passwordHash = $existing['password_hash'];
                if (!empty($b['password'])) {
                    if (strlen((string) $b['password']) < 6) {
                        fail('Password minimal 6 karakter.', 422);
                    }
                    $passwordHash = password_hash((string) $b['password'], PASSWORD_DEFAULT);
                }
                $telegramId = array_key_exists('telegram_user_id', $b)
                    ? (!empty($b['telegram_user_id']) ? (int) $b['telegram_user_id'] : null)
                    : $existing['telegram_user_id'];

                Database::execute(
                    'UPDATE users SET name = ?, username = ?, email = ?, password_hash = ?, role = ?,
                     telegram_user_id = ?, telegram_username = ?, is_active = ? WHERE id = ?',
                    [
                        trim((string) field($b, 'name', $existing['name'])),
                        trim((string) field($b, 'username', $existing['username'])),
                        trim((string) field($b, 'email', $existing['email'])) ?: null,
                        $passwordHash,
                        $role,
                        $telegramId,
                        trim((string) field($b, 'telegram_username', $existing['telegram_username'])) ?: null,
                        (int) field($b, 'is_active', $existing['is_active']) === 0 ? 0 : 1,
                        $id,
                    ]
                );
                $row = Database::fetchOne("SELECT {$publicUser} FROM users WHERE id = ?", [$id]);
                respond(['ok' => true, 'data' => $row]);
            }
            if ($method === 'DELETE' && $id !== null) {
                if (Auth::id() !== null && Auth::id() === $id) {
                    fail('Tidak dapat menghapus user yang sedang dipakai sebagai pelaku.', 409);
                }
                Database::execute('DELETE FROM users WHERE id = ?', [$id]);
                respond(['ok' => true, 'message' => 'User dihapus.']);
            }
            break;

        // -------------------------------------------------------------------
        // Expenses — pengeluaran operasional
        // -------------------------------------------------------------------
        case 'expenses':
            if ($method === 'GET' && $id === null) {
                respond(['ok' => true, 'data' => ExpenseService::list(
                    isset($_GET['from']) ? (string) $_GET['from'] : null,
                    isset($_GET['to']) ? (string) $_GET['to'] : null
                )]);
            }
            if ($method === 'GET' && $id !== null) {
                $row = Database::fetchOne('SELECT e.*, u.name AS user_name FROM expenses e JOIN users u ON u.id = e.user_id WHERE e.id = ?', [$id]);
                $row ? respond(['ok' => true, 'data' => $row]) : fail('Pengeluaran tidak ditemukan.', 404);
            }
            if ($method === 'POST' && $id === null) {
                $b = input();
                requireFields($b, ['category', 'description', 'amount']);
                $userId = actorId($b);
                $newId = ExpenseService::create($b, $userId);
                $row = Database::fetchOne('SELECT * FROM expenses WHERE id = ?', [$newId]);
                respond(['ok' => true, 'data' => $row], 201);
            }
            if ($method === 'DELETE' && $id !== null) {
                ExpenseService::delete($id, actorId());
                respond(['ok' => true, 'message' => 'Pengeluaran dihapus.']);
            }
            break;

        // -------------------------------------------------------------------
        // Sales & transactions — POST /sales membuat transaksi, GET membaca
        // -------------------------------------------------------------------
        case 'sales':
            // GET /sales disamakan dengan GET /transactions supaya resource yang
            // diiklankan di root API benar-benar bisa dibaca.
            if ($method === 'GET' && $id === null) {
                respond(['ok' => true, 'data' => PosService::list([
                    'date_from' => (string) ($_GET['date_from'] ?? ''),
                    'date_to' => (string) ($_GET['date_to'] ?? ''),
                    'channel' => (string) ($_GET['channel'] ?? ''),
                    'search' => (string) ($_GET['search'] ?? ''),
                ])]);
            }
            if ($method === 'POST') {
                $b = input();
                $userId = actorId($b);
                if (empty($b['items']) || !is_array($b['items'])) {
                    fail('Field items wajib berupa array.', 422);
                }
                if (empty($b['payments']) || !is_array($b['payments'])) {
                    fail('Field payments wajib berupa array.', 422);
                }
                $transaction = PosService::createSale($b['items'], $b['payments'], $userId, [
                    'customer_id' => $b['customer_id'] ?? null,
                    'discount_amount' => $b['discount_amount'] ?? 0,
                    'notes' => $b['notes'] ?? '',
                    'channel' => 'api',
                ]);
                respond(['ok' => true, 'message' => 'Transaksi tersimpan.', 'data' => $transaction], 201);
            }
            break;

        case 'transactions':
            if ($method === 'GET' && $id === null) {
                if (!empty($_GET['invoice'])) {
                    $trx = PosService::findByInvoice((string) $_GET['invoice']);
                    $trx ? respond(['ok' => true, 'data' => $trx]) : fail('Transaksi tidak ditemukan.', 404);
                }
                respond(['ok' => true, 'data' => PosService::list([
                    'date_from' => (string) ($_GET['date_from'] ?? ''),
                    'date_to' => (string) ($_GET['date_to'] ?? ''),
                    'channel' => (string) ($_GET['channel'] ?? ''),
                    'search' => (string) ($_GET['search'] ?? ''),
                ])]);
            }
            if ($method === 'GET' && $id !== null) {
                $trx = PosService::find($id);
                if (!$trx) {
                    fail('Transaksi tidak ditemukan.', 404);
                }
                if ($sub === 'receipt') {
                    respond(['ok' => true, 'data' => ['receipt_text' => PosService::formatReceiptText($trx)]]);
                }
                respond(['ok' => true, 'data' => $trx]);
            }
            break;

        // -------------------------------------------------------------------
        // Purchases — pembelian ke supplier & penerimaan barang
        // -------------------------------------------------------------------
        case 'purchases':
            if ($method === 'GET' && $id === null) {
                respond(['ok' => true, 'data' => PurchaseService::list()]);
            }
            if ($method === 'GET' && $id !== null) {
                $row = PurchaseService::find($id);
                $row ? respond(['ok' => true, 'data' => $row]) : fail('Pembelian tidak ditemukan.', 404);
            }
            if ($method === 'POST' && $id === null) {
                $b = input();
                $userId = actorId($b);
                if (empty($b['items']) || !is_array($b['items'])) {
                    fail('Field items wajib berupa array.', 422);
                }
                $newId = PurchaseService::create((int) field($b, 'supplier_id', 0), $b['items'], $userId, [
                    'discount_amount' => $b['discount_amount'] ?? 0,
                    'tax_amount' => $b['tax_amount'] ?? 0,
                    'payment_status' => $b['payment_status'] ?? 'unpaid',
                    'receive_now' => !empty($b['receive_now']),
                    'notes' => $b['notes'] ?? '',
                ]);
                respond(['ok' => true, 'data' => PurchaseService::find($newId)], 201);
            }
            if ($method === 'POST' && $id !== null && $sub === 'receive') {
                $b = input();
                PurchaseService::receive($id, actorId($b));
                respond(['ok' => true, 'message' => 'Pembelian diterima, stok bertambah.', 'data' => PurchaseService::find($id)]);
            }
            break;

        // -------------------------------------------------------------------
        // Returns — retur penjualan dari pelanggan
        // -------------------------------------------------------------------
        case 'returns':
            if ($method === 'GET' && $id === null) {
                respond(['ok' => true, 'data' => ReturnService::list()]);
            }
            if ($method === 'POST' && $id === null) {
                $b = input();
                $newId = ReturnService::create($b, actorId($b));
                respond(['ok' => true, 'message' => 'Retur tersimpan.', 'data' => ['id' => $newId]], 201);
            }
            break;

        // -------------------------------------------------------------------
        // Stock opname — pemeriksaan stok fisik gudang
        // -------------------------------------------------------------------
        case 'stock-opnames':
            if ($method === 'GET' && $id === null) {
                respond(['ok' => true, 'data' => InventoryService::listOpnames()]);
            }
            if ($method === 'GET' && $id !== null) {
                respond(['ok' => true, 'data' => [
                    'opname_id' => $id,
                    'details' => InventoryService::getOpnameDetails($id),
                ]]);
            }
            if ($method === 'POST' && $id === null) {
                $b = input();
                $userId = actorId($b);
                if (empty($b['items']) || !is_array($b['items'])) {
                    fail('Field items wajib berupa array.', 422);
                }
                $newId = InventoryService::createOpname($b['items'], $userId, (string) field($b, 'notes', ''));
                respond(['ok' => true, 'data' => ['id' => $newId]], 201);
            }
            break;

        // -------------------------------------------------------------------
        // Stock movements — kartu stok (hanya baca, datanya ditulis service)
        // -------------------------------------------------------------------
        case 'stock-movements':
            if ($method === 'GET') {
                respond(['ok' => true, 'data' => InventoryService::listMovements(
                    intParam('product_id') ?: null,
                    min(500, max(1, intParam('limit', 100)))
                )]);
            }
            break;

        // -------------------------------------------------------------------
        // Settings — pengaturan toko (bisa diambil/diubah per key)
        // -------------------------------------------------------------------
        case 'settings':
            if ($method === 'GET' && isset($segments[1]) && $segments[1] !== '') {
                // GET /settings/{key}
                $key = (string) $segments[1];
                $row = Database::fetchOne('SELECT * FROM settings WHERE setting_key = ?', [$key]);
                $row ? respond(['ok' => true, 'data' => $row]) : fail('Setting tidak ditemukan.', 404);
            }
            if ($method === 'GET' && $id === null) {
                $group = trim((string) ($_GET['group'] ?? ''));
                $rows = Database::fetchAll(
                    'SELECT * FROM settings' . ($group !== '' ? ' WHERE setting_group = ?' : '') . ' ORDER BY setting_group, setting_key',
                    $group !== '' ? [$group] : []
                );
                respond(['ok' => true, 'data' => $rows]);
            }
            if (in_array($method, ['PUT', 'PATCH'], true) && isset($segments[1])) {
                $key = (string) $segments[1];
                $b = input();
                if (!array_key_exists('value', $b)) {
                    fail('Field value wajib diisi.', 422);
                }
                Database::execute(
                    'INSERT INTO settings (setting_key, setting_value, setting_group) VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
                    [$key, (string) $b['value'], (string) field($b, 'group', 'general')]
                );
                $row = Database::fetchOne('SELECT * FROM settings WHERE setting_key = ?', [$key]);
                respond(['ok' => true, 'data' => $row]);
            }
            break;

        // -------------------------------------------------------------------
        // Reports — sebagian perhitungan memakai stored procedure MySQL
        // (sp_top_products, sp_low_stock_report, sp_monthly_sales, sp_customer_history).
        // -------------------------------------------------------------------
        case 'reports':
            $report = (string) ($segments[1] ?? '');
            $from = (string) ($_GET['from'] ?? date('Y-m-01'));
            $to = (string) ($_GET['to'] ?? date('Y-m-d'));

            if ($method === 'GET' && $report === 'summary') {
                respond(['ok' => true, 'data' => ReportService::summary($from, $to)]);
            }
            if ($method === 'GET' && $report === 'daily') {
                respond(['ok' => true, 'data' => ReportService::dailySalesChart(min(90, max(1, intParam('days', 14))))]);
            }
            if ($method === 'GET' && $report === 'top-products') {
                respond(['ok' => true, 'data' => array_map(
                    fn($r) => [
                        'product_id' => (int) $r['product_id'],
                        'sku' => $r['sku'],
                        'name' => $r['name'],
                        'qty_sold' => (int) $r['qty_sold'],
                        'revenue' => (float) $r['revenue'],
                        'gross_profit' => (float) $r['gross_profit'],
                    ],
                    callProcedureAll('CALL sp_top_products(?, ?, ?)', [$from, $to, min(100, max(1, intParam('limit', 10)))])
                )]);
            }
            if ($method === 'GET' && $report === 'low-stock') {
                respond(['ok' => true, 'data' => callProcedureAll('CALL sp_low_stock_report(?)', [min(500, max(1, intParam('limit', 50)))])]);
            }
            if ($method === 'GET' && $report === 'monthly') {
                respond(['ok' => true, 'data' => callProcedureAll('CALL sp_monthly_sales(?)', [intParam('year', (int) date('Y'))])]);
            }
            if ($method === 'GET' && $report === 'cashier-performance') {
                respond(['ok' => true, 'data' => ReportService::cashierPerformance($from, $to)]);
            }
            if ($method === 'GET' && $report === 'customer-history') {
                $customerId = intParam('customer_id');
                if ($customerId <= 0) {
                    fail('Parameter customer_id wajib diisi.', 422);
                }
                respond(['ok' => true, 'data' => callProcedureAll('CALL sp_customer_history(?)', [$customerId])]);
            }
            break;

        // -------------------------------------------------------------------
        // Audit logs — jejak perubahan (ditulis oleh trigger & aplikasi)
        // -------------------------------------------------------------------
        case 'audit-logs':
            if ($method === 'GET') {
                $table = trim((string) ($_GET['table'] ?? ''));
                $rows = Database::fetchAll(
                    'SELECT * FROM audit_logs' . ($table !== '' ? ' WHERE table_name = ?' : '') . ' ORDER BY id DESC LIMIT ' . min(500, max(1, intParam('limit', 100))),
                    $table !== '' ? [$table] : []
                );
                respond(['ok' => true, 'data' => $rows]);
            }
            break;
    }

    fail('Endpoint tidak ditemukan: ' . $method . ' /api/' . implode('/', $segments), 404);
} catch (InvalidArgumentException $e) {
    fail($e->getMessage(), 422);
} catch (PDOException $e) {
    // PDOException = error dari database. Kode yang sering muncul:
    //   45000 = SIGNAL dari stored procedure (validasi bisnis, mis. stok kurang)
    //   23000 = pelanggaran integrity constraint (duplikat / masih dipakai)
    Logger::error('API PDO error: ' . $e->getMessage(), ['path' => $_SERVER['REQUEST_URI'] ?? '']);
    if ($e->getCode() === '45000') {
        // Pesan SIGNAL dibersihkan dari awalan SQLSTATE agar enak dibaca client.
        fail(preg_replace('/^SQLSTATE\[45000\]:[^:]*:\s*\d+\s*/', '', $e->getMessage()) ?: $e->getMessage(), 400);
    }
    $status = $e->getCode() === '23000' ? 409 : 500;
    $message = $status === 409
        ? 'Data bentrok dengan data lain (duplikat atau masih dipakai transaksi).'
        : 'Terjadi kesalahan database.';
    fail($message, $status);
} catch (RuntimeException $e) {
    fail($e->getMessage(), 400);
} catch (Throwable $e) {
    Logger::error('API error: ' . $e->getMessage(), ['path' => $_SERVER['REQUEST_URI'] ?? '']);
    fail(APP_DEBUG ? $e->getMessage() : 'Terjadi kesalahan pada server.', 500);
}
