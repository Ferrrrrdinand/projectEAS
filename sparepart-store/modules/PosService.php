<?php
/**
 * PosService.php — Inti proses kasir (Point of Sale).
 *
 * Isi modul:
 *   1. Buka/tutup sesi kas (cash session) untuk rekonsiliasi uang tunai.
 *   2. createSale(): menyimpan transaksi penjualan lengkap (header, detail,
 *      pembayaran, dan pengurangan stok) dalam SATU transaksi database.
 *   3. Pencarian & daftar transaksi.
 *   4. formatReceiptText(): menyusun struk teks untuk dikirim ke Telegram.
 */

declare(strict_types=1);

class PosService
{
    /** Cari sesi kas yang masih terbuka milik satu kasir. */
    public static function getOpenCashSession(int $userId): ?array
    {
        return Database::fetchOne(
            'SELECT * FROM cash_sessions WHERE user_id = ? AND status = "open" ORDER BY id DESC LIMIT 1',
            [$userId]
        );
    }

    /** Buka sesi kas baru dengan modal awal. Ditolak bila masih ada sesi terbuka. */
    public static function openCashSession(int $userId, float $openingBalance, string $notes = ''): int
    {
        if (self::getOpenCashSession($userId)) {
            throw new RuntimeException('Anda masih memiliki sesi kasir yang terbuka.');
        }

        return Database::insert(
            'INSERT INTO cash_sessions (user_id, opening_balance, status, opened_at, notes) VALUES (?, ?, "open", NOW(), ?)',
            [$userId, max(0, $openingBalance), trim($notes)]
        );
    }

    /**
     * Tutup sesi kas dan hitung selisih uang.
     *
     * expected_balance = modal awal + total penjualan tunai pada sesi tersebut.
     * difference       = uang fisik saat tutup - saldo seharusnya
     *                    (positif = lebih, negatif = kurang).
     */
    public static function closeCashSession(int $sessionId, int $userId, float $closingBalance, string $notes = ''): void
    {
        $session = Database::fetchOne(
            'SELECT * FROM cash_sessions WHERE id = ? AND user_id = ? AND status = "open" LIMIT 1',
            [$sessionId, $userId]
        );
        if (!$session) {
            throw new RuntimeException('Sesi kasir tidak ditemukan atau sudah ditutup.');
        }

        // Hanya pembayaran tunai berstatus sukses dari transaksi selesai yang dihitung.
        $cashSales = Database::fetchOne(
            'SELECT COALESCE(SUM(p.amount), 0) AS total_cash
             FROM payments p
             JOIN transactions t ON t.id = p.transaction_id
             WHERE t.cash_session_id = ? AND p.payment_method = "cash" AND p.status = "success" AND t.status = "completed"',
            [$sessionId]
        );

        $expected = (float) $session['opening_balance'] + (float) ($cashSales['total_cash'] ?? 0);
        $diff = $closingBalance - $expected;

        Database::execute(
            'UPDATE cash_sessions SET closing_balance = ?, expected_balance = ?, difference = ?, status = "closed", closed_at = NOW(), notes = ? WHERE id = ?',
            [$closingBalance, $expected, $diff, trim($notes), $sessionId]
        );
    }

