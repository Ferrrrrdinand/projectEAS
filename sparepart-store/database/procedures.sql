-- ============================================================================
-- Sparepart Store Backend — Stored Procedures
-- Kompatibel MySQL 5.7+/8.0+ dan MariaDB 10.4+
-- Import SETELAH database/schema.sql
-- ============================================================================
-- Catatan: tidak memakai JSON_TABLE agar tetap jalan di MariaDB lama.
--
-- Penjelasan sintaks penting:
--   DELIMITER $$  -> mengganti pemisah perintah dari ";" menjadi "$$", karena isi
--                    procedure mengandung banyak titik koma. Dikembalikan ke ";"
--                    di akhir file dengan DELIMITER ;
--   CREATE PROCEDURE nama(IN parameter) -> mendefinisikan prosedur tersimpan;
--                    IN berarti parameter masukan.
--   DECLARE ... CONDITION / HANDLER -> penanganan error SQL di dalam prosedur.
--   SIGNAL SQLSTATE '45000' -> melempar error kustom; ditangkap PHP sebagai
--                    PDOException dengan kode 45000 (lihat api/index.php).
-- ============================================================================

SET NAMES utf8mb4;

DROP PROCEDURE IF EXISTS `sp_stock_adjust`;
DROP PROCEDURE IF EXISTS `sp_low_stock_report`;
DROP PROCEDURE IF EXISTS `sp_sales_summary`;
DROP PROCEDURE IF EXISTS `sp_top_products`;
DROP PROCEDURE IF EXISTS `sp_customer_history`;
DROP PROCEDURE IF EXISTS `sp_monthly_sales`;

DELIMITER $$

-- ----------------------------------------------------------------------------
-- 1. sp_stock_adjust
--    Mengubah stok produk secara atomik + mencatat stock_movements.
--    p_movement_type: in | out | adjustment | opname | return | purchase
--    p_qty_change   : positif = stok bertambah, negatif = stok berkurang
-- ----------------------------------------------------------------------------
CREATE PROCEDURE `sp_stock_adjust`(
    IN p_product_id     BIGINT UNSIGNED,
    IN p_movement_type  VARCHAR(20),
    IN p_qty_change     INT,
    IN p_notes          TEXT,
    IN p_user_id        BIGINT UNSIGNED,
    IN p_reference_type VARCHAR(50),
    IN p_reference_id   BIGINT UNSIGNED
)
BEGIN
    DECLARE v_stock_before INT DEFAULT NULL;
    DECLARE v_stock_after  INT DEFAULT NULL;
    DECLARE v_name         VARCHAR(200) DEFAULT NULL;
    DECLARE v_movement_id  BIGINT UNSIGNED DEFAULT NULL;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF p_product_id IS NULL OR p_product_id <= 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'product_id wajib valid';
    END IF;
    IF p_movement_type NOT IN ('in', 'out', 'adjustment', 'opname', 'return', 'purchase') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'movement_type tidak valid';
    END IF;
    IF p_qty_change IS NULL OR p_qty_change = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'qty_change tidak boleh 0';
    END IF;
    IF p_user_id IS NULL OR p_user_id <= 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'user_id pelaku wajib diisi';
    END IF;

    START TRANSACTION;

    SELECT stock, name INTO v_stock_before, v_name
    FROM products
    WHERE id = p_product_id
    FOR UPDATE;

    IF v_stock_before IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Produk tidak ditemukan';
    END IF;

    SET v_stock_after = v_stock_before + p_qty_change;

    IF v_stock_after < 0 THEN
        SET @msg = CONCAT('Stok ', v_name, ' tidak mencukupi (tersedia: ', v_stock_before, ')');
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = @msg;
    END IF;

    UPDATE products SET stock = v_stock_after WHERE id = p_product_id;

    INSERT INTO stock_movements
        (product_id, movement_type, qty_change, stock_before, stock_after,
         reference_type, reference_id, notes, created_by)
    VALUES
        (p_product_id, p_movement_type, p_qty_change, v_stock_before, v_stock_after,
         p_reference_type, p_reference_id, p_notes, p_user_id);

    SET v_movement_id = LAST_INSERT_ID();

    COMMIT;

    SELECT
        p.id AS product_id, p.sku, p.name, p.stock,
        v_stock_before AS stock_before,
        v_stock_after  AS stock_after,
        v_movement_id  AS movement_id
    FROM products p
    WHERE p.id = p_product_id;
END$$

-- ----------------------------------------------------------------------------
-- 2. sp_low_stock_report
--    Daftar produk yang stoknya sudah menyentuh batas minimum (perlu restock).
--    Daftar produk dengan stok <= minimum stok.
-- ----------------------------------------------------------------------------
CREATE PROCEDURE `sp_low_stock_report`(
    IN p_limit INT
)
BEGIN
    IF p_limit IS NULL OR p_limit <= 0 OR p_limit > 500 THEN
        SET p_limit = 50;
    END IF;

    SELECT
        p.id, p.sku, p.name, p.stock, p.min_stock, p.unit,
        (p.min_stock - p.stock) AS shortage,
        c.name AS category_name,
        b.name AS brand_name
    FROM products p
    JOIN categories c ON c.id = p.category_id
    JOIN brands b ON b.id = p.brand_id
    WHERE p.status = 'active' AND p.stock <= p.min_stock
    ORDER BY shortage DESC, p.stock ASC
    LIMIT p_limit;
END$$

