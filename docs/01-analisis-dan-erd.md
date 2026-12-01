# Tahap 1 — Analisis Kebutuhan, Arsitektur, & Finalisasi ERD
**Proyek:** Sparepart Store Management System (POS Kasir Sparepart Komputer)  
**Stack:** PHP 8.x Native (PDO), MySQL / MariaDB (InnoDB), Telegram Bot API (HTTPS Webhook), Bootstrap 5, Chart.js  
**Target Lingkungan:** Shared Hosting PHP + Apache + phpMyAdmin

---

## 1. Analisis Kebutuhan & Arsitektur Sistem

### 1.1 Alur Arsitektur
Sistem berjalan dengan satu sumber kebenaran (*Single Source of Truth*) pada database MySQL yang diakses oleh dua antarmuka utama:

1. **Antarmuka Kasir (Telegram Bot via HTTPS Webhook)**  
   `Telegram User` → `Telegram Bot API` → `HTTPS Webhook (bot/webhook.php)` → `PHP Business Logic (modules/)` → `MySQL (PDO + Transaction)`
   - Validasi `X-Telegram-Bot-Api-Secret-Token` pada header webhook.
   - Validasi idempotensi `update_id` di tabel `bot_logs` untuk mencegah transaksi ganda akibat webhook retry.
   - Validasi `telegram_user_id` & `role` di tabel `users` sebelum menjalankan perintah apa pun.
   - State keranjang & langkah transaksi disimpan di database (`bot_sessions`) karena webhook PHP bersifat *stateless* di shared hosting.

2. **Antarmuka Administrasi & Monitoring (Web Dashboard)**  
   `Browser (Owner/Admin/Kasir/Gudang)` → `Apache + .htaccess` → `PHP Controller & View (admin/, modules/)` → `MySQL (PDO)`
   - Role-Based Access Control (RBAC): `owner`, `admin`, `kasir`, `gudang`.
   - Proteksi CSRF token, XSS escaping (`htmlspecialchars`), `password_hash()` / `password_verify()`, dan session hardening.

---

## 2. Struktur Folder Proyek

```text
sparepart-store/
├── .htaccess                  # Proteksi direktori sensitif & routing dasar
├── index.php                  # Entry point web (redirect ke login / dashboard)
├── config/
│   ├── app.php                # Konfigurasi umum aplikasi & timezone
│   ├── database.php           # Kredensial & koneksi PDO (tidak boleh diakses publik)
│   └── telegram.php           # Konfigurasi Bot Token & Webhook Secret Token
├── core/
│   ├── Auth.php               # Autentikasi, session, & RBAC
│   ├── Csrf.php               # Generator & validator CSRF token
│   ├── Database.php           # Singleton wrapper PDO + helper transaksi
│   ├── Helper.php             # Format rupiah, sanitasi, generator nomor dokumen
│   └── Logger.php             # Pencatatan audit_logs & error log
├── bot/
│   ├── webhook.php            # Endpoint HTTPS webhook Telegram
│   ├── TelegramApi.php        # Client cURL ke Telegram Bot API
│   └── BotHandler.php         # Router perintah (/start, /menu, /jual, /produk, /stok, /laporan, /batal)
├── modules/                   # Logika bisnis bersama (dipakai Web & Bot)
│   ├── ProductService.php
│   ├── CategoryBrandService.php
│   ├── PosService.php
│   ├── InventoryService.php
│   ├── PurchaseService.php
│   ├── CustomerService.php
│   ├── PaymentService.php
│   ├── ReturnService.php
│   ├── ExpenseService.php
│   └── ReportService.php
├── admin/                     # Halaman Web Dashboard (Bootstrap 5 Dark Mode)
│   ├── login.php
│   ├── logout.php
│   ├── dashboard.php
│   ├── products.php
│   ├── categories.php
│   ├── brands.php
│   ├── suppliers.php
│   ├── customers.php
│   ├── transactions.php
│   ├── purchases.php
│   ├── inventory.php
│   ├── stock_opname.php
│   ├── returns.php
│   ├── payments.php
│   ├── expenses.php
│   ├── reports.php
│   ├── users.php
│   ├── settings.php
│   └── partials/              # Header, sidebar, topbar, footer
├── assets/
│   ├── css/
│   ├── js/
│   └── img/
├── uploads/
│   ├── products/
│   └── receipts/
├── database/
│   ├── schema.sql             # DDL lengkap 20+1 tabel InnoDB
│   └── seed.sql               # Data awal kategori sparepart & pengaturan dasar
├── logs/
│   └── app.log
└── docs/
    └── 01-analisis-dan-erd.md
```

