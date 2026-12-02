<?php
/**
 * ExpenseService.php — Pencatatan pengeluaran operasional toko.
 *
 * Contoh pengeluaran: listrik, sewa, gaji, ATK. Data ini dipakai untuk
 * menghitung laba bersih pada ReportService.
 */

declare(strict_types=1);

class ExpenseService
{
    /**
     * Daftar pengeluaran, bisa difilter rentang tanggal.
     * DATE(e.expense_date) mengambil bagian tanggal saja agar perbandingan
     * dengan string 'YYYY-MM-DD' tepat.
     */
    public static function list(?string $dateFrom = null, ?string $dateTo = null): array
    {
        $where = ['1=1'];
        $params = [];

        if ($dateFrom) {
            $where[] = 'DATE(e.expense_date) >= ?';
            $params[] = $dateFrom;
        }
        if ($dateTo) {
            $where[] = 'DATE(e.expense_date) <= ?';
            $params[] = $dateTo;
        }

        return Database::fetchAll(
            'SELECT e.*, u.name AS user_name
             FROM expenses e
             JOIN users u ON u.id = e.user_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY e.expense_date DESC, e.id DESC',
            $params
        );
    }

    /** Catat pengeluaran baru + nomor dokumen otomatis (mis. EXP-20261202-0001). */
    public static function create(array $data, int $userId, ?array $receiptFile = null): int
    {
        $category = trim((string) ($data['category'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));
        $amount = max(0.0, (float) ($data['amount'] ?? 0));
        $expenseDate = trim((string) ($data['expense_date'] ?? '')) ?: date('Y-m-d H:i:s');

        // Metode pembayaran harus salah satu nilai ENUM di tabel expenses.
        $method = (string) ($data['payment_method'] ?? 'cash');
        if (!in_array($method, ['cash', 'bank_transfer', 'qris', 'debit_credit'], true)) {
            throw new InvalidArgumentException('Metode pembayaran pengeluaran tidak valid.');
        }

        if ($category === '' || $description === '' || $amount <= 0) {
            throw new InvalidArgumentException('Kategori, deskripsi, dan nominal pengeluaran wajib diisi.');
        }

        // Bukti pengeluaran (struk/foto) opsional.
        $receiptPath = null;
        if ($receiptFile && !empty($receiptFile['tmp_name'])) {
            $receiptPath = Helper::uploadImage($receiptFile, 'receipts');
        }

        $prefix = Helper::getSetting('expense_prefix', 'EXP');
        $expenseNo = Helper::generateDocNumber($prefix, 'expenses', 'expense_number');

        $id = Database::insert(
            'INSERT INTO expenses (expense_number, category, description, amount, expense_date, payment_method, receipt_path, user_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$expenseNo, $category, $description, $amount, $expenseDate, $method, $receiptPath, $userId]
        );
        Logger::audit($userId, 'create_expense', 'expenses', $id, null, ['expense_number' => $expenseNo, 'amount' => $amount]);
        return $id;
    }

    /** Hapus catatan pengeluaran (dipakai bila salah input). */
    public static function delete(int $id, int $userId): void
    {
        Database::execute('DELETE FROM expenses WHERE id = ?', [$id]);
        Logger::audit($userId, 'delete_expense', 'expenses', $id);
    }
}
