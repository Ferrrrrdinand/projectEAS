<?php
declare(strict_types=1);

class PosService
{
    public static function getOpenCashSession(int $userId): ?array
    {
        return Database::fetchOne(
            'SELECT * FROM cash_sessions WHERE user_id = ? AND status = "open" ORDER BY id DESC LIMIT 1',
            [$userId]
        );
    }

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

    public static function closeCashSession(int $sessionId, int $userId, float $closingBalance, string $notes = ''): void
    {
        $session = Database::fetchOne(
            'SELECT * FROM cash_sessions WHERE id = ? AND user_id = ? AND status = "open" LIMIT 1',
            [$sessionId, $userId]
        );
        if (!$session) {
            throw new RuntimeException('Sesi kasir tidak ditemukan atau sudah ditutup.');
        }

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
     * Membuat transaksi penjualan (dipakai oleh Web POS maupun Telegram Bot)
     *
     * @param array $items    [['product_id' => int, 'qty' => int, 'discount' => float]]
     * @param array $payments [['method' => 'cash|bank_transfer|qris|debit_credit', 'amount' => float, 'reference' => string|null]]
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
            $prefix = Helper::getSetting('invoice_prefix', 'INV');
            $invoiceNumber = Helper::generateDocNumber($prefix, 'transactions', 'invoice_number');

            $subtotal = 0.0;
            $preparedItems = [];

            foreach ($items as $item) {
                $productId = (int) ($item['product_id'] ?? 0);
                $qty = (int) ($item['qty'] ?? 0);
                $itemDiscount = max(0.0, (float) ($item['discount'] ?? 0));

                if ($productId <= 0 || $qty <= 0) {
                    throw new InvalidArgumentException('Produk dan jumlah harus valid.');
                }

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

            $discountAmount = max(0.0, (float) ($options['discount_amount'] ?? 0));
            $afterDiscount = max(0.0, $subtotal - $discountAmount);

            $taxEnabled = Helper::getSetting('tax_enabled', '0') === '1';
            $taxRate = (float) Helper::getSetting('tax_rate', '11');
            $taxAmount = $taxEnabled ? round($afterDiscount * ($taxRate / 100), 2) : 0.0;

            $grandTotal = round($afterDiscount + $taxAmount, 2);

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
                    continue;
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

            $changeAmount = max(0.0, round($totalPaid - $grandTotal, 2));
            $customerId = !empty($options['customer_id']) ? (int) $options['customer_id'] : null;
            $openSession = self::getOpenCashSession($userId);
            $cashSessionId = $openSession ? (int) $openSession['id'] : null;
            $requestedChannel = (string) ($options['channel'] ?? 'pos_web');
            $channel = in_array($requestedChannel, ['pos_web', 'telegram_bot', 'api'], true) ? $requestedChannel : 'pos_web';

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

            return self::find($transactionId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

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

    public static function findByInvoice(string $invoiceNumber): ?array
    {
        $row = Database::fetchOne('SELECT id FROM transactions WHERE invoice_number = ? LIMIT 1', [trim($invoiceNumber)]);
        return $row ? self::find((int) $row['id']) : null;
    }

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
        if (!empty($trx['payments'])) {
            $methods = array_map(fn($p) => strtoupper($p['payment_method']) . ' (' . Helper::formatRupiah($p['amount']) . ')', $trx['payments']);
            $lines[] = "Metode    : " . implode(', ', $methods);
        }
        $lines[] = "--------------------------------";
        $lines[] = $footer;

        return implode("\n", $lines);
    }
}
