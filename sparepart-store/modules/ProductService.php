<?php
/**
 * ProductService.php — Logika data produk (barang) sparepart.
 *
 * Berisi pencarian, penyimpanan (tambah/ubah), penghapusan, dan pencarian
 * khusus kasir (POS). Tabel utama: `products`, berelasi ke `categories`
 * dan `brands` memakai JOIN.
 */

declare(strict_types=1);

class ProductService
{
    /**
     * Daftar produk dengan filter opsional.
     *
     * Teknik menyusun WHERE secara dinamis:
     *   $where  = potongan kondisi SQL,
     *   $params = nilai untuk placeholder "?" (urutan harus sama dengan $where).
     * Di akhir, kondisi digabung dengan implode(' AND ', ...).
     */
    public static function list(array $filters = []): array
    {
        $where = ['1=1']; // kondisi dasar agar penggabungan AND selalu valid
        $params = [];

        if (!empty($filters['search'])) {
            $q = '%' . trim($filters['search']) . '%'; // tanda % = wildcard LIKE
            $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ?)';
            $params[] = $q;
            $params[] = $q;
            $params[] = $q;
        }
        if (!empty($filters['category_id'])) {
            $where[] = 'p.category_id = ?';
            $params[] = (int) $filters['category_id'];
        }
        if (!empty($filters['brand_id'])) {
            $where[] = 'p.brand_id = ?';
            $params[] = (int) $filters['brand_id'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'p.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['low_stock'])) {
            // Stok menipis: stok sudah menyentuh atau di bawah batas minimum.
            $where[] = 'p.stock <= p.min_stock';
        }

        $sql = 'SELECT p.*, c.name AS category_name, b.name AS brand_name
                FROM products p
                JOIN categories c ON c.id = p.category_id
                JOIN brands b ON b.id = p.brand_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY p.id DESC';

        // LIMIT tidak bisa memakai placeholder pada beberapa driver,
        // jadi nilainya di-cast ke int (aman dari injection) lalu ditempel.
        if (!empty($filters['limit'])) {
            $sql .= ' LIMIT ' . (int) $filters['limit'];
        }

        return Database::fetchAll($sql, $params);
    }

    /** Ambil satu produk lengkap dengan nama kategori & merek. Null bila tidak ada. */
    public static function find(int $id): ?array
    {
        return Database::fetchOne(
            'SELECT p.*, c.name AS category_name, b.name AS brand_name
             FROM products p
             JOIN categories c ON c.id = p.category_id
             JOIN brands b ON b.id = p.brand_id
             WHERE p.id = ? LIMIT 1',
            [$id]
        );
    }

    /**
     * Pencarian untuk kasir (POS) dan bot.
     *
     * Keunikan: bila pengguna mengetik angka, angka itu dianggap nomor ID
     * produk sehingga cukup ketik "6" untuk menemukan produk #6.
     * Hanya produk berstatus "active" yang muncul.
     */
    public static function searchForPos(string $keyword, int $limit = 10): array
    {
        $kw = trim($keyword);
        if ($kw === '') {
            return [];
        }

        $like = '%' . $kw . '%';
        $id = ctype_digit($kw) ? (int) $kw : 0; // ctype_digit: true bila semuanya angka

        return Database::fetchAll(
            'SELECT p.id, p.sku, p.barcode, p.name, p.sell_price, p.cost_price, p.stock, p.min_stock, p.unit,
                    c.name AS category_name, b.name AS brand_name
             FROM products p
             JOIN categories c ON c.id = p.category_id
             JOIN brands b ON b.id = p.brand_id
             WHERE p.status = "active" AND (p.id = ? OR p.sku = ? OR p.barcode = ? OR p.name LIKE ? OR p.sku LIKE ?)
             ORDER BY (p.id = ? OR p.sku = ? OR p.barcode = ?) DESC, p.name ASC
             LIMIT ' . (int) $limit,
            [$id, $kw, $kw, $like, $like, $id, $kw, $kw]
        );
    }