---

## 3. Matriks Hak Akses (RBAC)

| Modul / Akses | Owner | Admin | Kasir | Gudang |
| :--- | :---: | :---: | :---: | :---: |
| Dashboard & Ringkasan Omzet | ✅ | ✅ | Terbatas | Terbatas |
| POS / Transaksi Penjualan (Web & Bot) | ✅ | ✅ | ✅ | ❌ |
| Produk, Kategori, Brand | ✅ | ✅ | Baca | ✅ (Stok/Info) |
| Inventaris & Stok Opname | ✅ | ✅ | ❌ | ✅ |
| Supplier & Pembelian (Purchase) | ✅ | ✅ | ❌ | ✅ (Penerimaan) |
| Pelanggan & Pembayaran | ✅ | ✅ | ✅ | ❌ |
| Retur Barang | ✅ | ✅ | ✅ | ✅ (Cek Kondisi) |
| Pengeluaran (Expenses) | ✅ | ✅ | ❌ | ❌ |
| Laporan Keuangan & Laba Kotor | ✅ | ✅ | ❌ | ❌ |
| Manajemen Pengguna & Pengaturan | ✅ | Terbatas | ❌ | ❌ |

---

## 4. Diagram ERD (Entity-Relationship Diagram)

```mermaid
erDiagram
    users ||--o{ transactions : "melayani"
    users ||--o{ cash_sessions : "membuka"
    users ||--o{ purchases : "membuat"
    users ||--o{ stock_movements : "mencatat"
    users ||--o{ stock_opnames : "melakukan"
    users ||--o{ transaction_returns : "memproses"
    users ||--o{ expenses : "mencatat"
    users ||--o{ audit_logs : "terekam"
    users ||--o{ bot_logs : "mengakses"

    categories ||--o{ products : "mengelompokkan"
    brands ||--o{ products : "memiliki"

    customers ||--o{ transactions : "melakukan"
    cash_sessions ||--o{ transactions : "menaungi"

    transactions ||--|{ transaction_details : "berisi"
    transactions ||--|{ payments : "dibayar_dengan"
    transactions ||--o{ transaction_returns : "diretur"

    products ||--o{ transaction_details : "terjual_pada"
    products ||--o{ purchase_details : "dibeli_pada"
    products ||--o{ stock_movements : "riwayat_stok"
    products ||--o{ stock_opname_details : "diopname"
    products ||--o{ transaction_returns : "diretur"

    suppliers ||--o{ purchases : "memasok"
    purchases ||--|{ purchase_details : "berisi"
    stock_opnames ||--|{ stock_opname_details : "berisi"
```

---

## 5. Spesifikasi Tabel Database (MySQL InnoDB)

> **Catatan Standar:**
> - Engine: `InnoDB`, Charset: `utf8mb4`, Collation: `utf8mb4_unicode_ci`.
> - Nilai uang menggunakan `DECIMAL(15,2)`.
> - Waktu transaksi menggunakan `DATETIME`.
> - Foreign Key pada data histori transaksi menggunakan `ON DELETE RESTRICT` agar histori tidak rusak saat produk/pelanggan dinonaktifkan.