-- ----------------------------------------------------------------------------
-- 3. sp_sales_summary
--    Ringkasan penjualan pada rentang tanggal (jumlah nota, omzet, laba).
--    Ringkasan penjualan, laba kotor, pembelian, pengeluaran, dan retur.
-- ----------------------------------------------------------------------------
CREATE PROCEDURE `sp_sales_summary`(
    IN p_date_from DATE,
    IN p_date_to   DATE
)
BEGIN
    SELECT
        COALESCE(s.total_transactions, 0) AS total_transactions,
        COALESCE(s.total_revenue, 0)      AS total_revenue,
        COALESCE(s.total_discount, 0)     AS total_discount,
        COALESCE(s.total_tax, 0)          AS total_tax,
        COALESCE(g.gross_profit, 0)       AS gross_profit,
        COALESCE(pu.total_purchases, 0)   AS total_purchases,
        COALESCE(ex.total_expenses, 0)    AS total_expenses,
        COALESCE(re.total_refunds, 0)     AS total_refunds,
        COALESCE(g.gross_profit, 0) - COALESCE(ex.total_expenses, 0) AS net_profit
    FROM
        (SELECT COUNT(*) AS total_transactions,
                SUM(grand_total) AS total_revenue,
                SUM(discount_amount) AS total_discount,
                SUM(tax_amount) AS total_tax
         FROM transactions
         WHERE status = 'completed'
           AND DATE(transaction_date) BETWEEN p_date_from AND p_date_to) s
    LEFT JOIN
        (SELECT SUM((td.unit_price - td.cost_price) * td.qty - td.discount_amount) AS gross_profit
         FROM transaction_details td
         JOIN transactions t ON t.id = td.transaction_id
         WHERE t.status = 'completed'
           AND DATE(t.transaction_date) BETWEEN p_date_from AND p_date_to) g ON 1 = 1
    LEFT JOIN
        (SELECT SUM(grand_total) AS total_purchases
         FROM purchases
         WHERE status = 'received'
           AND DATE(purchase_date) BETWEEN p_date_from AND p_date_to) pu ON 1 = 1
    LEFT JOIN
        (SELECT SUM(amount) AS total_expenses
         FROM expenses
         WHERE DATE(expense_date) BETWEEN p_date_from AND p_date_to) ex ON 1 = 1
    LEFT JOIN
        (SELECT SUM(refund_amount) AS total_refunds
         FROM transaction_returns
         WHERE DATE(return_date) BETWEEN p_date_from AND p_date_to) re ON 1 = 1;
END$$

-- ----------------------------------------------------------------------------
-- 4. sp_top_products
--    Produk terlaris beserta qty terjual dan omzetnya.
--    Produk terlaris berdasarkan qty dan omzet pada rentang tanggal.
-- ----------------------------------------------------------------------------
CREATE PROCEDURE `sp_top_products`(
    IN p_date_from DATE,
    IN p_date_to   DATE,
    IN p_limit     INT
)
BEGIN
    IF p_limit IS NULL OR p_limit <= 0 OR p_limit > 100 THEN
        SET p_limit = 10;
    END IF;

    SELECT
        td.product_id,
        td.sku_snapshot AS sku,
        td.product_name_snapshot AS name,
        SUM(td.qty) AS qty_sold,
        SUM(td.subtotal) AS revenue,
        SUM((td.unit_price - td.cost_price) * td.qty - td.discount_amount) AS gross_profit
    FROM transaction_details td
    JOIN transactions t ON t.id = td.transaction_id
    WHERE t.status = 'completed'
      AND DATE(t.transaction_date) BETWEEN p_date_from AND p_date_to
    GROUP BY td.product_id, td.sku_snapshot, td.product_name_snapshot
    ORDER BY qty_sold DESC, revenue DESC
    LIMIT p_limit;
END$$

-- ----------------------------------------------------------------------------
-- 5. sp_customer_history
--    Riwayat transaksi satu pelanggan.
--    Riwayat transaksi seorang pelanggan.
-- ----------------------------------------------------------------------------
CREATE PROCEDURE `sp_customer_history`(
    IN p_customer_id BIGINT UNSIGNED
)
BEGIN
    SELECT
        t.id, t.invoice_number, t.transaction_date, t.grand_total,
        t.payment_status, t.status, t.channel,
        u.name AS cashier_name,
        (SELECT COUNT(*) FROM transaction_details td WHERE td.transaction_id = t.id) AS item_count
    FROM transactions t
    JOIN users u ON u.id = t.user_id
    WHERE t.customer_id = p_customer_id
    ORDER BY t.transaction_date DESC;
END$$

-- ----------------------------------------------------------------------------
-- 6. sp_monthly_sales
--    Rekap omzet per bulan dalam satu tahun.
--    Rekap omzet & jumlah transaksi per bulan pada satu tahun.
-- ----------------------------------------------------------------------------
CREATE PROCEDURE `sp_monthly_sales`(
    IN p_year INT
)
BEGIN
    IF p_year IS NULL OR p_year < 2000 OR p_year > 2100 THEN
        SET p_year = YEAR(CURDATE());
    END IF;

    SELECT
        MONTH(t.transaction_date) AS month_no,
        DATE_FORMAT(t.transaction_date, '%Y-%m') AS period,
        COUNT(*) AS total_transactions,
        SUM(t.grand_total) AS total_revenue,
        SUM(t.discount_amount) AS total_discount,
        SUM(t.tax_amount) AS total_tax
    FROM transactions t
    WHERE t.status = 'completed' AND YEAR(t.transaction_date) = p_year
    GROUP BY MONTH(t.transaction_date), DATE_FORMAT(t.transaction_date, '%Y-%m')
    ORDER BY month_no ASC;
END$$

DELIMITER ;
