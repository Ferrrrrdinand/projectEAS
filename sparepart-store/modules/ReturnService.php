<?php
/**
 * ReturnService.php — Retur penjualan (barang dikembalikan pelanggan).
 *
 * Aturan bisnis yang dijaga:
 *   1. Jumlah retur tidak boleh melebihi qty yang dibeli dikurangi retur sebelumnya.
 *   2. Stok hanya ditambah kembali bila barang berstatus "good" dan restock = 1.
 *   3. Semua langkah dijalankan dalam satu transaksi database.
 */

declare(strict_types=1);

class ReturnService
{
    /** Daftar semua retur + info invoice, produk, dan petugas. */
    public static function list(): array
    {
        return Database::fetchAll(
            'SELECT r.*, t.invoice_number, p.name AS product_name, p.sku, u.name AS user_name
             FROM transaction_returns r
             JOIN transactions t ON t.id = r.transaction_id
             JOIN products p ON p.id = r.product_id
             JOIN users u ON u.id = r.user_id
             ORDER BY r.id DESC'
        );
    }

    /**
     * Buat retur baru.
     *
     * @param array $data transaction_id, transaction_detail_id, qty_returned,
     *                    item_condition, restock, refund_amount, refund_method, reason
     * @return int ID retur
     */
    public static function create(array $data, int $userId): int
    {
        // Ambil & normalisasi input.
        $transactionId = (int) ($data['transaction_id'] ?? 0);
        $detailId = (int) ($data['transaction_detail_id'] ?? 0);
        $qtyReturned = (int) ($data['qty_returned'] ?? 0);
        $condition = $data['item_condition'] ?? 'good';
        $restock = !empty($data['restock']) ? 1 : 0; // boolean -> 0/1
        $refundAmount = max(0.0, (float) ($data['refund_amount'] ?? 0));
        $refundMethod = $data['refund_method'] ?? 'cash';
        $reason = trim((string) ($data['reason'] ?? ''));

        if ($transactionId <= 0 || $detailId <= 0 || $qtyReturned <= 0 || $reason === '') {
            throw new InvalidArgumentException('Data retur dan alasan wajib diisi lengkap.');
        }

        $pdo = Database::getInstance();
        $pdo->beginTransaction();
        try {
            // Pastikan detail transaksi benar-benar milik transaksi yang disebut.
            $detail = Database::fetchOne(
                'SELECT * FROM transaction_details WHERE id = ? AND transaction_id = ? LIMIT 1',
                [$detailId, $transactionId]
            );
            if (!$detail) {
                throw new RuntimeException('Detail transaksi tidak ditemukan.');
            }

            // Hitung sisa yang masih boleh diretur.
            $prevReturned = Database::fetchOne(
                'SELECT COALESCE(SUM(qty_returned), 0) AS qty_sum FROM transaction_returns WHERE transaction_detail_id = ?',
                [$detailId]
            );
            $availableToReturn = (int) $detail['qty'] - (int) ($prevReturned['qty_sum'] ?? 0);
            if ($qtyReturned > $availableToReturn) {
                throw new RuntimeException("Jumlah retur melebihi sisa item yang bisa diretur ({$availableToReturn}).");
            }

            // Nomor retur berurutan, mis. RET-20261202-0001.
            $prefix = Helper::getSetting('return_prefix', 'RET');
            $returnNumber = Helper::generateDocNumber($prefix, 'transaction_returns', 'return_number');

            $returnId = Database::insert(
                'INSERT INTO transaction_returns
                 (return_number, transaction_id, transaction_detail_id, product_id, user_id, qty_returned, item_condition, restock, refund_amount, refund_method, reason, return_date)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())',
                [
                    $returnNumber,
                    $transactionId,
                    $detailId,
                    (int) $detail['product_id'],
                    $userId,
                    $qtyReturned,
                    $condition,
                    $restock,
                    $refundAmount,
                    $refundMethod,
                    $reason,
                ]
            );

            // Stok kembali hanya jika barang layak jual dan diminta restock.
            if ($restock === 1 && $condition === 'good') {
                InventoryService::adjustStock(
                    (int) $detail['product_id'],
                    'return',
                    $qtyReturned,
                    "Retur Penjualan {$returnNumber} (Kondisi Baik)",
                    $userId,
                    'return',
                    $returnId
                );
            }

            $pdo->commit();
            Logger::audit($userId, 'create_return', 'transaction_returns', $returnId, null, ['return_number' => $returnNumber]);
            return $returnId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