### 1. `users`
Menyimpan data pengguna dashboard dan akun kasir Telegram.
| Kolom | Tipe Data | Constraint / Index | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `PK, AUTO_INCREMENT` | ID unik pengguna |
| `name` | `VARCHAR(120)` | `NOT NULL` | Nama lengkap |
| `username` | `VARCHAR(60)` | `NOT NULL, UNIQUE` | Username login web |
| `email` | `VARCHAR(120)` | `NULL, UNIQUE` | Email pengguna |
| `password_hash` | `VARCHAR(255)` | `NOT NULL` | Hash `password_hash()` |
| `role` | `ENUM('owner','admin','kasir','gudang')` | `NOT NULL, INDEX` | Hak akses |
| `telegram_user_id` | `BIGINT` | `NULL, UNIQUE` | ID Telegram untuk validasi bot |
| `telegram_username` | `VARCHAR(100)` | `NULL` | Username Telegram (opsional) |
| `is_active` | `TINYINT(1)` | `NOT NULL DEFAULT 1` | Status aktif |
| `last_login_at` | `DATETIME` | `NULL` | Waktu login terakhir |
| `created_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` | |
| `updated_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | |

### 2. `categories`
Kategori sparepart komputer.
| Kolom | Tipe Data | Constraint / Index | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `INT UNSIGNED` | `PK, AUTO_INCREMENT` | |
| `name` | `VARCHAR(100)` | `NOT NULL, UNIQUE` | Contoh: Processor, RAM, SSD |
| `slug` | `VARCHAR(120)` | `NOT NULL, UNIQUE` | |
| `description` | `TEXT` | `NULL` | |
| `is_active` | `TINYINT(1)` | `NOT NULL DEFAULT 1` | |
| `created_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` | |
| `updated_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | |

### 3. `brands`
Merek/brand sparepart komputer.
| Kolom | Tipe Data | Constraint / Index | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `INT UNSIGNED` | `PK, AUTO_INCREMENT` | |
| `name` | `VARCHAR(100)` | `NOT NULL, UNIQUE` | Contoh: Intel, AMD, ASUS, Kingston |
| `slug` | `VARCHAR(120)` | `NOT NULL, UNIQUE` | |
| `description` | `TEXT` | `NULL` | |
| `is_active` | `TINYINT(1)` | `NOT NULL DEFAULT 1` | |
| `created_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` | |
| `updated_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | |

### 4. `products`
Master data produk sparepart.
| Kolom | Tipe Data | Constraint / Index | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `PK, AUTO_INCREMENT` | |
| `sku` | `VARCHAR(64)` | `NOT NULL, UNIQUE` | Kode SKU unik |
| `barcode` | `VARCHAR(64)` | `NULL, UNIQUE` | Barcode produk |
| `name` | `VARCHAR(200)` | `NOT NULL, INDEX` | Nama produk |
| `category_id` | `INT UNSIGNED` | `NOT NULL, FK -> categories(id) ON DELETE RESTRICT` | |
| `brand_id` | `INT UNSIGNED` | `NOT NULL, FK -> brands(id) ON DELETE RESTRICT` | |
| `cost_price` | `DECIMAL(15,2)` | `NOT NULL DEFAULT 0.00` | Harga modal |
| `sell_price` | `DECIMAL(15,2)` | `NOT NULL DEFAULT 0.00` | Harga jual |
| `stock` | `INT` | `NOT NULL DEFAULT 0` | Stok saat ini (dijaga >= 0) |
| `min_stock` | `INT` | `NOT NULL DEFAULT 5` | Batas peringatan stok minimum |
| `unit` | `VARCHAR(30)` | `NOT NULL DEFAULT 'pcs'` | Satuan |
| `description` | `TEXT` | `NULL` | Spesifikasi/deskripsi |
| `image_path` | `VARCHAR(255)` | `NULL` | Path gambar relatif |
| `status` | `ENUM('active','inactive')` | `NOT NULL DEFAULT 'active', INDEX` | Nonaktifkan tanpa hapus histori |
| `created_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` | |
| `updated_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | |

### 5. `suppliers`
Data pemasok barang.
| Kolom | Tipe Data | Constraint / Index | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `PK, AUTO_INCREMENT` | |
| `name` | `VARCHAR(150)` | `NOT NULL, INDEX` | Nama supplier/distributor |
| `contact_person` | `VARCHAR(120)` | `NULL` | Nama PIC |
| `phone` | `VARCHAR(30)` | `NULL` | |
| `email` | `VARCHAR(120)` | `NULL` | |
| `address` | `TEXT` | `NULL` | |
| `notes` | `TEXT` | `NULL` | |
| `is_active` | `TINYINT(1)` | `NOT NULL DEFAULT 1` | |
| `created_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` | |
| `updated_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | |

### 6. `customers`
Data pelanggan toko.
| Kolom | Tipe Data | Constraint / Index | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `PK, AUTO_INCREMENT` | |
| `name` | `VARCHAR(150)` | `NOT NULL, INDEX` | Nama pelanggan |
| `phone` | `VARCHAR(30)` | `NULL, INDEX` | Nomor telepon |
| `email` | `VARCHAR(120)` | `NULL` | |
| `address` | `TEXT` | `NULL` | |
| `notes` | `TEXT` | `NULL` | |
| `created_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` | |
| `updated_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | |

