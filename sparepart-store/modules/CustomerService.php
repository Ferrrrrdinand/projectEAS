<?php
/**
 * CustomerService.php — Data pelanggan (customer).
 *
 * Selain data dasar, modul ini menghitung statistik pelanggan: jumlah
 * transaksi dan total belanja. Perhitungan dilakukan dengan agregasi SQL
 * (COUNT, SUM) + LEFT JOIN agar pelanggan tanpa transaksi tetap muncul.
 */

declare(strict_types=1);

class CustomerService
{
    /**
     * Daftar pelanggan + statistik belanja.
     *
     * LEFT JOIN dipakai supaya pelanggan yang belum pernah bertransaksi tetap
     * tampil (dengan total 0). COALESCE(..., 0) mengubah NULL menjadi 0.
     * CASE WHEN hanya menjumlah transaksi berstatus 'completed'.
     * GROUP BY c.id wajib karena ada fungsi agregat (COUNT/SUM).
     */
    public static function list(string $search = ''): array
    {
        $where = '1=1';
        $params = [];
        if (trim($search) !== '') {
            $q = '%' . trim($search) . '%';
            $where = '(c.name LIKE ? OR c.phone LIKE ? OR c.email LIKE ?)';
            $params = [$q, $q, $q];
        }

        return Database::fetchAll(
            "SELECT c.*,
                    COUNT(t.id) AS total_transactions,
                    COALESCE(SUM(CASE WHEN t.status = 'completed' THEN t.grand_total ELSE 0 END), 0) AS total_spent
             FROM customers c
             LEFT JOIN transactions t ON t.customer_id = c.id
             WHERE {$where}
             GROUP BY c.id
             ORDER BY c.name ASC",
            $params
        );
    }

    /** Detail satu pelanggan beserta daftar transaksinya (terbaru di atas). */
    public static function find(int $id): ?array
    {
        $customer = Database::fetchOne('SELECT * FROM customers WHERE id = ? LIMIT 1', [$id]);
        if (!$customer) {
            return null;
        }

        // Data tambahan ditempel ke array pelanggan dengan key 'transactions'.
        $customer['transactions'] = Database::fetchAll(
            'SELECT t.*, u.name AS cashier_name
             FROM transactions t
             JOIN users u ON u.id = t.user_id
             WHERE t.customer_id = ?
             ORDER BY t.id DESC',
            [$id]
        );
        return $customer;
    }

    /** Simpan pelanggan (UPDATE bila $id ada, INSERT bila null). */
    public static function save(?int $id, array $data, ?int $actorId = null): int
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new InvalidArgumentException('Nama pelanggan wajib diisi.');
        }
        $phone = trim((string) ($data['phone'] ?? ''));
        $email = trim((string) ($data['email'] ?? '')) ?: null;
        $address = trim((string) ($data['address'] ?? ''));
        $notes = trim((string) ($data['notes'] ?? ''));

        if ($id) {
            Database::execute(
                'UPDATE customers SET name = ?, phone = ?, email = ?, address = ?, notes = ? WHERE id = ?',
                [$name, $phone, $email, $address, $notes, $id]
            );
            Logger::audit($actorId, 'update_customer', 'customers', $id, null, ['name' => $name]);
            return $id;
        }

        $newId = Database::insert(
            'INSERT INTO customers (name, phone, email, address, notes) VALUES (?, ?, ?, ?, ?)',
            [$name, $phone, $email, $address, $notes]
        );
        Logger::audit($actorId, 'create_customer', 'customers', $newId, null, ['name' => $name]);
        return $newId;
    }

    /** Hapus pelanggan, ditolak bila punya riwayat transaksi. */
    public static function delete(int $id, ?int $actorId = null): void
    {
        $used = Database::fetchOne('SELECT COUNT(*) AS cnt FROM transactions WHERE customer_id = ?', [$id]);
        if (($used['cnt'] ?? 0) > 0) {
            throw new RuntimeException('Pelanggan tidak dapat dihapus karena memiliki riwayat transaksi.');
        }
        Database::execute('DELETE FROM customers WHERE id = ?', [$id]);
        Logger::audit($actorId, 'delete_customer', 'customers', $id);
    }
}
