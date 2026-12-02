<?php
/**
 * InventoryService.php — Pengelolaan stok (kartu stok) dan stok opname.
 *
 * Prinsip penting: kolom `products.stock` TIDAK diubah langsung oleh modul lain.
 * Semua perubahan stok harus lewat adjustStock() agar selalu tercatat di tabel
 * `stock_movements` (siapa, kapan, berapa, alasannya).
 */

declare(strict_types=1);

class InventoryService
{
    /**
     * Ubah stok satu produk dan catat pergerakannya.
     *
     * @param int         $productId    Produk yang diubah
     * @param string      $movementType Jenis: in/out/adjustment/opname/return/purchase
     * @param int         $qtyChange    Perubahan, boleh negatif (mis. -2 untuk keluar)
     * @param string      $notes        Keterangan
     * @param int         $userId       Pelaku
     * @param string|null $referenceType Asal transaksi (manual/opname/sale/...)
     * @param int|null    $referenceId  ID dokumen asal
     */
    public static function adjustStock(
        int $productId,
        string $movementType,
        int $qtyChange,
        string $notes,
        int $userId,
        ?string $referenceType = 'manual',
        ?int $referenceId = null
    ): void {
        // Validasi jenis pergerakan (whitelist) agar data tidak sembarangan.
        $allowedTypes = ['in', 'out', 'adjustment', 'opname', 'return', 'purchase'];
        if (!in_array($movementType, $allowedTypes, true)) {
            throw new InvalidArgumentException('Tipe pergerakan stok tidak valid.');
        }
        if ($qtyChange === 0) {
            throw new InvalidArgumentException('Jumlah perubahan stok tidak boleh 0.');
        }

        $pdo = Database::getInstance();

        // Jika fungsi ini dipanggil dari dalam transaksi lain (mis. saat penjualan),
        // jangan membuat transaksi baru; cukup ikut transaksi yang sudah berjalan.
        $startedTx = !$pdo->inTransaction();
        if ($startedTx) {
            $pdo->beginTransaction();
        }

        try {
            // FOR UPDATE mengunci baris produk sampai transaksi selesai,
            // sehingga dua kasir tidak bisa mengurangi stok bersamaan (race condition).
            $product = Database::fetchOne('SELECT id, name, stock FROM products WHERE id = ? FOR UPDATE', [$productId]);
            if (!$product) {
                throw new RuntimeException('Produk tidak ditemukan.');
            }

            $stockBefore = (int) $product['stock'];
            $stockAfter = $stockBefore + $qtyChange;
            if ($stockAfter < 0) {
                throw new RuntimeException("Stok {$product['name']} tidak mencukupi (tersedia: {$stockBefore}).");
            }

            // 1) Perbarui stok di tabel produk.
            Database::execute('UPDATE products SET stock = ? WHERE id = ?', [$stockAfter, $productId]);

            // 2) Simpan riwayat pergerakan (stok sebelum & sesudah).
            Database::insert(
                'INSERT INTO stock_movements (product_id, movement_type, qty_change, stock_before, stock_after, reference_type, reference_id, notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$productId, $movementType, $qtyChange, $stockBefore, $stockAfter, $referenceType, $referenceId, $notes, $userId]
            );

            if ($startedTx) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Riwayat pergerakan stok (terbaru di atas).
     * JOIN dipakai untuk menampilkan SKU, nama produk, dan nama pelaku.
     */
    public static function listMovements(?int $productId = null, int $limit = 100): array
    {
        $where = '1=1';
        $params = [];
        if ($productId) {
            $where = 'sm.product_id = ?';
            $params[] = $productId;
        }

        return Database::fetchAll(
            "SELECT sm.*, p.sku, p.name AS product_name, u.name AS user_name
             FROM stock_movements sm
             JOIN products p ON p.id = sm.product_id
             JOIN users u ON u.id = sm.created_by
             WHERE {$where}
             ORDER BY sm.id DESC
             LIMIT " . (int) $limit,
            $params
        );
    }

    /**
     * Buat dokumen stok opname (hitung fisik) sekaligus menyesuaikan stok sistem.
     *
     * $items berisi array baris, contoh:
     *   ['product_id' => 6, 'physical_stock' => 4, 'notes' => 'rusak']
     * Selisih (fisik - sistem) otomatis dicatat sebagai pergerakan "opname".
     */
    public static function createOpname(array $items, int $userId, string $notes = ''): int
    {
        if (empty($items)) {
            throw new InvalidArgumentException('Minimal satu produk harus diisi pada stok opname.');
        }

        $pdo = Database::getInstance();
        $pdo->beginTransaction();
        try {
            // Nomor dokumen berurutan, mis. OPN-20261202-0001.
            $prefix = Helper::getSetting('opname_prefix', 'OPN');
            $opnameNo = Helper::generateDocNumber($prefix, 'stock_opnames', 'opname_number');

            $opnameId = Database::insert(
                'INSERT INTO stock_opnames (opname_number, user_id, opname_date, status, notes)
                 VALUES (?, ?, NOW(), "completed", ?)',
                [$opnameNo, $userId, trim($notes)]
            );

            foreach ($items as $item) {
                $productId = (int) ($item['product_id'] ?? 0);
                $physicalStock = max(0, (int) ($item['physical_stock'] ?? 0));
                $itemNote = trim((string) ($item['notes'] ?? ''));

                $product = Database::fetchOne('SELECT id, stock FROM products WHERE id = ? FOR UPDATE', [$productId]);
                if (!$product) {
                    continue; // produk tidak ada: lewati baris ini
                }

                $systemStock = (int) $product['stock'];
                $diff = $physicalStock - $systemStock; // positif = barang lebih, negatif = kurang

                Database::insert(
                    'INSERT INTO stock_opname_details (stock_opname_id, product_id, system_stock, physical_stock, difference, notes)
                     VALUES (?, ?, ?, ?, ?, ?)',
                    [$opnameId, $productId, $systemStock, $physicalStock, $diff, $itemNote]
                );

                // Sesuaikan stok hanya bila ada selisih.
                if ($diff !== 0) {
                    self::adjustStock(
                        $productId,
                        'opname',
                        $diff,
                        "Stok Opname {$opnameNo}" . ($itemNote ? " - {$itemNote}" : ''),
                        $userId,
                        'opname',
                        $opnameId
                    );
                }
            }

            $pdo->commit();
            Logger::audit($userId, 'create_stock_opname', 'stock_opnames', $opnameId, null, ['opname_number' => $opnameNo]);
            return $opnameId;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** Daftar dokumen opname beserta jumlah item yang diperiksa. */
    public static function listOpnames(): array
    {
        return Database::fetchAll(
            'SELECT so.*, u.name AS user_name,
                    (SELECT COUNT(*) FROM stock_opname_details sod WHERE sod.stock_opname_id = so.id) AS item_count
             FROM stock_opnames so
             JOIN users u ON u.id = so.user_id
             ORDER BY so.id DESC'
        );
    }

    /** Rincian item satu dokumen opname. */
    public static function getOpnameDetails(int $opnameId): array
    {
        return Database::fetchAll(
            'SELECT sod.*, p.sku, p.name AS product_name
             FROM stock_opname_details sod
             JOIN products p ON p.id = sod.product_id
             WHERE sod.stock_opname_id = ?
             ORDER BY sod.id ASC',
            [$opnameId]
        );
    }
}
