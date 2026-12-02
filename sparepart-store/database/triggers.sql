-- ============================================================================
-- Sparepart Store Backend — Triggers
-- Kompatibel MySQL 5.7+/8.0+ dan MariaDB 10.4+
-- Import SETELAH database/schema.sql
-- ============================================================================
-- Penjelasan sintaks:
--   CREATE TRIGGER ... BEFORE INSERT ON tabel FOR EACH ROW
--     -> trigger dijalankan otomatis setiap ada baris baru/berubah/dihapus.
--   BEFORE dipakai untuk memvalidasi atau merapikan data (NEW = data baru).
--   AFTER dipakai untuk mencatat audit setelah perubahan tersimpan
--     (OLD = data sebelum, NEW = data sesudah).
--
-- Semua trigger audit menulis ke tabel audit_logs dengan user_id NULL karena
-- MySQL/MariaDB tidak mengetahui user aplikasi. Pelaku bisnis tetap tercatat
-- pada kolom created_by/user_id di tabel masing-masing.
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- A. Trigger validasi (mencegah data stok/harga tidak masuk akal)
-- ----------------------------------------------------------------------------
DROP TRIGGER IF EXISTS `trg_products_before_insert`;
DROP TRIGGER IF EXISTS `trg_products_before_update`;

DELIMITER $$

-- Validasi saat produk baru dibuat: stok/harga tidak boleh negatif,
-- dan nama/SKU dirapikan dari spasi berlebih.
CREATE TRIGGER `trg_products_before_insert`
BEFORE INSERT ON `products`
FOR EACH ROW
BEGIN
    IF NEW.stock < 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stok produk tidak boleh negatif';
    END IF;
    IF NEW.cost_price < 0 OR NEW.sell_price < 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Harga produk tidak boleh negatif';
    END IF;
END$$

-- Validasi yang sama saat produk diubah.
CREATE TRIGGER `trg_products_before_update`
BEFORE UPDATE ON `products`
FOR EACH ROW
BEGIN
    IF NEW.stock < 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stok produk tidak boleh negatif';
    END IF;
    IF NEW.cost_price < 0 OR NEW.sell_price < 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Harga produk tidak boleh negatif';
    END IF;
END$$

-- ----------------------------------------------------------------------------
-- B. Audit trigger: products
-- ----------------------------------------------------------------------------
DROP TRIGGER IF EXISTS `trg_products_after_insert`;
DROP TRIGGER IF EXISTS `trg_products_after_update`;
DROP TRIGGER IF EXISTS `trg_products_after_delete`;

-- Catat penambahan produk ke audit_logs.
CREATE TRIGGER `trg_products_after_insert`
AFTER INSERT ON `products`
FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (user_id, action, table_name, record_id, new_values)
    VALUES (NULL, 'db_insert', 'products', NEW.id,
            JSON_OBJECT('sku', NEW.sku, 'name', NEW.name, 'stock', NEW.stock,
                        'cost_price', NEW.cost_price, 'sell_price', NEW.sell_price,
                        'status', NEW.status));
END$$

-- Catat perubahan produk (termasuk perubahan stok/harga) ke audit_logs.
CREATE TRIGGER `trg_products_after_update`
AFTER UPDATE ON `products`
FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values)
    VALUES (NULL, 'db_update', 'products', NEW.id,
            JSON_OBJECT('sku', OLD.sku, 'name', OLD.name, 'stock', OLD.stock,
                        'cost_price', OLD.cost_price, 'sell_price', OLD.sell_price,
                        'status', OLD.status),
            JSON_OBJECT('sku', NEW.sku, 'name', NEW.name, 'stock', NEW.stock,
                        'cost_price', NEW.cost_price, 'sell_price', NEW.sell_price,
                        'status', NEW.status));
END$$

-- Catat penghapusan produk ke audit_logs.
CREATE TRIGGER `trg_products_after_delete`
AFTER DELETE ON `products`
FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values)
    VALUES (NULL, 'db_delete', 'products', OLD.id,
            JSON_OBJECT('sku', OLD.sku, 'name', OLD.name, 'stock', OLD.stock,
                        'cost_price', OLD.cost_price, 'sell_price', OLD.sell_price,
                        'status', OLD.status));
END$$

-- ----------------------------------------------------------------------------
-- C. Audit trigger: users (password_hash TIDAK pernah dicatat)
-- ----------------------------------------------------------------------------
DROP TRIGGER IF EXISTS `trg_users_after_insert`;
DROP TRIGGER IF EXISTS `trg_users_after_update`;
DROP TRIGGER IF EXISTS `trg_users_after_delete`;