### 7. `cash_sessions`
Sesi buka/tutup laci kasir (*shift*).
| Kolom | Tipe Data | Constraint / Index | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `PK, AUTO_INCREMENT` | |
| `user_id` | `BIGINT UNSIGNED` | `NOT NULL, FK -> users(id) ON DELETE RESTRICT` | Kasir yang bertugas |
| `opening_balance` | `DECIMAL(15,2)` | `NOT NULL DEFAULT 0.00` | Modal awal kasir |
| `closing_balance` | `DECIMAL(15,2)` | `NULL` | Kas aktual saat tutup |
| `expected_balance` | `DECIMAL(15,2)` | `NULL` | Kas tercatat sistem |
| `difference` | `DECIMAL(15,2)` | `NULL` | Selisih kas |
| `status` | `ENUM('open','closed')` | `NOT NULL DEFAULT 'open', INDEX` | |
| `opened_at` | `DATETIME` | `NOT NULL` | |
| `closed_at` | `DATETIME` | `NULL` | |
| `notes` | `TEXT` | `NULL` | |

### 8. `transactions`
Header transaksi penjualan (POS Web & Telegram Bot).
| Kolom | Tipe Data | Constraint / Index | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `PK, AUTO_INCREMENT` | |
| `invoice_number` | `VARCHAR(50)` | `NOT NULL, UNIQUE` | Nomor struk unik (mis. `INV-20261201-0001`) |
| `customer_id` | `BIGINT UNSIGNED` | `NULL, FK -> customers(id) ON DELETE RESTRICT` | NULL untuk walk-in customer |
| `user_id` | `BIGINT UNSIGNED` | `NOT NULL, FK -> users(id) ON DELETE RESTRICT` | Kasir pembuat transaksi |
| `cash_session_id` | `BIGINT UNSIGNED` | `NULL, FK -> cash_sessions(id) ON DELETE RESTRICT` | |
| `channel` | `ENUM('pos_web','telegram_bot')` | `NOT NULL DEFAULT 'pos_web', INDEX` | Sumber transaksi |
| `subtotal` | `DECIMAL(15,2)` | `NOT NULL DEFAULT 0.00` | |
| `discount_amount` | `DECIMAL(15,2)` | `NOT NULL DEFAULT 0.00` | Nominal diskon |
| `tax_amount` | `DECIMAL(15,2)` | `NOT NULL DEFAULT 0.00` | Pajak (jika diaktifkan) |
| `grand_total` | `DECIMAL(15,2)` | `NOT NULL DEFAULT 0.00` | Total akhir |
| `paid_amount` | `DECIMAL(15,2)` | `NOT NULL DEFAULT 0.00` | Total dibayarkan |
| `change_amount` | `DECIMAL(15,2)` | `NOT NULL DEFAULT 0.00` | Kembalian |
| `payment_status` | `ENUM('paid','partial','unpaid','refunded')` | `NOT NULL DEFAULT 'paid', INDEX` | |
| `status` | `ENUM('completed','cancelled','returned')` | `NOT NULL DEFAULT 'completed', INDEX` | |
| `notes` | `TEXT` | `NULL` | |
| `transaction_date` | `DATETIME` | `NOT NULL, INDEX` | Waktu transaksi |
| `created_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` | |
| `updated_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | |

### 9. `transaction_details`
Detail item per transaksi penjualan.
| Kolom | Tipe Data | Constraint / Index | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `PK, AUTO_INCREMENT` | |
| `transaction_id` | `BIGINT UNSIGNED` | `NOT NULL, FK -> transactions(id) ON DELETE CASCADE` | |
| `product_id` | `BIGINT UNSIGNED` | `NOT NULL, FK -> products(id) ON DELETE RESTRICT` | |
| `product_name_snapshot` | `VARCHAR(200)` | `NOT NULL` | Nama produk saat transaksi |
| `sku_snapshot` | `VARCHAR(64)` | `NOT NULL` | SKU saat transaksi |
| `qty` | `INT` | `NOT NULL` | Jumlah beli |
| `cost_price` | `DECIMAL(15,2)` | `NOT NULL` | Harga modal saat jual (untuk hitung laba kotor) |
| `unit_price` | `DECIMAL(15,2)` | `NOT NULL` | Harga jual satuan saat transaksi |
| `discount_amount` | `DECIMAL(15,2)` | `NOT NULL DEFAULT 0.00` | Diskon item |
| `subtotal` | `DECIMAL(15,2)` | `NOT NULL` | `(unit_price * qty) - discount_amount` |

### 10. `payments`
Catatan pembayaran per transaksi (mendukung pembayaran tunggal maupun campuran/*split payment*).
| Kolom | Tipe Data | Constraint / Index | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `PK, AUTO_INCREMENT` | |
| `transaction_id` | `BIGINT UNSIGNED` | `NOT NULL, FK -> transactions(id) ON DELETE RESTRICT` | |
| `payment_method` | `ENUM('cash','bank_transfer','qris','debit_credit')` | `NOT NULL, INDEX` | |
| `amount` | `DECIMAL(15,2)` | `NOT NULL` | Nominal pembayaran metode ini |
| `reference_number` | `VARCHAR(100)` | `NULL` | Nomor referensi transfer/QRIS/EDC |
| `status` | `ENUM('success','pending','failed','refunded')` | `NOT NULL DEFAULT 'success'` | |
| `paid_at` | `DATETIME` | `NOT NULL, INDEX` | |
| `notes` | `TEXT` | `NULL` | |
| `created_by` | `BIGINT UNSIGNED` | `NOT NULL, FK -> users(id) ON DELETE RESTRICT` | |

### 11. `stock_movements`
Log audit setiap pergerakan stok barang.
| Kolom | Tipe Data | Constraint / Index | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `PK, AUTO_INCREMENT` | |
| `product_id` | `BIGINT UNSIGNED` | `NOT NULL, FK -> products(id) ON DELETE RESTRICT` | |
| `movement_type` | `ENUM('in','out','adjustment','opname','return','purchase')` | `NOT NULL, INDEX` | Jenis pergerakan |
| `qty_change` | `INT` | `NOT NULL` | Positif (+) atau negatif (-) |
| `stock_before` | `INT` | `NOT NULL` | Stok sebelum perubahan |
| `stock_after` | `INT` | `NOT NULL` | Stok sesudah perubahan |
| `reference_type` | `VARCHAR(50)` | `NULL` | `transaction`, `purchase`, `opname`, `return`, `manual` |
| `reference_id` | `BIGINT UNSIGNED` | `NULL` | ID dokumen referensi |
| `notes` | `TEXT` | `NULL` | |
| `created_by` | `BIGINT UNSIGNED` | `NOT NULL, FK -> users(id) ON DELETE RESTRICT` | |
| `created_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX` | |

### 12. `purchases`
Header transaksi pembelian ke supplier.
| Kolom | Tipe Data | Constraint / Index | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `PK, AUTO_INCREMENT` | |
| `purchase_number` | `VARCHAR(50)` | `NOT NULL, UNIQUE` | Nomor PO/pembelian |
| `supplier_id` | `BIGINT UNSIGNED` | `NOT NULL, FK -> suppliers(id) ON DELETE RESTRICT` | |
| `user_id` | `BIGINT UNSIGNED` | `NOT NULL, FK -> users(id) ON DELETE RESTRICT` | |
| `purchase_date` | `DATETIME` | `NOT NULL, INDEX` | |
| `received_date` | `DATETIME` | `NULL` | Tanggal barang diterima |
| `status` | `ENUM('draft','ordered','received','cancelled')` | `NOT NULL DEFAULT 'ordered', INDEX` | Stok bertambah saat `received` |
| `subtotal` | `DECIMAL(15,2)` | `NOT NULL DEFAULT 0.00` | |
| `discount_amount` | `DECIMAL(15,2)` | `NOT NULL DEFAULT 0.00` | |
| `tax_amount` | `DECIMAL(15,2)` | `NOT NULL DEFAULT 0.00` | |
| `grand_total` | `DECIMAL(15,2)` | `NOT NULL DEFAULT 0.00` | |
| `payment_status` | `ENUM('paid','partial','unpaid')` | `NOT NULL DEFAULT 'unpaid'` | |
| `notes` | `TEXT` | `NULL` | |
| `created_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` | |
| `updated_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | |

