<?php
declare(strict_types=1);

class InventoryService
{
    public static function adjustStock(
        int $productId,
        string $movementType,
        int $qtyChange,
        string $notes,
        int $userId,
        ?string $referenceType = 'manual',
        ?int $referenceId = null
    ): void {
        $allowedTypes = ['in', 'out', 'adjustment', 'opname', 'return', 'purchase'];
        if (!in_array($movementType, $allowedTypes, true)) {
            throw new InvalidArgumentException('Tipe pergerakan stok tidak valid.');
        }
        if ($qtyChange === 0) {
            throw new InvalidArgumentException('Jumlah perubahan stok tidak boleh 0.');
        }

        $pdo = Database::getInstance();
        $startedTx = !$pdo->inTransaction();
        if ($startedTx) {
            $pdo->beginTransaction();
        }

        try {
            $product = Database::fetchOne('SELECT id, name, stock FROM products WHERE id = ? FOR UPDATE', [$productId]);
            if (!$product) {
                throw new RuntimeException('Produk tidak ditemukan.');
            }

            $stockBefore = (int) $product['stock'];
            $stockAfter = $stockBefore + $qtyChange;
            if ($stockAfter < 0) {
                throw new RuntimeException("Stok {$product['name']} tidak mencukupi (tersedia: {$stockBefore}).");
            }

            Database::execute('UPDATE products SET stock = ? WHERE id = ?', [$stockAfter, $productId]);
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

    public static function createOpname(array $items, int $userId, string $notes = ''): int
    {
        if (empty($items)) {
            throw new InvalidArgumentException('Minimal satu produk harus diisi pada stok opname.');
        }

        $pdo = Database::getInstance();
        $pdo->beginTransaction();
        try {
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
                    continue;
                }
                $systemStock = (int) $product['stock'];
                $diff = $physicalStock - $systemStock;

                Database::insert(
                    'INSERT INTO stock_opname_details (stock_opname_id, product_id, system_stock, physical_stock, difference, notes)
                     VALUES (?, ?, ?, ?, ?, ?)',
                    [$opnameId, $productId, $systemStock, $physicalStock, $diff, $itemNote]
                );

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