    /**
     * Simpan transaksi penjualan (dipakai bot Telegram maupun API).
     *
     * Alur:
     *   1. Buat nomor invoice (INV-YYYYMMDD-0001).
     *   2. Untuk tiap item: kunci baris produk (FOR UPDATE), cek stok & status,
     *      hitung subtotal baris.
     *   3. Hitung diskon, pajak, grand total.
     *   4. Validasi pembayaran (metode whitelist, total bayar >= grand total).
     *   5. INSERT header transaksi, detail, pembayaran.
     *   6. Kurangi stok lewat InventoryService (tercatat di kartu stok).
     *   7. commit; jika ada error rollBack seluruhnya.
     *
     * @param array $items    [['product_id' => int, 'qty' => int, 'discount' => float]]
     * @param array $payments [['method' => 'cash|bank_transfer|qris|debit_credit', 'amount' => float, 'reference' => string|null]]
     * @param array $options  customer_id, discount_amount, notes, channel
     * @return array Transaksi lengkap (header + details + payments)
     */
    public static function createSale(array $items, array $payments, int $userId, array $options = []): array
    {
        if (empty($items)) {
            throw new InvalidArgumentException('Keranjang belanja kosong.');
        }
        if (empty($payments)) {
            throw new InvalidArgumentException('Metode pembayaran wajib dipilih.');
        }

        $pdo = Database::getInstance();
        $pdo->beginTransaction();

        try {
            // ---------- 1. Nomor invoice ----------
            $prefix = Helper::getSetting('invoice_prefix', 'INV');
            $invoiceNumber = Helper::generateDocNumber($prefix, 'transactions', 'invoice_number');

            // ---------- 2. Hitung item ----------
            $subtotal = 0.0;
            $preparedItems = []; // data sementara sebelum disimpan

            foreach ($items as $item) {
                $productId = (int) ($item['product_id'] ?? 0);
                $qty = (int) ($item['qty'] ?? 0);
                // `discount_amount` diterima sebagai alias `discount` agar sesuai
                // dengan contoh body di README.
                $itemDiscount = max(0.0, (float) ($item['discount'] ?? $item['discount_amount'] ?? 0));

                if ($productId <= 0 || $qty <= 0) {
                    throw new InvalidArgumentException('Produk dan jumlah harus valid.');
                }

                // FOR UPDATE mengunci baris produk selama transaksi berjalan,
                // mencegah stok terjual melebihi jumlah (oversell) saat request bersamaan.
                $product = Database::fetchOne(
                    'SELECT id, sku, name, cost_price, sell_price, stock, status FROM products WHERE id = ? FOR UPDATE',
                    [$productId]
                );
                if (!$product || $product['status'] !== 'active') {
                    throw new RuntimeException('Produk tidak ditemukan atau tidak aktif.');
                }
                if ((int) $product['stock'] < $qty) {
                    throw new RuntimeException("Stok {$product['name']} tidak mencukupi (tersedia: {$product['stock']}).");
                }

                $unitPrice = (float) $product['sell_price'];
                $lineSubtotal = max(0.0, ($unitPrice * $qty) - $itemDiscount);
                $subtotal += $lineSubtotal;

                // snapshot = salinan nama/SKU saat transaksi, agar struk lama tetap
                // benar walau nama produk diubah kemudian.
                $preparedItems[] = [
                    'product_id'            => $productId,
                    'product_name_snapshot' => $product['name'],
                    'sku_snapshot'          => $product['sku'],
                    'qty'                   => $qty,
                    'cost_price'            => (float) $product['cost_price'],
                    'unit_price'            => $unitPrice,
                    'discount_amount'       => $itemDiscount,
                    'subtotal'              => $lineSubtotal,
                ];
            }

            // ---------- 3. Diskon & pajak ----------
            $discountAmount = max(0.0, (float) ($options['discount_amount'] ?? 0));
            $afterDiscount = max(0.0, $subtotal - $discountAmount);

            // Pajak hanya dihitung bila setting tax_enabled = 1.
            $taxEnabled = Helper::getSetting('tax_enabled', '0') === '1';
            $taxRate = (float) Helper::getSetting('tax_rate', '11');
            $taxAmount = $taxEnabled ? round($afterDiscount * ($taxRate / 100), 2) : 0.0;

            $grandTotal = round($afterDiscount + $taxAmount, 2);

            // ---------- 4. Validasi pembayaran ----------
            $totalPaid = 0.0;
            $allowedMethods = ['cash', 'bank_transfer', 'qris', 'debit_credit'];
            $cleanPayments = [];

            foreach ($payments as $p) {
                $method = $p['method'] ?? 'cash';
                if (!in_array($method, $allowedMethods, true)) {
                    throw new InvalidArgumentException('Metode pembayaran tidak valid.');
                }

                $amount = max(0.0, (float) ($p['amount'] ?? 0));
                if ($amount <= 0) {
                    continue; // pembayaran nol diabaikan
                }

                $totalPaid += $amount;
                $cleanPayments[] = [
                    'method'    => $method,
                    'amount'    => $amount,
                    'reference' => trim((string) ($p['reference'] ?? '')) ?: null,
                ];
            }

            if (empty($cleanPayments) || $totalPaid < $grandTotal) {
                throw new RuntimeException('Total pembayaran kurang dari Grand Total (' . Helper::formatRupiah($grandTotal) . ').');
            }

            // Kembalian dan channel (pos_web / telegram_bot / api).
            $changeAmount = max(0.0, round($totalPaid - $grandTotal, 2));
            $customerId = !empty($options['customer_id']) ? (int) $options['customer_id'] : null;
            $openSession = self::getOpenCashSession($userId);
            $cashSessionId = $openSession ? (int) $openSession['id'] : null;

            $requestedChannel = (string) ($options['channel'] ?? 'pos_web');
            $channel = in_array($requestedChannel, ['pos_web', 'telegram_bot', 'api'], true) ? $requestedChannel : 'pos_web';

            // ---------- 5. Simpan header transaksi ----------
            $transactionId = Database::insert(
                'INSERT INTO transactions
                 (invoice_number, customer_id, user_id, cash_session_id, channel, subtotal, discount_amount, tax_amount, grand_total, paid_amount, change_amount, payment_status, status, notes, transaction_date)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "paid", "completed", ?, NOW())',
                [
                    $invoiceNumber,
                    $customerId,
                    $userId,
                    $cashSessionId,
                    $channel,
                    $subtotal,
                    $discountAmount,
                    $taxAmount,
                    $grandTotal,
                    $totalPaid,
                    $changeAmount,
                    trim((string) ($options['notes'] ?? '')),
                ]
            );

            // ---------- 6. Simpan detail + kurangi stok ----------
            foreach ($preparedItems as $pi) {
                Database::insert(
                    'INSERT INTO transaction_details
                     (transaction_id, product_id, product_name_snapshot, sku_snapshot, qty, cost_price, unit_price, discount_amount, subtotal)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $transactionId,
                        $pi['product_id'],
                        $pi['product_name_snapshot'],
                        $pi['sku_snapshot'],
                        $pi['qty'],
                        $pi['cost_price'],
                        $pi['unit_price'],
                        $pi['discount_amount'],
                        $pi['subtotal'],
                    ]
                );

                // qty negatif = stok keluar.
                InventoryService::adjustStock(
                    $pi['product_id'],
                    'out',
                    -$pi['qty'],
                    "Penjualan {$invoiceNumber}",
                    $userId,
                    'transaction',
                    $transactionId
                );
            }