### 13. `purchase_details`
Detail item pembelian ke supplier.
| Kolom | Tipe Data | Constraint / Index | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `PK, AUTO_INCREMENT` | |
| `purchase_id` | `BIGINT UNSIGNED` | `NOT NULL, FK -> purchases(id) ON DELETE CASCADE` | |
| `product_id` | `BIGINT UNSIGNED` | `NOT NULL, FK -> products(id) ON DELETE RESTRICT` | |
| `qty` | `INT` | `NOT NULL` | Jumlah dipesan |
| `received_qty` | `INT` | `NOT NULL DEFAULT 0` | Jumlah diterima |
| `unit_cost` | `DECIMAL(15,2)` | `NOT NULL` | Harga beli satuan |
| `subtotal` | `DECIMAL(15,2)` | `NOT NULL` | |

### 14. `stock_opnames`
Header sesi stok opname.
| Kolom | Tipe Data | Constraint / Index | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `PK, AUTO_INCREMENT` | |
| `opname_number` | `VARCHAR(50)` | `NOT NULL, UNIQUE` | Nomor dokumen opname |
| `user_id` | `BIGINT UNSIGNED` | `NOT NULL, FK -> users(id) ON DELETE RESTRICT` | Petugas opname |
| `opname_date` | `DATETIME` | `NOT NULL, INDEX` | |
| `status` | `ENUM('draft','completed','cancelled')` | `NOT NULL DEFAULT 'draft'` | |
| `notes` | `TEXT` | `NULL` | |
| `created_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` | |
| `updated_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | |

### 15. `stock_opname_details`
Detail selisih stok sistem vs fisik saat opname.
| Kolom | Tipe Data | Constraint / Index | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `PK, AUTO_INCREMENT` | |
| `stock_opname_id` | `BIGINT UNSIGNED` | `NOT NULL, FK -> stock_opnames(id) ON DELETE CASCADE` | |
| `product_id` | `BIGINT UNSIGNED` | `NOT NULL, FK -> products(id) ON DELETE RESTRICT` | |
| `system_stock` | `INT` | `NOT NULL` | Stok menurut sistem |
| `physical_stock` | `INT` | `NOT NULL` | Stok hasil hitung fisik |
| `difference` | `INT` | `NOT NULL` | `physical_stock - system_stock` |
| `notes` | `TEXT` | `NULL` | |

### 16. `transaction_returns`
Data retur penjualan & pengembalian dana.
| Kolom | Tipe Data | Constraint / Index | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `PK, AUTO_INCREMENT` | |
| `return_number` | `VARCHAR(50)` | `NOT NULL, UNIQUE` | Nomor retur |
| `transaction_id` | `BIGINT UNSIGNED` | `NOT NULL, FK -> transactions(id) ON DELETE RESTRICT` | Transaksi asal |
| `transaction_detail_id` | `BIGINT UNSIGNED` | `NOT NULL, FK -> transaction_details(id) ON DELETE RESTRICT` | Item asal |
| `product_id` | `BIGINT UNSIGNED` | `NOT NULL, FK -> products(id) ON DELETE RESTRICT` | |
| `user_id` | `BIGINT UNSIGNED` | `NOT NULL, FK -> users(id) ON DELETE RESTRICT` | |
| `qty_returned` | `INT` | `NOT NULL` | Jumlah diretur |
| `item_condition` | `ENUM('good','damaged','defective')` | `NOT NULL` | Kondisi barang retur |
| `restock` | `TINYINT(1)` | `NOT NULL DEFAULT 1` | 1 = masuk stok lagi, 0 = tidak |
| `refund_amount` | `DECIMAL(15,2)` | `NOT NULL` | Dana dikembalikan |
| `refund_method` | `ENUM('cash','bank_transfer','qris','store_credit')` | `NOT NULL DEFAULT 'cash'` | |
| `reason` | `TEXT` | `NOT NULL` | Alasan retur |
| `return_date` | `DATETIME` | `NOT NULL, INDEX` | |
| `created_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` | |

### 17. `expenses`
Pencatatan pengeluaran operasional toko.
| Kolom | Tipe Data | Constraint / Index | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `PK, AUTO_INCREMENT` | |
| `expense_number` | `VARCHAR(50)` | `NOT NULL, UNIQUE` | Nomor bukti pengeluaran |
| `category` | `VARCHAR(100)` | `NOT NULL, INDEX` | Listrik, Gaji, Sewa, Packing, dll |
| `description` | `TEXT` | `NOT NULL` | |
| `amount` | `DECIMAL(15,2)` | `NOT NULL` | Nominal pengeluaran |
| `expense_date` | `DATETIME` | `NOT NULL, INDEX` | |
| `payment_method` | `ENUM('cash','bank_transfer','qris','debit_credit')` | `NOT NULL DEFAULT 'cash'` | |
| `receipt_path` | `VARCHAR(255)` | `NULL` | Bukti foto/nota |
| `user_id` | `BIGINT UNSIGNED` | `NOT NULL, FK -> users(id) ON DELETE RESTRICT` | |
| `created_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` | |
| `updated_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | |

