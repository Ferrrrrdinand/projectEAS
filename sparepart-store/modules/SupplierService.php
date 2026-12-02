<?php
/**
 * SupplierService.php — Data pemasok (supplier) barang.
 *
 * Supplier dipakai di modul pembelian (purchases). Supplier tidak bisa dihapus
 * bila sudah dipakai pada dokumen pembelian agar riwayat tetap utuh.
 */

declare(strict_types=1);

class SupplierService
{
    /** Daftar supplier + jumlah pembelian yang pernah dilakukan. */
    public static function list(bool $onlyActive = false): array
    {
        $sql = 'SELECT s.*, (SELECT COUNT(*) FROM purchases p WHERE p.supplier_id = s.id) AS purchase_count
                FROM suppliers s';
        if ($onlyActive) {
            $sql .= ' WHERE s.is_active = 1';
        }
        $sql .= ' ORDER BY s.name ASC';
        return Database::fetchAll($sql);
    }

    /** Simpan supplier: UPDATE bila $id diisi, INSERT bila null. */
    public static function save(?int $id, array $data, ?int $actorId = null): int
    {
        // Ambil & bersihkan input; email kosong disimpan sebagai NULL.
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new InvalidArgumentException('Nama supplier wajib diisi.');
        }
        $cp = trim((string) ($data['contact_person'] ?? ''));
        $phone = trim((string) ($data['phone'] ?? ''));
        $email = trim((string) ($data['email'] ?? '')) ?: null;
        $address = trim((string) ($data['address'] ?? ''));
        $notes = trim((string) ($data['notes'] ?? ''));
        $isActive = isset($data['is_active']) ? (int) $data['is_active'] : 1;

        if ($id) {
            Database::execute(
                'UPDATE suppliers SET name = ?, contact_person = ?, phone = ?, email = ?, address = ?, notes = ?, is_active = ? WHERE id = ?',
                [$name, $cp, $phone, $email, $address, $notes, $isActive, $id]
            );
            Logger::audit($actorId, 'update_supplier', 'suppliers', $id, null, ['name' => $name]);
            return $id;
        }

        $newId = Database::insert(
            'INSERT INTO suppliers (name, contact_person, phone, email, address, notes, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$name, $cp, $phone, $email, $address, $notes, $isActive]
        );
        Logger::audit($actorId, 'create_supplier', 'suppliers', $newId, null, ['name' => $name]);
        return $newId;
    }

    /** Hapus supplier, ditolak bila sudah punya riwayat pembelian. */
    public static function delete(int $id, ?int $actorId = null): void
    {
        $used = Database::fetchOne('SELECT COUNT(*) AS cnt FROM purchases WHERE supplier_id = ?', [$id]);
        if (($used['cnt'] ?? 0) > 0) {
            throw new RuntimeException('Supplier tidak dapat dihapus karena memiliki riwayat pembelian.');
        }
        Database::execute('DELETE FROM suppliers WHERE id = ?', [$id]);
        Logger::audit($actorId, 'delete_supplier', 'suppliers', $id);
    }
}
