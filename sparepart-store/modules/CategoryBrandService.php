<?php
/**
 * CategoryBrandService.php — Logika data master untuk kategori dan merek (brand).
 *
 * Kategori dan merek adalah "tabel induk" dari produk: setiap produk wajib
 * punya satu kategori dan satu merek. Karena itu, penghapusan kategori/merek
 * ditolak bila masih dipakai produk.
 *
 * Semua method bersifat static agar bisa dipanggil langsung, mis.
 * CategoryBrandService::listCategories().
 */

declare(strict_types=1);

class CategoryBrandService
{
    /**
     * Ambil daftar kategori beserta jumlah produk yang memakai kategori itu.
     *
     * Subquery `(SELECT COUNT(*) ...)` menghasilkan kolom `product_count`.
     * Parameter $onlyActive = true hanya mengambil kategori aktif (untuk bot).
     */
    public static function listCategories(bool $onlyActive = false): array
    {
        $sql = 'SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count
                FROM categories c';
        if ($onlyActive) {
            $sql .= ' WHERE c.is_active = 1';
        }
        $sql .= ' ORDER BY c.name ASC'; // urut alfabetis
        return Database::fetchAll($sql);
    }

    /**
     * Simpan kategori: UPDATE bila $id diisi, INSERT bila $id = null.
     * Return: ID kategori (baru atau lama).
     */
    public static function saveCategory(?int $id, string $name, string $description = '', int $isActive = 1): int
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidArgumentException('Nama kategori wajib diisi.');
        }

        $slug = Helper::slugify($name); // "Cooling System" -> "cooling-system"

        if ($id) {
            Database::execute(
                'UPDATE categories SET name = ?, slug = ?, description = ?, is_active = ? WHERE id = ?',
                [$name, $slug, trim($description), $isActive, $id]
            );
            Logger::audit(Auth::id(), 'update_category', 'categories', $id, null, ['name' => $name]);
            return $id;
        }

        $newId = Database::insert(
            'INSERT INTO categories (name, slug, description, is_active) VALUES (?, ?, ?, ?)',
            [$name, $slug, trim($description), $isActive]
        );
        Logger::audit(Auth::id(), 'create_category', 'categories', $newId, null, ['name' => $name]);
        return $newId;
    }

    /** Hapus kategori, tetapi tolak bila masih dipakai produk (menjaga integritas data). */
    public static function deleteCategory(int $id): void
    {
        $used = Database::fetchOne('SELECT COUNT(*) AS cnt FROM products WHERE category_id = ?', [$id]);
        if (($used['cnt'] ?? 0) > 0) {
            throw new RuntimeException('Kategori tidak dapat dihapus karena masih digunakan oleh produk.');
        }
        Database::execute('DELETE FROM categories WHERE id = ?', [$id]);
        Logger::audit(Auth::id(), 'delete_category', 'categories', $id);
    }

    /** Daftar merek beserta jumlah produk yang memakainya. */
    public static function listBrands(bool $onlyActive = false): array
    {
        $sql = 'SELECT b.*, (SELECT COUNT(*) FROM products p WHERE p.brand_id = b.id) AS product_count
                FROM brands b';
        if ($onlyActive) {
            $sql .= ' WHERE b.is_active = 1';
        }
        $sql .= ' ORDER BY b.name ASC';
        return Database::fetchAll($sql);
    }

    /** Simpan merek (INSERT bila $id kosong, UPDATE bila ada). */
    public static function saveBrand(?int $id, string $name, string $description = '', int $isActive = 1): int
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidArgumentException('Nama brand wajib diisi.');
        }

        $slug = Helper::slugify($name);

        if ($id) {
            Database::execute(
                'UPDATE brands SET name = ?, slug = ?, description = ?, is_active = ? WHERE id = ?',
                [$name, $slug, trim($description), $isActive, $id]
            );
            Logger::audit(Auth::id(), 'update_brand', 'brands', $id, null, ['name' => $name]);
            return $id;
        }

        $newId = Database::insert(
            'INSERT INTO brands (name, slug, description, is_active) VALUES (?, ?, ?, ?)',
            [$name, $slug, trim($description), $isActive]
        );
        Logger::audit(Auth::id(), 'create_brand', 'brands', $newId, null, ['name' => $name]);
        return $newId;
    }

    /** Hapus merek bila tidak dipakai produk mana pun. */
    public static function deleteBrand(int $id): void
    {
        $used = Database::fetchOne('SELECT COUNT(*) AS cnt FROM products WHERE brand_id = ?', [$id]);
        if (($used['cnt'] ?? 0) > 0) {
            throw new RuntimeException('Brand tidak dapat dihapus karena masih digunakan oleh produk.');
        }
        Database::execute('DELETE FROM brands WHERE id = ?', [$id]);
        Logger::audit(Auth::id(), 'delete_brand', 'brands', $id);
    }
}