### 18. `bot_logs`
Log aktivitas webhook Telegram & pencegah duplikasi `update_id`.
| Kolom | Tipe Data | Constraint / Index | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `PK, AUTO_INCREMENT` | |
| `update_id` | `BIGINT` | `NOT NULL, UNIQUE` | Mencegah proses ganda webhook retry |
| `telegram_user_id` | `BIGINT` | `NOT NULL, INDEX` | |
| `user_id` | `BIGINT UNSIGNED` | `NULL, FK -> users(id) ON DELETE SET NULL` | |
| `command` | `VARCHAR(100)` | `NULL` | Perintah/callback |
| `message_text` | `TEXT` | `NULL` | |
| `payload_json` | `LONGTEXT` | `NULL` | Raw JSON payload |
| `response_status` | `VARCHAR(50)` | `NOT NULL DEFAULT 'ok'` | |
| `created_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX` | |

### 19. `settings`
Pengaturan sistem (nama toko, pajak, prefix nomor struk, dll).
| Kolom | Tipe Data | Constraint / Index | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `INT UNSIGNED` | `PK, AUTO_INCREMENT` | |
| `setting_key` | `VARCHAR(100)` | `NOT NULL, UNIQUE` | Kunci pengaturan |
| `setting_value` | `TEXT` | `NULL` | Nilai pengaturan |
| `setting_group` | `VARCHAR(50)` | `NOT NULL DEFAULT 'general'` | Kelompok (`store`, `tax`, `pos`, `telegram`) |
| `updated_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | |

### 20. `audit_logs`
Jejak audit aktivitas penting di sistem.
| Kolom | Tipe Data | Constraint / Index | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `PK, AUTO_INCREMENT` | |
| `user_id` | `BIGINT UNSIGNED` | `NULL, FK -> users(id) ON DELETE SET NULL` | |
| `action` | `VARCHAR(100)` | `NOT NULL, INDEX` | Contoh: `login`, `create_transaction`, `update_stock` |
| `table_name` | `VARCHAR(100)` | `NULL, INDEX` | |
| `record_id` | `BIGINT UNSIGNED` | `NULL` | |
| `old_values` | `LONGTEXT` | `NULL` | JSON nilai lama |
| `new_values` | `LONGTEXT` | `NULL` | JSON nilai baru |
| `ip_address` | `VARCHAR(45)` | `NULL` | |
| `user_agent` | `VARCHAR(255)` | `NULL` | |
| `created_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX` | |

### 21. `bot_sessions` *(Usulan Tambahan untuk State Kasir Telegram)*
Karena PHP Webhook di shared hosting bersifat *stateless*, tabel ini menyimpan keranjang sementara dan langkah transaksi kasir Telegram sebelum transaksi dikonfirmasi ke `transactions`.
| Kolom | Tipe Data | Constraint / Index | Keterangan |
| :--- | :--- | :--- | :--- |
| `telegram_user_id` | `BIGINT` | `PK` | ID Telegram kasir |
| `user_id` | `BIGINT UNSIGNED` | `NULL, FK -> users(id) ON DELETE CASCADE` | |
| `current_step` | `VARCHAR(50)` | `NOT NULL DEFAULT 'idle'` | `idle`, `search_product`, `input_qty`, `select_payment`, `confirm` |
| `cart_json` | `LONGTEXT` | `NULL` | Daftar item di keranjang sementara |
| `temp_data_json` | `LONGTEXT` | `NULL` | Data sementara (produk terpilih, diskon, metode bayar) |
| `updated_at` | `DATETIME` | `NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | |
