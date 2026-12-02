<?php
declare(strict_types=1);

class ProductService
{
    public static function list(array $filters = []): array
    {
        $where = ['1=1'];
        $params = [];

        if (!empty($filters['search'])) {
            $q = '%' . trim($filters['search']) . '%';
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
            $where[] = 'p.stock <= p.min_stock';
        }

        $sql = 'SELECT p.*, c.name AS category_name, b.name AS brand_name
                FROM products p
                JOIN categories c ON c.id = p.category_id
                JOIN brands b ON b.id = p.brand_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY p.id DESC';

        if (!empty($filters['limit'])) {
            $sql .= ' LIMIT ' . (int) $filters['limit'];
        }

        return Database::fetchAll($sql, $params);
    }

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

    public static function searchForPos(string $keyword, int $limit = 10): array
    {
        $kw = trim($keyword);
        if ($kw === '') {
            return [];
        }
        $like = '%' . $kw . '%';
        // Input angka diperlakukan sebagai ID produk agar pencarian lebih singkat.
        $id = ctype_digit($kw) ? (int) $kw : 0;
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

    public static function save(?int $id, array $data, ?array $imageFile = null, ?int $actorId = null): int
    {
        $sku = trim((string) ($data['sku'] ?? ''));
        $barcode = trim((string) ($data['barcode'] ?? '')) ?: null;
        $name = trim((string) ($data['name'] ?? ''));
        $categoryId = (int) ($data['category_id'] ?? 0);
        $brandId = (int) ($data['brand_id'] ?? 0);
        $costPrice = max(0, (float) ($data['cost_price'] ?? 0));
        $sellPrice = max(0, (float) ($data['sell_price'] ?? 0));
        $stock = max(0, (int) ($data['stock'] ?? 0));
        $minStock = max(0, (int) ($data['min_stock'] ?? 5));
        $unit = trim((string) ($data['unit'] ?? 'pcs')) ?: 'pcs';
        $description = trim((string) ($data['description'] ?? ''));
        $status = ($data['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

        if ($sku === '' || $name === '' || $categoryId <= 0 || $brandId <= 0) {
            throw new InvalidArgumentException('SKU, nama produk, kategori, dan brand wajib diisi.');
        }

        $imagePath = $data['existing_image'] ?? null;
        if ($imageFile && !empty($imageFile['tmp_name'])) {
            $imagePath = Helper::uploadImage($imageFile, 'products');
        }

        if ($id) {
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

        $pdo = Database::getInstance();
        $pdo->beginTransaction();
        try {
            $newId = Database::insert(
                'INSERT INTO products (sku, barcode, name, category_id, brand_id, cost_price, sell_price, stock, min_stock, unit, description, image_path, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$sku, $barcode, $name, $categoryId, $brandId, $costPrice, $sellPrice, $stock, $minStock, $unit, $description, $imagePath, $status]
            );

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
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function delete(int $id, ?int $actorId = null): void
    {
        // Riwayat transaksi/pembelian/retur/penjualan harus tetap utuh: produk tidak boleh dihapus.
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
            // Kartu stok hanya catatan pergerakan, ikut dihapus bersama produknya.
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
