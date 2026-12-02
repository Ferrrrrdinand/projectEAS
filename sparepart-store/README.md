# Sparepart Store Backend — REST API & Telegram Bot

Backend **saja** (tanpa tampilan/frontend) untuk toko sparepart komputer, dikendalikan lewat REST API dan bot Telegram. Aplikasi ini menyediakan:

- **REST API CRUD** untuk seluruh data master dan transaksi.
- **Telegram Bot webhook** (`@PROJECT_EAS_BOT`) untuk bertanya stok, membuat penjualan, dan melihat laporan langsung dari chat.
- **6 stored procedure** dan **21 trigger** database MySQL/MariaDB.
- Autentikasi API key, audit log otomatis, dan keamanan dasar Apache.

Semua konfigurasi rahasia berada di file `.env` (tidak di-commit ke Git).

---

## Daftar Isi

1. [Fitur](#fitur)
2. [Arsitektur & Struktur Folder](#arsitektur--struktur-folder)
3. [Kebutuhan Server](#kebutuhan-server)
4. [Instalasi Lokal](#instalasi-lokal)
5. [Deploy ke cPanel](#deploy-ke-cpanel)
6. [Konfigurasi `.env`](#konfigurasi-env)
7. [Registrasi Owner Pertama](#registrasi-owner-pertama)
8. [Autentikasi REST API](#autentikasi-rest-api)
9. [Dokumentasi Endpoint](#dokumentasi-endpoint)
10. [Contoh Pemakaian (cURL)](#contoh-pemakaian-curl)
11. [Stored Procedure](#stored-procedure)
12. [Trigger Database](#trigger-database)
13. [Perintah Telegram Bot](#perintah-telegram-bot)
14. [Alur Bisnis Penting](#alur-bisnis-penting)
15. [Pengujian yang Sudah Dilakukan](#pengujian-yang-sudah-dilakukan)
16. [Keamanan](#keamanan)
17. [Troubleshooting](#troubleshooting)
18. [Lisensi](#lisensi)

---

## Fitur

| Area | Kemampuan |
|---|---|
| Master produk | CRUD produk, kategori, brand, supplier, pelanggan, user |
| Inventori | Stok awal, penyesuaian stok, stok opname, riwayat pergerakan stok |
| Penjualan | Transaksi multi-item, multi-metode pembayaran, diskon, struk teks |
| Pembelian | Purchase order, penerimaan barang (stok & harga modal otomatis) |
| Retur | Retur sebagian per item, opsi restock, refund |
| Keuangan | Pengeluaran operasional, ringkasan laba kotor/bersih |
| Laporan | Ringkasan, harian, produk terlaris, stok minim, bulanan, performa kasir, riwayat pelanggan |
| Audit | Audit log aplikasi + audit log otomatis dari trigger database |
| Bot | Webhook aman (secret token), anti-duplikasi `update_id`, state percakapan |

---

## Arsitektur & Struktur Folder

```text
sparepart-store/
├── .env                  # KONFIGURASI RAHASIA (tidak di-commit)
├── .env.example          # Contoh konfigurasi
├── .htaccess             # Proteksi folder/file sensitif
├── index.php             # Info service (JSON), bukan UI
├── LICENSE               # MIT
├── api/
│   ├── .htaccess         # Front controller /api/*
│   └── index.php         # Router + seluruh endpoint REST
├── bot/
│   ├── webhook.php       # Endpoint webhook Telegram
│   ├── BotHandler.php    # Logika percakapan bot
│   └── TelegramApi.php   # Wrapper Bot API
├── config/
│   ├── app.php           # Baca APP_* dari .env
│   ├── database.php      # Baca DB_* dari .env
│   └── telegram.php      # Baca TELEGRAM_* dari .env
├── core/
│   ├── Env.php           # Loader .env
│   ├── bootstrap.php     # Bootstrap + autoload modules
│   ├── Database.php      # PDO singleton
│   ├── ApiAuth.php       # Validasi API key
│   ├── Auth.php          # Konteks aktor untuk audit
│   ├── Helper.php        # Rupiah, nomor dokumen, setting
│   └── Logger.php        # Audit & error log
├── database/
│   ├── schema.sql        # 21 tabel InnoDB
│   ├── seed.sql          # 13 kategori, 16 brand, settings awal
│   ├── procedures.sql    # 6 stored procedure
│   └── triggers.sql      # 21 trigger (validasi + audit)
├── modules/              # Service layer (logika bisnis)
├── scripts/
│   ├── set_webhook.php   # Daftarkan webhook Telegram (CLI)
│   ├── create_user.php   # Buat/tautkan user lewat CLI
│   └── seed_demo.php     # Isi data demo lewat REST API
├── logs/                 # app.log (runtime, tidak di-commit)
└── uploads/              # Folder upload (dilindungi .htaccess)
```

Tidak ada folder `admin/` atau `assets/`; seluruh akses data lewat API dan bot.

---

## Kebutuhan Server

- PHP **8.1+** dengan ekstensi: `pdo_mysql`, `curl`, `mbstring`, `json`, `openssl`.
- MySQL **5.7+** / **8.0+** atau MariaDB **10.4+** (InnoDB).
- Apache dengan `mod_rewrite` (standar shared hosting cPanel).
- HTTPS aktif untuk domain (wajib untuk webhook Telegram).
- Akun Telegram + bot dari [@BotFather](https://t.me/BotFather).

---

## Instalasi Lokal

```bash
# 1. Masuk folder proyek
cd sparepart-store

# 2. Salin konfigurasi
cp .env.example .env
# lalu edit .env (database, API_KEY, token bot, dll.)

# 3. Buat database
mysql -u root -p -e "CREATE DATABASE sparepart_store CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 4. Import BERURUTAN
mysql -u root -p sparepart_store < database/schema.sql
mysql -u root -p sparepart_store < database/seed.sql
mysql -u root -p sparepart_store < database/procedures.sql
mysql -u root -p sparepart_store < database/triggers.sql

# 5. Buat owner (pilih salah satu)
php scripts/create_user.php --name="Owner" --username=owner --password=rahasia123 --role=owner --telegram-id=123456789
# atau lewat chat bot: /daftar <TELEGRAM_REGISTER_CODE>

# 6. Jalankan server lokal
php -S 127.0.0.1:8000
```

Buka `http://127.0.0.1:8000/api/health` — harus menghasilkan `"ok": true` dan `"connected": true`.

> Untuk server bawaan PHP, gunakan router agar `/api/...` diarahkan ke `api/index.php`
> (contoh router ada di bagian Troubleshooting). Di Apache/cPanel, `.htaccess` sudah menangani ini.

---

## Deploy ke cPanel

Target: **https://ngalamfixpro.site** (jangan menyentuh domain lain di akun yang sama).

### 1. Upload aplikasi

1. Login cPanel → **File Manager**.
2. Buka document root domain `ngalamfixpro.site` (biasanya `public_html` atau folder addon domain).
3. Upload arsip `sparepart-store.zip`, lalu **Extract**.
4. Pastikan isi folder langsung berada di document root:
   - `index.php`, `api/`, `bot/`, `core/`, `config/`, `database/`, `modules/`, `.htaccess`, `.env`.
   - Jika hasil extract membentuk folder `sparepart-store/`, pindahkan isinya ke document root.

### 2. Buat database & user MySQL

Di cPanel → **MySQL® Databases**:

1. Buat database, mis. `ngad2562_eas_project`.
2. Buat user, mis. `ngad2562_eas` dengan password kuat.
3. Tambahkan user ke database dengan **ALL PRIVILEGES**.

> Catatan: di cPanel, nama database/user otomatis diberi prefix akun (`ngad2562_`).
> Sesuaikan `DB_DATABASE` dan `DB_USERNAME` di `.env` dengan nama lengkap tersebut.

### 3. Import database

Buka **phpMyAdmin** → pilih database → tab **Import**, lalu import berurutan:

1. `database/schema.sql`
2. `database/seed.sql`
3. `database/procedures.sql`
4. `database/triggers.sql`

Jika import `.sql` dengan `DELIMITER` ditolak, gunakan tab **SQL** dan tempel isi file
`procedures.sql` / `triggers.sql` secara utuh (phpMyAdmin mendukung `DELIMITER`).

### 4. Konfigurasi `.env`

Edit `.env` di File Manager:

```dotenv
APP_URL=https://ngalamfixpro.site
DB_HOST=localhost
DB_DATABASE=ngad2562_eas_project
DB_USERNAME=ngad2562_eas
DB_PASSWORD=password_database_anda
API_KEY=hasil_openssl_rand_hex_32
TELEGRAM_BOT_TOKEN=token_dari_botfather
TELEGRAM_WEBHOOK_URL=https://ngalamfixpro.site/bot/webhook.php
TELEGRAM_WEBHOOK_SECRET=string_acak_panjang
TELEGRAM_REGISTER_CODE=kode_rahasia_anda
```

Pastikan permission `.env` ketat (`600` atau `640`). File ini tidak boleh dapat diakses dari browser;
`.htaccess` sudah memblokirnya.

### 5. Daftarkan webhook Telegram

Lewat **Terminal** cPanel (atau SSH):

```bash
cd ~/public_html   # sesuaikan dengan document root
php scripts/set_webhook.php
```

Respons sukses berisi `"ok": true` dan `"description": "Webhook was set"`.

Cek juga:

```bash
curl "https://api.telegram.org/bot<TOKEN>/getWebhookInfo"
```

`url` harus `https://ngalamfixpro.site/bot/webhook.php` dan `last_error_message` kosong.

### 6. Registrasi owner

Kirim ke bot `@PROJECT_EAS_BOT`:

```text
/daftar <TELEGRAM_REGISTER_CODE>
```

Berfungsi kapan saja: akun pengirim (termasuk akun publik yang dibuat otomatis) langsung dinaikkan menjadi **owner**. Setelah itu buka `/menu` dan coba `/stok`.

### 7. Verifikasi

```bash
curl https://ngalamfixpro.site/api/health
curl -H "X-API-Key: <API_KEY>" https://ngalamfixpro.site/api/products
```

---

## Konfigurasi `.env`

| Variabel | Wajib | Keterangan |
|---|---|---|
| `APP_NAME` | tidak | Nama service pada respons health. |
| `APP_ENV` | tidak | `production` / `development` / `testing`. |
| `APP_DEBUG` | tidak | `true` menampilkan pesan error detail. **Gunakan `false` di produksi.** |
| `APP_URL` | ya | URL publik, mis. `https://ngalamfixpro.site`. |
| `APP_BASE_PATH` | tidak | Diisi hanya jika aplikasi berada di subfolder. |
| `APP_TIMEZONE` | tidak | Default `Asia/Jakarta`. |
| `DB_HOST` | ya | Biasanya `localhost` di cPanel. |
| `DB_PORT` | tidak | Default `3306`. |
| `DB_SOCKET` | tidak | Alternatif koneksi Unix socket (kosongkan di produksi). |
| `DB_DATABASE` | ya | Nama database lengkap. |
| `DB_USERNAME` | ya | User database. |
| `DB_PASSWORD` | ya | Password database. |
| `DB_CHARSET` | tidak | Default `utf8mb4`. |
| `API_KEY` | ya | Kunci REST API. Buat dengan `openssl rand -hex 32`. |
| `API_KEY_HEADER` | tidak | Default `X-API-Key`. |
| `TELEGRAM_BOT_TOKEN` | ya | Token dari BotFather. |
| `TELEGRAM_BOT_USERNAME` | tidak | Username bot untuk tampilan. |
| `TELEGRAM_WEBHOOK_URL` | ya | `https://domain/bot/webhook.php`. |
| `TELEGRAM_WEBHOOK_SECRET` | ya | Dikirim Telegram di header `X-Telegram-Bot-Api-Secret-Token`. |
| `TELEGRAM_REGISTER_CODE` | ya | Kode rahasia untuk `/daftar` owner pertama. |

`ENV_FILE` (opsional, environment variable OS) dapat menunjuk file env alternatif,
mis. `ENV_FILE=/path/.env.test` untuk pengujian.

---

## Registrasi Owner Pertama

Ada dua cara:

1. **Lewat bot** — kirim `/daftar <TELEGRAM_REGISTER_CODE>`. Hanya bisa dipakai saat
   belum ada user sama sekali; setelah itu ditolak.
2. **Lewat CLI** — `php scripts/create_user.php --name=... --username=... --password=... --role=owner --telegram-id=...`.

User dengan `telegram_user_id` terisi otomatis dikenali bot. User lain yang chat akan
ditolak dan bot menampilkan Telegram ID mereka agar bisa ditautkan oleh Owner melalui
endpoint `PUT /api/users/{id}`.

Role yang tersedia: `owner`, `admin`, `kasir`, `gudang`.

---

## Autentikasi REST API

Semua endpoint kecuali `/api/health` memerlukan API key:

```http
X-API-Key: <API_KEY>
```

atau:

```http
Authorization: Bearer <API_KEY>
```

Untuk operasi yang membutuhkan pelaku (penjualan, pembelian, pengeluaran, retur,
stok opname, penyesuaian stok), sertakan juga:

```http
X-User-Id: 1
```

Nilai `X-User-Id` harus ada di tabel `users`. Alternatifnya, kirim field `user_id`
di body JSON. Tanpa pelaku, endpoint tersebut mengembalikan HTTP 422.

Format respons:

```json
{ "ok": true, "data": { } }
{ "ok": false, "error": "Pesan kesalahan" }
```

Kode status yang dipakai: `200`, `201`, `400` (validasi bisnis), `401` (API key),
`404`, `409` (duplikat/relasi), `422` (field wajib), `500`.

---

## Dokumentasi Endpoint

Base URL: `https://ngalamfixpro.site/api`

### Umum

| Method | Path | Keterangan |
|---|---|---|
| GET | `/health` | Status aplikasi & database (tanpa API key). |
| GET | `/` | Daftar resource (butuh API key). |

### Produk

| Method | Path | Keterangan |
|---|---|---|
| GET | `/products` | Filter: `search`, `category_id`, `brand_id`, `status`, `low_stock=1`, `limit`. |
| GET | `/products/{id}` | Detail produk + kategori/brand. |
| POST | `/products` | Tambah produk. Wajib: `sku`, `name`, `category_id`, `brand_id`. |
| PUT/PATCH | `/products/{id}` | Ubah produk (field yang tidak dikirim dipertahankan). |
| DELETE | `/products/{id}` | Hapus; ditolak jika sudah punya histori transaksi/pembelian. |
| POST | `/products/{id}/stock` | Sesuaikan stok lewat `sp_stock_adjust`. |
| GET | `/products/{id}/movements` | Riwayat pergerakan stok produk. |
| GET | `/stock-movements` | Riwayat stok semua produk (`product_id`, `limit`). |

Body penyesuaian stok:

```json
{
  "movement_type": "in",
  "qty_change": 10,
  "notes": "Restock supplier",
  "reference_type": "manual",
  "reference_id": null
}
```

`movement_type`: `in`, `out`, `adjustment`, `opname`, `return`, `purchase`.
`qty_change` bertanda: positif menambah, negatif mengurangi. Stok tidak boleh negatif.

### Kategori & Brand

| Method | Path |
|---|---|
| GET / POST | `/categories`, `/brands` |
| GET / PUT / DELETE | `/categories/{id}`, `/brands/{id}` |

Filter daftar: `?only_active=1`. Kategori/brand yang masih dipakai produk tidak bisa dihapus.

### Supplier & Pelanggan

| Method | Path |
|---|---|
| GET / POST | `/suppliers`, `/customers` |
| GET / PUT / DELETE | `/suppliers/{id}`, `/customers/{id}` |

Pelanggan mendukung `?search=`. Supplier mendukung `?only_active=1`.

### Pengguna

| Method | Path | Keterangan |
|---|---|---|
| GET | `/users` | Filter `?role=owner|admin|kasir|gudang`. |
| GET | `/users/{id}` | Detail (tanpa `password_hash`). |
| POST | `/users` | Wajib `name`, `username`, `password`; role default `kasir`. |
| PUT | `/users/{id}` | Ubah profil/role/status; `password` opsional; `telegram_user_id` untuk menautkan bot. |
| DELETE | `/users/{id}` | Ditolak jika masih dirujuk data transaksi. |

### Penjualan & Transaksi

| Method | Path | Keterangan |
|---|---|---|
| POST | `/sales` | Buat transaksi baru (channel otomatis `api`). |
| GET | `/sales` | Daftar transaksi (sama dengan `/transactions`). |
| GET | `/transactions` | Filter `date_from`, `date_to`, `channel`, `search`. |
| GET | `/transactions/{id}` | Detail transaksi + item + pembayaran. |
| GET | `/transactions/{id}/receipt` | Struk teks siap kirim. |
| GET | `/transactions?invoice=INV-...` | Cari berdasarkan nomor invoice. |

Body penjualan:

```json
{
  "items": [
    { "product_id": 1, "qty": 2 },
    { "product_id": 2, "qty": 1, "discount_amount": 10000 }
  ],
  "payments": [
    { "method": "cash", "amount": 1100000 }
  ],
  "customer_id": null,
  "discount_amount": 0,
  "notes": "Penjualan via API"
}
```

### Pembelian

| Method | Path | Keterangan |
|---|---|---|
| GET | `/purchases` | Daftar pembelian. |
| GET | `/purchases/{id}` | Detail + item. |
| POST | `/purchases` | Body: `supplier_id`, `items[]`, `discount_amount`, `tax_amount`, `payment_status`, `receive_now`, `notes`. |
| POST | `/purchases/{id}/receive` | Terima barang: stok bertambah, harga modal produk diperbarui. |

### Retur, Opname, Pengeluaran

| Method | Path | Keterangan |
|---|---|---|
| GET / POST | `/returns` | Retur per detail transaksi. |
| GET / POST | `/stock-opnames` | Opname; body `items[]` berisi `product_id`, `physical_stock`, `notes`. |
| GET | `/stock-opnames/{id}` | Detail hasil opname. |
| GET / POST | `/expenses` | Pengeluaran; filter `from`, `to`. |
| GET / DELETE | `/expenses/{id}` | Detail / hapus pengeluaran. |
| GET | `/audit-logs` | Filter `table`, `limit` (hasil aplikasi + trigger). |

Body retur:

```json
{
  "transaction_id": 1,
  "transaction_detail_id": 1,
  "qty_returned": 1,
  "item_condition": "good",
  "restock": true,
  "refund_amount": 320000,
  "refund_method": "cash",
  "reason": "Barang tidak cocok"
}
```

### Pengaturan

| Method | Path | Keterangan |
|---|---|---|
| GET | `/settings` | Semua setting; filter `?group=store`. |
| GET | `/settings/{key}` | Satu setting. |
| PUT | `/settings/{key}` | Body `{ "value": "...", "group": "store" }`. |

### Laporan

| Method | Path | Parameter |
|---|---|---|
| GET | `/reports/summary` | `from`, `to` (default awal bulan–hari ini). |
| GET | `/reports/daily` | `days` (1–90, default 14). |
| GET | `/reports/top-products` | `from`, `to`, `limit`. |
| GET | `/reports/low-stock` | `limit`. |
| GET | `/reports/monthly` | `year`. |
| GET | `/reports/cashier-performance` | `from`, `to`. |
| GET | `/reports/customer-history` | `customer_id`. |

---

## Contoh Pemakaian (cURL)

```bash
BASE="https://ngalamfixpro.site/api"
KEY="isi_API_KEY_dari_.env"

# Health
curl "$BASE/health"

# Tambah kategori
curl -X POST "$BASE/categories" \
  -H "X-API-Key: $KEY" -H "Content-Type: application/json" \
  -d '{"name":"Thermal Paste","description":"Pasta pendingin CPU"}'

# Tambah produk
curl -X POST "$BASE/products" \
  -H "X-API-Key: $KEY" -H "Content-Type: application/json" \
  -d '{
    "sku":"RAM-8G-DDR4",
    "name":"RAM DDR4 8GB",
    "category_id":3,
    "brand_id":8,
    "cost_price":200000,
    "sell_price":320000,
    "stock":10,
    "min_stock":3,
    "unit":"pcs"
  }'

# Ubah harga saja (field lain tetap)
curl -X PATCH "$BASE/products/1" \
  -H "X-API-Key: $KEY" -H "Content-Type: application/json" \
  -d '{"sell_price":335000}'

# Tambah stok 5 lewat stored procedure
curl -X POST "$BASE/products/1/stock" \
  -H "X-API-Key: $KEY" -H "X-User-Id: 1" -H "Content-Type: application/json" \
  -d '{"movement_type":"in","qty_change":5,"notes":"Restock"}'

# Penjualan
curl -X POST "$BASE/sales" \
  -H "X-API-Key: $KEY" -H "X-User-Id: 1" -H "Content-Type: application/json" \
  -d '{
    "items":[{"product_id":1,"qty":2}],
    "payments":[{"method":"cash","amount":700000}],
    "notes":"Penjualan via API"
  }'

# Laporan
curl -H "X-API-Key: $KEY" "$BASE/reports/summary?from=2026-12-01&to=2026-12-31"
curl -H "X-API-Key: $KEY" "$BASE/reports/low-stock?limit=10"
curl -H "X-API-Key: $KEY" "$BASE/audit-logs?limit=20"
```

### Menambah produk baru (ringkas)

Produk wajib punya `sku`, `name`, `category_id`, dan `brand_id`. Daftar kategori/brand yang
sudah terisi dari `seed.sql` bisa dilihat dengan:

```bash
curl -H "X-API-Key: $KEY" "$BASE/categories"
curl -H "X-API-Key: $KEY" "$BASE/brands"
```

Lalu kirim produknya. Sertakan header `X-User-Id` agar stok awal tercatat di `stock_movements`:

```bash
curl -X POST "$BASE/products" \
  -H "X-API-Key: $KEY" -H "X-User-Id: 1" -H "Content-Type: application/json" \
  -d '{"sku":"FAN-12CM","name":"Fan Casing 12cm","category_id":9,"brand_id":13,"cost_price":25000,"sell_price":45000,"stock":20,"min_stock":5,"unit":"pcs"}'
```

Setelah itu produk langsung muncul di bot (`/produk`, pencarian saat `/jual`, `/stok` jika stok ≤ `min_stock`).

### Data demo

`scripts/seed_demo.php` mengisi 2 supplier, 3 pelanggan, 13 produk, dan 3 transaksi penjualan
contoh. Skrip memanggil REST API memakai `APP_URL` + `API_KEY` dari `.env`, dan aman dijalankan
berulang (data dicocokkan lewat nama/SKU; transaksi hanya dibuat jika belum ada transaksi).

```bash
php scripts/seed_demo.php
```

---

## Stored Procedure

File: `database/procedures.sql`. Semua dibuat dengan `DROP PROCEDURE IF EXISTS`, aman diimpor ulang.

| Procedure | Parameter | Fungsi | Dipakai oleh |
|---|---|---|---|
| `sp_stock_adjust` | `product_id`, `movement_type`, `qty_change`, `notes`, `user_id`, `reference_type`, `reference_id` | Mengubah stok secara atomik (`SELECT ... FOR UPDATE`), menolak stok negatif, mencatat `stock_movements`. | `POST /api/products/{id}/stock` |
| `sp_low_stock_report` | `limit` | Produk aktif dengan `stock <= min_stock`, diurutkan berdasarkan kekurangan. | `GET /api/reports/low-stock` |
| `sp_sales_summary` | `date_from`, `date_to` | Omzet, diskon, pajak, laba kotor, pembelian, pengeluaran, retur, laba bersih. | Tersedia untuk pemakaian SQL/reporting lanjutan. |
| `sp_top_products` | `date_from`, `date_to`, `limit` | Produk terlaris berdasarkan qty, omzet, dan laba kotor. | `GET /api/reports/top-products` |
| `sp_customer_history` | `customer_id` | Riwayat transaksi pelanggan beserta jumlah item. | `GET /api/reports/customer-history` |
| `sp_monthly_sales` | `year` | Rekap omzet & transaksi per bulan. | `GET /api/reports/monthly` |

Contoh pemanggilan manual:

```sql
CALL sp_stock_adjust(1, 'in', 10, 'Restock manual', 1, 'manual', NULL);
CALL sp_low_stock_report(20);
CALL sp_sales_summary('2026-12-01', '2026-12-31');
```

---

## Trigger Database

File: `database/triggers.sql`. Total **21 trigger**. Semua audit menulis ke `audit_logs`
(`user_id` NULL karena trigger tidak mengetahui user aplikasi; pelaku bisnis tetap
tercatat di `stock_movements.created_by`, `expenses.user_id`, `transactions.user_id`, dll.).

### Trigger validasi (2)

| Trigger | Waktu | Fungsi |
|---|---|---|
| `trg_products_before_insert` | BEFORE INSERT `products` | Menolak `stock < 0` dan harga negatif (`SIGNAL SQLSTATE 45000`). |
| `trg_products_before_update` | BEFORE UPDATE `products` | Sama; melindungi perubahan stok/harga dari aplikasi mana pun, termasuk phpMyAdmin. |

### Trigger audit (19)

| Tabel | Trigger | Aksi audit |
|---|---|---|
| `products` | `trg_products_after_insert` | `db_insert` + data produk baru |
| | `trg_products_after_update` | `db_update` + nilai lama/baru (stok, harga, status) |
| | `trg_products_after_delete` | `db_delete` + data produk dihapus |
| `users` | `trg_users_after_insert` | `db_insert` (tanpa `password_hash`) |
| | `trg_users_after_update` | `db_update` (role, telegram ID, status) |
| | `trg_users_after_delete` | `db_delete` |
| `customers` | `trg_customers_after_insert` | `db_insert` (nama, telepon, email) |
| | `trg_customers_after_update` | `db_update` |
| | `trg_customers_after_delete` | `db_delete` |
| `suppliers` | `trg_suppliers_after_insert` | `db_insert` |
| | `trg_suppliers_after_update` | `db_update` |
| | `trg_suppliers_after_delete` | `db_delete` |
| `expenses` | `trg_expenses_after_insert` | `db_insert` + `user_id` pelaku |
| | `trg_expenses_after_update` | `db_update` |
| | `trg_expenses_after_delete` | `db_delete` |
| `transactions` | `trg_transactions_after_insert` | `db_insert` (invoice, channel, total, status) |
| | `trg_transactions_after_update` | `db_update` (total, pembayaran, status) |
| | `trg_transactions_after_delete` | `db_delete` |
| `settings` | `trg_settings_after_update` | `db_update` (key & nilai lama/baru) |

Verifikasi cepat:

```sql
SHOW TRIGGERS;
SELECT table_name, action, COUNT(*) FROM audit_logs GROUP BY table_name, action;
```

Melihat audit lewat API: `GET /api/audit-logs?limit=50`.

---

## Perintah Telegram Bot

Bot: **@PROJECT_EAS_BOT** — webhook: `https://ngalamfixpro.site/bot/webhook.php`.

### Akses publik (bot terbuka untuk umum)

Bot bisa dipakai siapa saja. Saat pengguna Telegram yang belum terdaftar mengirim pesan
pertama (`/start`), bot otomatis membuatkan akun:

- `name` = nama profil Telegram, `username` = `tg_<telegram_user_id>`.
- `role` = **admin** (sesuai pilihan pemilik toko: semua fitur terbuka).
- `is_active` = 1, password acak (login web/API tidak mungkin tanpa reset).

Konsekuensinya: **siapa pun yang tahu nama bot bisa menambah, mengubah, dan menghapus data**.
Untuk menutup akses seseorang, set `is_active = 0` pada user tersebut lewat
`PUT /api/users/{id}` — bot akan menolak dengan pesan *Akun Dinonaktifkan*.
Ingin mengembalikan ke mode tertutup? Ubah role default di
`BotHandler::registerPublicUser()` dan syarat role di tiap perintah.

Kode `TELEGRAM_REGISTER_CODE` + `/daftar <kode>` tetap bisa dipakai untuk menaikkan akun
(termasuk akun publik) menjadi **owner**.

| Perintah | Fungsi |
|---|---|
| `/start` atau `/menu` | Menu utama + tombol cepat: Transaksi, Cari Produk, Tambah Produk, Edit Produk, Hapus Produk, Stok, Laporan, Batal. |
| `/daftar <kode>` | Menaikkan akun pengirim menjadi **owner** memakai `TELEGRAM_REGISTER_CODE` (juga untuk akun publik yang dibuat otomatis). |
| `/produk` | Tampilkan **semua** produk (dipecah otomatis bila panjang) dengan nomor ID, SKU, harga, stok. |
| `/produk <id/nama/SKU>` | Cari produk; angka dianggap nomor ID, mis. `/produk 6`. Berlaku juga saat mencari barang di `/jual`. |
| `/tambahproduk` | Wizard tambah produk: nama → SKU (atau `-` otomatis) → kategori → merek → harga beli → harga jual → stok → stok minimum → konfirmasi. |
| `/editproduk` | Cari produk (ID/nama/SKU) lalu ubah nama, harga beli, harga jual, stok, atau stok minimum. |
| `/hapusproduk` | Cari produk (ID/nama/SKU) → konfirmasi → hapus permanen. Produk yang sudah punya riwayat transaksi/pembelian ditolak dan ditawari opsi *Nonaktifkan* (status `inactive`, hilang dari daftar & pencarian). |
| `/jual` | Mulai transaksi; bot memandu item, qty, pembayaran, lalu menyimpan. |
| `/stok` | Menampilkan **semua** produk beserta stok; yang ≤ minimum ditandai ⚠️ dan tampil paling atas. |
| `/laporan` | Ringkasan penjualan hari ini. |
| `/batal` | Membatalkan percakapan yang sedang berjalan. |

Hak akses: `/tambahproduk`, `/editproduk`, `/hapusproduk`, dan `/laporan` hanya untuk role `owner`/`admin`;
`/jual` untuk `owner`/`admin`/`kasir`.

Keamanan webhook:

- Webhook didaftarkan lewat `php scripts/set_webhook.php` dengan `allowed_updates: ["message", "callback_query"]`.
  Tanpa `callback_query`, Telegram tidak mengirim klik tombol inline (kategori/merek/edit/hapus) sehingga tombol terlihat mati.
- Header `X-Telegram-Bot-Api-Secret-Token` harus sama dengan `TELEGRAM_WEBHOOK_SECRET` (jika diisi); jika tidak cocok, HTTP 403.
- `update_id` disimpan di `bot_logs`; update duplikat diabaikan (`Duplicate ignored`).
- Pengguna Telegram baru otomatis dibuatkan akun role `admin` (lihat *Akses publik*); user dengan `is_active=0` ditolak.
- Semua request tercatat di `bot_logs`.

---

## Alur Bisnis Penting

1. **Stok awal** — `POST /products` dengan `stock` > 0 dan `X-User-Id`; tercatat sebagai
   `stock_movements` tipe `in` referensi `initial`.
2. **Penjualan** — `PosService::createSale` memvalidasi stok, mengunci baris produk,
   mengurangi stok lewat `InventoryService::adjustStock`, menyimpan detail & pembayaran,
   lalu menghitung kembalian. Channel: `pos_web`, `telegram_bot`, atau `api`.
3. **Pembelian** — dibuat sebagai `ordered`, atau langsung `received` dengan
   `receive_now=true`. Penerimaan menambah stok dan memperbarui `cost_price`.
4. **Retur** — divalidasi terhadap sisa qty yang belum diretur; jika `restock=true`,
   stok dikembalikan.
5. **Opname** — mencatat stok sistem vs fisik dan menyesuaikan selisih.
6. **Laba** — laba kotor = `Σ((harga_jual - harga_modal) × qty - diskon item) - diskon transaksi`;
   laba bersih = laba kotor - pengeluaran.

---

## Pengujian yang Sudah Dilakukan

Pengujian otomatis/manual pada lingkungan lokal:

- PHP **8.5.8** (ekstensi `pdo_mysql`, `curl`, `mbstring`) + MySQL **8.0.46**.
- Import `schema.sql`, `seed.sql`, `procedures.sql`, `triggers.sql`: **berhasil**.
- `php -l` seluruh file PHP: **tidak ada syntax error**.
- `/api/health`: database terhubung.
- Tanpa API key → **401**; API key salah → **401**; dengan API key → **200**.
- CRUD produk, kategori, brand, supplier, pelanggan, user, pengeluaran, setting: **berhasil**.
- Produk dengan histori tidak bisa dihapus (HTTP 400), kategori terpakai tidak bisa dihapus.
- `POST /sales`: transaksi, detail, pembayaran, pengurangan stok, struk: **berhasil**.
- `sp_stock_adjust` +5 dan −3: stok berubah benar; −999 ditolak dengan pesan stok tidak cukup.
- Stok negatif via SQL langsung ditolak trigger (`ERROR 1644`).
- Stored procedure laporan (`top-products`, `low-stock`, `monthly`): **berhasil**.
- Audit trigger tercatat untuk products, users, customers, suppliers, expenses,
  transactions, settings.
- Webhook secret salah → **403**; secret benar → **200**; `update_id` duplikat →
  `Duplicate ignored`; user Telegram baru otomatis dibuatkan akun role `admin`.
- `/daftar` dengan kode salah tidak membuat user; kode benar membuat owner pertama.

Catatan: pengujian dilakukan tanpa memanggil API Telegram sungguhan (token kosong pada
lingkungan uji), sehingga pengiriman pesan ke chat belum diverifikasi secara eksternal.

---

## Keamanan

- **Jangan commit `.env`.** Sudah masuk `.gitignore`; `.htaccess` memblokir akses web.
- Ganti `API_KEY`, `TELEGRAM_WEBHOOK_SECRET`, `TELEGRAM_REGISTER_CODE`, dan password
  database sebelum produksi.
- `APP_DEBUG=false` di produksi agar detail error tidak bocor.
- Semua query memakai **prepared statement** (PDO) dan identifier tabel/kolom bersifat statis.
- Password disimpan dengan `password_hash()` (bcrypt/Argon2 sesuai PHP).
- Folder `config/`, `core/`, `modules/`, `database/`, `logs/`, `scripts/`, serta file
  `.sql`, `.log`, `.md`, `.env` diblokir oleh `.htaccess`.
- Disarankan menambahkan HTTPS redirect dan backup database harian di cPanel.

---

## Troubleshooting

**404 pada `/api/...`**
Pastikan `mod_rewrite` aktif dan `.htaccess` ikut ter-upload (File Manager kadang
menyembunyikan file dot). Alternatif sementara: akses `https://domain/api/index.php/products`.

**401 walau API key benar**
Periksa spasi/karakter tersembunyi di `.env`, lalu pastikan header terkirim.
Beberapa hosting membuang header `Authorization`; gunakan `X-API-Key`.

**500 "Terjadi kesalahan database"**
Cek `logs/app.log`. Penyebab umum: `.env` salah, database belum diimpor, atau
`procedures.sql` belum dijalankan.

**`Unknown table 'p'` dari stored procedure**
Jalankan ulang `database/procedures.sql` versi terbaru (sudah diperbaiki).

**Webhook tidak merespons**
- `getWebhookInfo` → cek `last_error_message`.
- Pastikan URL HTTPS dan dapat diakses publik.
- Pastikan `TELEGRAM_WEBHOOK_SECRET` sama dengan saat `setWebhook`.

**Bot menolak user**
Bot menampilkan Telegram ID. Tautkan lewat:

```bash
curl -X PUT "https://ngalamfixpro.site/api/users/1" \
  -H "X-API-Key: $KEY" -H "Content-Type: application/json" \
  -d '{"telegram_user_id":123456789}'
```

**Server lokal PHP built-in**
Gunakan router sementara:

```php
<?php // router.php
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($uri, '/api')) { require __DIR__ . '/api/index.php'; return true; }
$file = __DIR__ . $uri;
if ($uri !== '/' && is_file($file)) return false;
require __DIR__ . '/index.php';
```

```bash
php -S 127.0.0.1:8000 router.php
```

---

## Lisensi

Proyek ini dilisensikan di bawah **MIT License**. Lihat file [LICENSE](LICENSE).

Copyright (c) 2026 Sparepart Store Backend Contributors.