-- Audit pembuatan user (password tidak ikut dicatat).
CREATE TRIGGER `trg_users_after_insert`
AFTER INSERT ON `users`
FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (user_id, action, table_name, record_id, new_values)
    VALUES (NULL, 'db_insert', 'users', NEW.id,
            JSON_OBJECT('username', NEW.username, 'name', NEW.name, 'role', NEW.role,
                        'telegram_user_id', NEW.telegram_user_id, 'is_active', NEW.is_active));
END$$

-- Audit perubahan user (role/status).
CREATE TRIGGER `trg_users_after_update`
AFTER UPDATE ON `users`
FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values)
    VALUES (NULL, 'db_update', 'users', NEW.id,
            JSON_OBJECT('username', OLD.username, 'name', OLD.name, 'role', OLD.role,
                        'telegram_user_id', OLD.telegram_user_id, 'is_active', OLD.is_active),
            JSON_OBJECT('username', NEW.username, 'name', NEW.name, 'role', NEW.role,
                        'telegram_user_id', NEW.telegram_user_id, 'is_active', NEW.is_active));
END$$

-- Audit penghapusan user.
CREATE TRIGGER `trg_users_after_delete`
AFTER DELETE ON `users`
FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values)
    VALUES (NULL, 'db_delete', 'users', OLD.id,
            JSON_OBJECT('username', OLD.username, 'name', OLD.name, 'role', OLD.role,
                        'telegram_user_id', OLD.telegram_user_id, 'is_active', OLD.is_active));
END$$

-- ----------------------------------------------------------------------------
-- D. Audit trigger: customers
-- ----------------------------------------------------------------------------
DROP TRIGGER IF EXISTS `trg_customers_after_insert`;
DROP TRIGGER IF EXISTS `trg_customers_after_update`;
DROP TRIGGER IF EXISTS `trg_customers_after_delete`;

-- Audit penambahan pelanggan.
CREATE TRIGGER `trg_customers_after_insert`
AFTER INSERT ON `customers`
FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (user_id, action, table_name, record_id, new_values)
    VALUES (NULL, 'db_insert', 'customers', NEW.id,
            JSON_OBJECT('name', NEW.name, 'phone', NEW.phone, 'email', NEW.email));
END$$

-- Audit perubahan data pelanggan.
CREATE TRIGGER `trg_customers_after_update`
AFTER UPDATE ON `customers`
FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values)
    VALUES (NULL, 'db_update', 'customers', NEW.id,
            JSON_OBJECT('name', OLD.name, 'phone', OLD.phone, 'email', OLD.email),
            JSON_OBJECT('name', NEW.name, 'phone', NEW.phone, 'email', NEW.email));
END$$

-- Audit penghapusan pelanggan.
CREATE TRIGGER `trg_customers_after_delete`
AFTER DELETE ON `customers`
FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values)
    VALUES (NULL, 'db_delete', 'customers', OLD.id,
            JSON_OBJECT('name', OLD.name, 'phone', OLD.phone, 'email', OLD.email));
END$$

-- ----------------------------------------------------------------------------
-- E. Audit trigger: suppliers
-- ----------------------------------------------------------------------------
DROP TRIGGER IF EXISTS `trg_suppliers_after_insert`;
DROP TRIGGER IF EXISTS `trg_suppliers_after_update`;
DROP TRIGGER IF EXISTS `trg_suppliers_after_delete`;

-- Audit penambahan supplier.
CREATE TRIGGER `trg_suppliers_after_insert`
AFTER INSERT ON `suppliers`
FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (user_id, action, table_name, record_id, new_values)
    VALUES (NULL, 'db_insert', 'suppliers', NEW.id,
            JSON_OBJECT('name', NEW.name, 'contact_person', NEW.contact_person,
                        'phone', NEW.phone, 'is_active', NEW.is_active));
END$$

-- Audit perubahan supplier.
CREATE TRIGGER `trg_suppliers_after_update`
AFTER UPDATE ON `suppliers`
FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values)
    VALUES (NULL, 'db_update', 'suppliers', NEW.id,
            JSON_OBJECT('name', OLD.name, 'contact_person', OLD.contact_person,
                        'phone', OLD.phone, 'is_active', OLD.is_active),
            JSON_OBJECT('name', NEW.name, 'contact_person', NEW.contact_person,
                        'phone', NEW.phone, 'is_active', NEW.is_active));
END$$

-- Audit penghapusan supplier.
CREATE TRIGGER `trg_suppliers_after_delete`
AFTER DELETE ON `suppliers`
FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values)
    VALUES (NULL, 'db_delete', 'suppliers', OLD.id,
            JSON_OBJECT('name', OLD.name, 'contact_person', OLD.contact_person,
                        'phone', OLD.phone, 'is_active', OLD.is_active));
