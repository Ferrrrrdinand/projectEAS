<?php
/**
 * ReportService.php — Perhitungan laporan: ringkasan laba-rugi, grafik harian,
 * produk terlaris, dan performa kasir.
 *
 * Semua perhitungan dilakukan di sisi database memakai fungsi agregat
 * (COUNT, SUM, COALESCE) agar cepat dan tidak membebani PHP.
 */

declare(strict_types=1);

class ReportService
{
    /**
     * Ringkasan keuangan pada rentang tanggal.
     *
     * Rumus:
     *   laba kotor  = SUM((harga jual - harga beli) * qty - diskon) - total diskon
     *   laba bersih = laba kotor - total pengeluaran
     *
     * COALESCE(x, 0) mencegah hasil NULL ketika belum ada data.
     */
    public static function summary(string $dateFrom, string $dateTo): array
    {
        // 1. Data penjualan (hanya transaksi berstatus 'completed').
        $sales = Database::fetchOne(
            'SELECT COUNT(*) AS total_transactions,
                    COALESCE(SUM(grand_total), 0) AS total_revenue,
                    COALESCE(SUM(discount_amount), 0) AS total_discount,
                    COALESCE(SUM(tax_amount), 0) AS total_tax
             FROM transactions
             WHERE status = "completed" AND DATE(transaction_date) BETWEEN ? AND ?',
            [$dateFrom, $dateTo]
        );

        // 2. Laba kotor dari detail transaksi.
        $profit = Database::fetchOne(
            'SELECT COALESCE(SUM((td.unit_price - td.cost_price) * td.qty - td.discount_amount), 0) AS gross_profit
             FROM transaction_details td
             JOIN transactions t ON t.id = td.transaction_id
             WHERE t.status = "completed" AND DATE(t.transaction_date) BETWEEN ? AND ?',
            [$dateFrom, $dateTo]
        );

        // 3. Pembelian barang (status 'received' = barang sudah diterima).
        $purchases = Database::fetchOne(
            'SELECT COALESCE(SUM(grand_total), 0) AS total_purchases
             FROM purchases
             WHERE status = "received" AND DATE(purchase_date) BETWEEN ? AND ?',
            [$dateFrom, $dateTo]
        );

        // 4. Pengeluaran operasional.
        $expenses = Database::fetchOne(
            'SELECT COALESCE(SUM(amount), 0) AS total_expenses
             FROM expenses
             WHERE DATE(expense_date) BETWEEN ? AND ?',
            [$dateFrom, $dateTo]
        );

        // 5. Nilai retur (uang yang dikembalikan ke pelanggan).
        $returns = Database::fetchOne(
            'SELECT COALESCE(SUM(refund_amount), 0) AS total_refunds
             FROM transaction_returns
             WHERE DATE(return_date) BETWEEN ? AND ?',
            [$dateFrom, $dateTo]
        );

        // Cast (float) memastikan tipe data konsisten meski driver mengembalikan string.
        $grossProfit = (float) ($profit['gross_profit'] ?? 0) - (float) ($sales['total_discount'] ?? 0);
        $totalExpenses = (float) ($expenses['total_expenses'] ?? 0);

        return [
            'total_transactions' => (int) ($sales['total_transactions'] ?? 0),
            'total_revenue'      => (float) ($sales['total_revenue'] ?? 0),
            'gross_profit'       => $grossProfit,
            'total_purchases'    => (float) ($purchases['total_purchases'] ?? 0),
            'total_expenses'     => $totalExpenses,
            'total_refunds'      => (float) ($returns['total_refunds'] ?? 0),
            'net_profit'         => $grossProfit - $totalExpenses,
        ];
    }

    /** Omzet harian N hari terakhir untuk grafik (GROUP BY tanggal). */
    public static function dailySalesChart(int $days = 14): array
    {
        return Database::fetchAll(
            'SELECT DATE(transaction_date) AS sale_date,
                    COUNT(*) AS trx_count,
                    COALESCE(SUM(grand_total), 0) AS revenue
             FROM transactions
             WHERE status = "completed"
               AND transaction_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
             GROUP BY DATE(transaction_date)
             ORDER BY sale_date ASC',
            [$days]
        );
    }

    /**
     * Produk terlaris / paling sedikit terjual.
     *
     * $order divalidasi ke 'ASC' atau 'DESC' sebelum ditempel ke SQL,
     * karena nama kolom arah urutan tidak bisa memakai placeholder "?".
     */
    public static function topProducts(string $dateFrom, string $dateTo, string $order = 'DESC', int $limit = 10): array
    {
        $dir = strtoupper($order) === 'ASC' ? 'ASC' : 'DESC';

        return Database::fetchAll(
            "SELECT p.id, p.sku, p.name, p.stock,
                    COALESCE(SUM(td.qty), 0) AS qty_sold,
                    COALESCE(SUM(td.subtotal), 0) AS total_sales
             FROM products p
             LEFT JOIN transaction_details td ON td.product_id = p.id
             LEFT JOIN transactions t ON t.id = td.transaction_id
                   AND t.status = 'completed'
                   AND DATE(t.transaction_date) BETWEEN ? AND ?
             WHERE p.status = 'active'
             GROUP BY p.id
             ORDER BY qty_sold {$dir}, total_sales {$dir}
             LIMIT " . (int) $limit,
            [$dateFrom, $dateTo]
        );
    }

    /** Jumlah transaksi & omzet per kasir pada rentang tanggal. */
    public static function cashierPerformance(string $dateFrom, string $dateTo): array
    {
        return Database::fetchAll(
            'SELECT u.id, u.name, u.role,
                    COUNT(t.id) AS total_trx,
                    COALESCE(SUM(t.grand_total), 0) AS total_revenue
             FROM users u
             LEFT JOIN transactions t ON t.user_id = u.id
                   AND t.status = "completed"
                   AND DATE(t.transaction_date) BETWEEN ? AND ?
             WHERE u.role IN ("owner", "admin", "kasir")
             GROUP BY u.id
             ORDER BY total_revenue DESC',
            [$dateFrom, $dateTo]
        );
    }
}
