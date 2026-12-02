<?php
/**
 * PurchaseService.php — Pembelian barang dari supplier.
 *
 * Dua kondisi pembelian:
 *   - ordered  : PO dibuat, barang belum datang (stok belum bertambah).
 *   - received : barang sudah diterima (stok bertambah & harga beli produk diperbarui).
 */

declare(strict_types=1);

class PurchaseService
{
    /** Daftar semua dokumen pembelian + nama supplier dan petugas. */
    public static function list(): array
    {
        return Database::fetchAll(
            'SELECT pu.*, s.name AS supplier_name, u.name AS user_name
             FROM purchases pu
             JOIN suppliers s ON s.id = pu.supplier_id
             JOIN users u ON u.id = pu.user_id
             ORDER BY pu.id DESC'
        );
    }

    /** Detail satu pembelian beserta item-itemnya. */
    public static function find(int $id): ?array
    {
        $purchase = Database::fetchOne(
            'SELECT pu.*, s.name AS supplier_name, u.name AS user_name
             FROM purchases pu
             JOIN suppliers s ON s.id = pu.supplier_id
             JOIN users u ON u.id = pu.user_id
             WHERE pu.id = ? LIMIT 1',
            [$id]
        );
        if (!$purchase) {
            return null;
        }

        $purchase['details'] = Database::fetchAll(
            'SELECT pd.*, p.sku, p.name AS product_name
             FROM purchase_details pd
             JOIN products p ON p.id = pd.product_id
             WHERE pd.purchase_id = ?',
            [$id]
        );
        return $purchase;
    }