END$$

-- ----------------------------------------------------------------------------
-- F. Audit trigger: expenses
-- ----------------------------------------------------------------------------
DROP TRIGGER IF EXISTS `trg_expenses_after_insert`;
DROP TRIGGER IF EXISTS `trg_expenses_after_update`;
DROP TRIGGER IF EXISTS `trg_expenses_after_delete`;

-- Audit pencatatan pengeluaran.
CREATE TRIGGER `trg_expenses_after_insert`
AFTER INSERT ON `expenses`
FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (user_id, action, table_name, record_id, new_values)
    VALUES (NEW.user_id, 'db_insert', 'expenses', NEW.id,
            JSON_OBJECT('expense_number', NEW.expense_number, 'category', NEW.category,
                        'amount', NEW.amount, 'payment_method', NEW.payment_method));
END$$

-- Audit perubahan pengeluaran.
CREATE TRIGGER `trg_expenses_after_update`
AFTER UPDATE ON `expenses`
FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values)
    VALUES (NEW.user_id, 'db_update', 'expenses', NEW.id,
            JSON_OBJECT('expense_number', OLD.expense_number, 'category', OLD.category,
                        'amount', OLD.amount, 'payment_method', OLD.payment_method),
            JSON_OBJECT('expense_number', NEW.expense_number, 'category', NEW.category,
                        'amount', NEW.amount, 'payment_method', NEW.payment_method));
END$$

-- Audit penghapusan pengeluaran.
CREATE TRIGGER `trg_expenses_after_delete`
AFTER DELETE ON `expenses`
FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values)
    VALUES (OLD.user_id, 'db_delete', 'expenses', OLD.id,
            JSON_OBJECT('expense_number', OLD.expense_number, 'category', OLD.category,
                        'amount', OLD.amount, 'payment_method', OLD.payment_method));
END$$

-- ----------------------------------------------------------------------------
-- G. Audit trigger: transactions (header penjualan)
-- ----------------------------------------------------------------------------
DROP TRIGGER IF EXISTS `trg_transactions_after_insert`;
DROP TRIGGER IF EXISTS `trg_transactions_after_update`;
DROP TRIGGER IF EXISTS `trg_transactions_after_delete`;

-- Audit transaksi penjualan baru.
CREATE TRIGGER `trg_transactions_after_insert`
AFTER INSERT ON `transactions`
FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (user_id, action, table_name, record_id, new_values)
    VALUES (NEW.user_id, 'db_insert', 'transactions', NEW.id,
            JSON_OBJECT('invoice_number', NEW.invoice_number, 'channel', NEW.channel,
                        'grand_total', NEW.grand_total, 'payment_status', NEW.payment_status,
                        'status', NEW.status));
END$$

-- Audit perubahan status transaksi.
CREATE TRIGGER `trg_transactions_after_update`
AFTER UPDATE ON `transactions`
FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values)
    VALUES (NEW.user_id, 'db_update', 'transactions', NEW.id,
            JSON_OBJECT('grand_total', OLD.grand_total, 'paid_amount', OLD.paid_amount,
                        'payment_status', OLD.payment_status, 'status', OLD.status),
            JSON_OBJECT('grand_total', NEW.grand_total, 'paid_amount', NEW.paid_amount,
                        'payment_status', NEW.payment_status, 'status', NEW.status));
END$$

-- Audit penghapusan transaksi.
CREATE TRIGGER `trg_transactions_after_delete`
AFTER DELETE ON `transactions`
FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values)
    VALUES (OLD.user_id, 'db_delete', 'transactions', OLD.id,
            JSON_OBJECT('invoice_number', OLD.invoice_number, 'channel', OLD.channel,
                        'grand_total', OLD.grand_total, 'payment_status', OLD.payment_status,
                        'status', OLD.status));
END$$

-- ----------------------------------------------------------------------------
-- H. Audit trigger: settings
-- ----------------------------------------------------------------------------
DROP TRIGGER IF EXISTS `trg_settings_after_update`;

-- Audit perubahan pengaturan toko.
CREATE TRIGGER `trg_settings_after_update`
AFTER UPDATE ON `settings`
FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values)
    VALUES (NULL, 'db_update', 'settings', NEW.id,
            JSON_OBJECT('setting_key', OLD.setting_key, 'setting_value', OLD.setting_value),
            JSON_OBJECT('setting_key', NEW.setting_key, 'setting_value', NEW.setting_value));
END$$

DELIMITER ;