    /**
     * Simpan produk: UPDATE bila $id ada, INSERT bila $id null.
     *
     * @param array|null $imageFile File gambar dari form upload (opsional)
     * @return int ID produk
     */
    public static function save(?int $id, array $data, ?array $imageFile = null, ?int $actorId = null): int
    {
        // Normalisasi input: trim spasi, cast tipe, dan jaga nilai negatif.
        $sku = trim((string) ($data['sku'] ?? ''));
        $barcode = trim((string) ($data['barcode'] ?? '')) ?: null; // string kosong jadi NULL
        $name = trim((string) ($data['name'] ?? ''));
        $categoryId = (int) ($data['category_id'] ?? 0);
        $brandId = (int) ($data['brand_id'] ?? 0);
        $costPrice = max(0, (float) ($data['cost_price'] ?? 0));
        $sellPrice = max(0, (float) ($data['sell_price'] ?? 0));
        $stock = max(0, (int) ($data['stock'] ?? 0));
        $minStock = max(0, (int) ($data['min_stock'] ?? 5));
        $unit = trim((string) ($data['unit'] ?? 'pcs')) ?: 'pcs';
        $description = trim((string) ($data['description'] ?? ''));
        $status = ($data['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active'; // whitelist nilai

        // Validasi kolom wajib.
        if ($sku === '' || $name === '' || $categoryId <= 0 || $brandId <= 0) {
            throw new InvalidArgumentException('SKU, nama produk, kategori, dan brand wajib diisi.');
        }

        // Validasi relasi & keunikan lebih awal, supaya client menerima pesan
        // yang jelas (422) alih-alih error foreign key/duplicate (409/500).
        if (!Database::fetchOne('SELECT id FROM categories WHERE id = ?', [$categoryId])) {
            throw new InvalidArgumentException('Kategori tidak ditemukan.');
        }
        if (!Database::fetchOne('SELECT id FROM brands WHERE id = ?', [$brandId])) {
            throw new InvalidArgumentException('Brand tidak ditemukan.');
        }
        $skuOwner = Database::fetchOne('SELECT id FROM products WHERE sku = ? LIMIT 1', [$sku]);
        if ($skuOwner && (int) $skuOwner['id'] !== (int) $id) {
            throw new InvalidArgumentException('SKU sudah dipakai produk lain.');
        }

        // Gambar: pertahankan gambar lama bila tidak ada upload baru.
        $imagePath = $data['existing_image'] ?? null;
        if ($imageFile && !empty($imageFile['tmp_name'])) {
            $imagePath = Helper::uploadImage($imageFile, 'products');
        }

        if ($id) {
            // ---------- MODE UPDATE ----------
            // Catatan: kolom `stock` sengaja TIDAK diubah di sini agar perubahan
            // stok selalu lewat InventoryService (tercatat di stock_movements).
            Database::execute(
                'UPDATE products
                 SET sku = ?, barcode = ?, name = ?, category_id = ?, brand_id = ?,
                     cost_price = ?, sell_price = ?, min_stock = ?, unit = ?,
                     description = ?, image_path = ?, status = ?
                 WHERE id = ?',
                [$sku, $barcode, $name, $categoryId, $brandId, $costPrice, $sellPrice, $minStock, $unit, $description, $imagePath, $status, $id]
            );
            Logger::audit($actorId, 'update_product', 'products', $id, null, ['sku' => $sku, 'name' => $name]);
            return $id;
        }

        // ---------- MODE INSERT ----------
        // beginTransaction(): semua query di dalamnya harus sukses; jika satu
        // gagal, rollBack() membatalkan semuanya (atomik).
        $pdo = Database::getInstance();
        $pdo->beginTransaction();
        try {
            $newId = Database::insert(
                'INSERT INTO products (sku, barcode, name, category_id, brand_id, cost_price, sell_price, stock, min_stock, unit, description, image_path, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$sku, $barcode, $name, $categoryId, $brandId, $costPrice, $sellPrice, $stock, $minStock, $unit, $description, $imagePath, $status]
            );

            // Stok awal dicatat sebagai pergerakan "in" agar kartu stok lengkap.
            if ($stock > 0 && $actorId) {
                Database::insert(
                    'INSERT INTO stock_movements (product_id, movement_type, qty_change, stock_before, stock_after, reference_type, reference_id, notes, created_by)
                     VALUES (?, "in", ?, 0, ?, "initial", ?, "Stok awal produk", ?)',
                    [$newId, $stock, $stock, $newId, $actorId]
                );
            }

            $pdo->commit();
            Logger::audit($actorId, 'create_product', 'products', $newId, null, ['sku' => $sku, 'name' => $name]);
            return $newId;
        } catch (Throwable $e) {
            $pdo->rollBack(); // batalkan semua perubahan bila ada error
            throw $e;         // lempar ulang agar pemanggil tahu gagal
        }
    }

    /**
     * Hapus produk.
     *
     * Aturan bisnis:
     *   - Punya riwayat transaksi/pembelian/opname/retur  -> TOLAK (data histori harus utuh).
     *   - Hanya punya kartu stok (stock_movements)        -> boleh dihapus beserta kartunya.
     * Penghapusan kartu stok wajib karena ada foreign key ON DELETE RESTRICT.
     */
    public static function delete(int $id, ?int $actorId = null): void
    {
        if (!Database::fetchOne('SELECT id FROM products WHERE id = ? LIMIT 1', [$id])) {
            throw new RuntimeException('Produk tidak ditemukan.');
        }

        $usedSales = Database::fetchOne('SELECT COUNT(*) AS cnt FROM transaction_details WHERE product_id = ?', [$id]);
        $usedPurch = Database::fetchOne('SELECT COUNT(*) AS cnt FROM purchase_details WHERE product_id = ?', [$id]);
        $usedOpname = Database::fetchOne('SELECT COUNT(*) AS cnt FROM stock_opname_details WHERE product_id = ?', [$id]);
        $usedReturns = Database::fetchOne('SELECT COUNT(*) AS cnt FROM transaction_returns WHERE product_id = ?', [$id]);

        if (($usedSales['cnt'] ?? 0) > 0 || ($usedPurch['cnt'] ?? 0) > 0
            || ($usedOpname['cnt'] ?? 0) > 0 || ($usedReturns['cnt'] ?? 0) > 0) {
            throw new RuntimeException('Produk sudah memiliki histori transaksi/pembelian. Ubah status menjadi Nonaktif sebagai gantinya.');
        }

        $pdo = Database::getInstance();
        $pdo->beginTransaction();
        try {
            // Urutan penting: hapus anak (stock_movements) dulu, baru induk (products).
            Database::execute('DELETE FROM stock_movements WHERE product_id = ?', [$id]);
            Database::execute('DELETE FROM products WHERE id = ?', [$id]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        Logger::audit($actorId, 'delete_product', 'products', $id);
    }
}