    /**
     * Buat dokumen pembelian.
     *
     * @param int   $supplierId Supplier yang dipilih
     * @param array $items      [['product_id' => int, 'qty' => int, 'unit_cost' => float]]
     * @param array $options    discount_amount, tax_amount, receive_now, payment_status, notes
     * @return int ID pembelian
     */
    public static function create(int $supplierId, array $items, int $userId, array $options = []): int
    {
        if ($supplierId <= 0 || empty($items)) {
            throw new InvalidArgumentException('Supplier dan minimal 1 item pembelian wajib diisi.');
        }
        // Cek supplier lebih awal agar client mendapat pesan 422, bukan error FK 409.
        if (!Database::fetchOne('SELECT id FROM suppliers WHERE id = ? LIMIT 1', [$supplierId])) {
            throw new InvalidArgumentException('Supplier tidak ditemukan.');
        }

        $pdo = Database::getInstance();
        $pdo->beginTransaction();
        try {
            // Nomor PO otomatis, mis. PO-20261202-0001.
            $prefix = Helper::getSetting('purchase_prefix', 'PO');
            $poNumber = Helper::generateDocNumber($prefix, 'purchases', 'purchase_number');

            // Hitung subtotal dan saring item yang tidak valid.
            $subtotal = 0.0;
            $cleanItems = [];
            foreach ($items as $item) {
                $productId = (int) ($item['product_id'] ?? 0);
                $qty = max(1, (int) ($item['qty'] ?? 0));
                $unitCost = max(0, (float) ($item['unit_cost'] ?? 0));
                if ($productId <= 0) {
                    continue;
                }

                $lineTotal = $qty * $unitCost;
                $subtotal += $lineTotal;
                $cleanItems[] = [
                    'product_id' => $productId,
                    'qty'        => $qty,
                    'unit_cost'  => $unitCost,
                    'subtotal'   => $lineTotal,
                ];
            }

            if (empty($cleanItems)) {
                throw new InvalidArgumentException('Item pembelian tidak valid.');
            }

            $discount = max(0, (float) ($options['discount_amount'] ?? 0));
            $tax = max(0, (float) ($options['tax_amount'] ?? 0));
            $grandTotal = max(0, $subtotal - $discount + $tax);

            // receive_now = true berarti barang langsung diterima saat PO dibuat.
            $receiveNow = !empty($options['receive_now']);
            $status = $receiveNow ? 'received' : 'ordered';

            // Whitelist status pembayaran.
            $paymentStatus = in_array($options['payment_status'] ?? 'unpaid', ['paid', 'partial', 'unpaid'], true)
                ? $options['payment_status']
                : 'unpaid';

            $purchaseId = Database::insert(
                'INSERT INTO purchases (purchase_number, supplier_id, user_id, purchase_date, received_date, status, subtotal, discount_amount, tax_amount, grand_total, payment_status, notes)
                 VALUES (?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $poNumber,
                    $supplierId,
                    $userId,
                    $receiveNow ? date('Y-m-d H:i:s') : null,
                    $status,
                    $subtotal,
                    $discount,
                    $tax,
                    $grandTotal,
                    $paymentStatus,
                    trim((string) ($options['notes'] ?? '')),
                ]
            );

            foreach ($cleanItems as $ci) {
                $recQty = $receiveNow ? $ci['qty'] : 0;

                Database::insert(
                    'INSERT INTO purchase_details (purchase_id, product_id, qty, received_qty, unit_cost, subtotal)
                     VALUES (?, ?, ?, ?, ?, ?)',
                    [$purchaseId, $ci['product_id'], $ci['qty'], $recQty, $ci['unit_cost'], $ci['subtotal']]
                );

                if ($receiveNow) {
                    // Harga beli terakhir dipakai sebagai cost_price produk (untuk hitung laba).
                    Database::execute('UPDATE products SET cost_price = ? WHERE id = ?', [$ci['unit_cost'], $ci['product_id']]);

                    // Stok bertambah dan tercatat di kartu stok.
                    InventoryService::adjustStock(
                        $ci['product_id'],
                        'purchase',
                        $ci['qty'],
                        "Penerimaan Pembelian {$poNumber}",
                        $userId,
                        'purchase',
                        $purchaseId
                    );
                }
            }

            $pdo->commit();
            Logger::audit($userId, 'create_purchase', 'purchases', $purchaseId, null, ['purchase_number' => $poNumber]);
            return $purchaseId;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Terima barang untuk PO yang sebelumnya berstatus "ordered".
     * Efek: received_qty diisi, stok bertambah, harga beli produk diperbarui,
     * status berubah menjadi "received".
     */
    public static function receive(int $purchaseId, int $userId): void
    {
        $pdo = Database::getInstance();
        $pdo->beginTransaction();
        try {
            // FOR UPDATE mencegah PO diterima dua kali secara bersamaan.
            $purchase = Database::fetchOne('SELECT * FROM purchases WHERE id = ? FOR UPDATE', [$purchaseId]);
            if (!$purchase) {
                throw new RuntimeException('Data pembelian tidak ditemukan.');
            }
            if ($purchase['status'] === 'received') {
                throw new RuntimeException('Pembelian ini sudah diterima sebelumnya.');
            }
            if ($purchase['status'] === 'cancelled') {
                throw new RuntimeException('Pembelian yang dibatalkan tidak dapat diterima.');
            }

            $details = Database::fetchAll('SELECT * FROM purchase_details WHERE purchase_id = ?', [$purchaseId]);
            foreach ($details as $d) {
                Database::execute('UPDATE purchase_details SET received_qty = qty WHERE id = ?', [$d['id']]);
                Database::execute('UPDATE products SET cost_price = ? WHERE id = ?', [$d['unit_cost'], $d['product_id']]);

                InventoryService::adjustStock(
                    (int) $d['product_id'],
                    'purchase',
                    (int) $d['qty'],
                    "Penerimaan Pembelian {$purchase['purchase_number']}",
                    $userId,
                    'purchase',
                    $purchaseId
                );
            }

            Database::execute(
                'UPDATE purchases SET status = "received", received_date = NOW() WHERE id = ?',
                [$purchaseId]
            );

            $pdo->commit();
            Logger::audit($userId, 'receive_purchase', 'purchases', $purchaseId);
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