            // ---------- 7. Simpan pembayaran ----------
            foreach ($cleanPayments as $cp) {
                Database::insert(
                    'INSERT INTO payments (transaction_id, payment_method, amount, reference_number, status, paid_at, created_by)
                     VALUES (?, ?, ?, ?, "success", NOW(), ?)',
                    [$transactionId, $cp['method'], $cp['amount'], $cp['reference'], $userId]
                );
            }

            $pdo->commit();

            Logger::audit($userId, 'create_transaction', 'transactions', $transactionId, null, [
                'invoice_number' => $invoiceNumber,
                'grand_total'    => $grandTotal,
                'channel'        => $channel,
            ]);

            // Kembalikan data lengkap transaksi yang baru dibuat.
            return self::find($transactionId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Daftar transaksi dengan filter tanggal, channel, dan kata kunci. */
    public static function list(array $filters = []): array
    {
        $where = ['1=1'];
        $params = [];

        if (!empty($filters['date_from'])) {
            $where[] = 'DATE(t.transaction_date) >= ?';
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'DATE(t.transaction_date) <= ?';
            $params[] = $filters['date_to'];
        }
        if (!empty($filters['channel'])) {
            $where[] = 't.channel = ?';
            $params[] = $filters['channel'];
        }
        if (!empty($filters['search'])) {
            $q = '%' . trim($filters['search']) . '%';
            $where[] = '(t.invoice_number LIKE ? OR c.name LIKE ? OR u.name LIKE ?)';
            $params[] = $q;
            $params[] = $q;
            $params[] = $q;
        }

        return Database::fetchAll(
            'SELECT t.*, u.name AS cashier_name, c.name AS customer_name
             FROM transactions t
             JOIN users u ON u.id = t.user_id
             LEFT JOIN customers c ON c.id = t.customer_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY t.id DESC
             LIMIT 200',
            $params
        );
    }

    /** Detail satu transaksi: header + daftar item + daftar pembayaran. */
    public static function find(int $id): ?array
    {
        $trx = Database::fetchOne(
            'SELECT t.*, u.name AS cashier_name, c.name AS customer_name, c.phone AS customer_phone
             FROM transactions t
             JOIN users u ON u.id = t.user_id
             LEFT JOIN customers c ON c.id = t.customer_id
             WHERE t.id = ? LIMIT 1',
            [$id]
        );
        if (!$trx) {
            return null;
        }

        $trx['details'] = Database::fetchAll('SELECT * FROM transaction_details WHERE transaction_id = ?', [$id]);
        $trx['payments'] = Database::fetchAll('SELECT * FROM payments WHERE transaction_id = ?', [$id]);
        return $trx;
    }

    /** Cari transaksi berdasarkan nomor invoice, lalu ambil detailnya. */
    public static function findByInvoice(string $invoiceNumber): ?array
    {
        $row = Database::fetchOne('SELECT id FROM transactions WHERE invoice_number = ? LIMIT 1', [trim($invoiceNumber)]);
        return $row ? self::find((int) $row['id']) : null;
    }

    /**
     * Susun struk dalam bentuk teks (Markdown Telegram).
     * Baris-baris dikumpulkan dalam array $lines lalu digabung dengan implode("\n").
     */
    public static function formatReceiptText(array $trx): string
    {
        $storeName = Helper::getSetting('store_name', 'Sparepart Computer Store');
        $storeAddr = Helper::getSetting('store_address', '');
        $footer    = Helper::getSetting('receipt_footer', 'Terima kasih telah berbelanja!');

        $lines = [
            "🧾 *STRUK TRANSAKSI*",
            "*{$storeName}*",
        ];
        if ($storeAddr !== '' && $storeAddr !== 'Belum diatur') {
            $lines[] = $storeAddr;
        }

        $lines[] = "--------------------------------";
        $lines[] = "No      : `{$trx['invoice_number']}`";
        $lines[] = "Tanggal : " . date('d/m/Y H:i', strtotime($trx['transaction_date']));
        $lines[] = "Kasir   : {$trx['cashier_name']}";
        if (!empty($trx['customer_name'])) {
            $lines[] = "Pelanggan: {$trx['customer_name']}";
        }
        $lines[] = "--------------------------------";

        // Rincian item.
        foreach ($trx['details'] as $d) {
            $lines[] = "{$d['product_name_snapshot']}";
            $lines[] = "  {$d['qty']} x " . Helper::formatRupiah($d['unit_price']) . " = " . Helper::formatRupiah($d['subtotal']);
        }

        $lines[] = "--------------------------------";
        $lines[] = "Subtotal  : " . Helper::formatRupiah($trx['subtotal']);
        if ((float) $trx['discount_amount'] > 0) {
            $lines[] = "Diskon    : -" . Helper::formatRupiah($trx['discount_amount']);
        }
        if ((float) $trx['tax_amount'] > 0) {
            $lines[] = "Pajak     : " . Helper::formatRupiah($trx['tax_amount']);
        }
        $lines[] = "*TOTAL    : " . Helper::formatRupiah($trx['grand_total']) . "*";
        $lines[] = "Dibayar   : " . Helper::formatRupiah($trx['paid_amount']);
        $lines[] = "Kembali   : " . Helper::formatRupiah($trx['change_amount']);

        // Ringkasan metode pembayaran (arrow function fn() = fungsi singkat).
        if (!empty($trx['payments'])) {
            $methods = array_map(fn($p) => strtoupper($p['payment_method']) . ' (' . Helper::formatRupiah($p['amount']) . ')', $trx['payments']);
            $lines[] = "Metode    : " . implode(', ', $methods);
        }

        $lines[] = "--------------------------------";
        $lines[] = $footer;

        return implode("\n", $lines);
    }
}
