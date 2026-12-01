# Sparepart Store Management System

Sistem Kasir (POS) & Manajemen Toko Sparepart Komputer berbasis **PHP 8.x Native (PDO)**, **MySQL / MariaDB (InnoDB)**, dan **Telegram Bot API (HTTPS Webhook)** yang dirancang untuk berjalan mulus di **Shared Hosting PHP**.

---

## 1. Persyaratan Server (Shared Hosting)
- PHP **8.1+** dengan ekstensi `pdo_mysql`, `curl`, `json`, `fileinfo`, `mbstring` aktif.
- MySQL **5.7+ / 8.0+** atau MariaDB **10.4+** (Engine `InnoDB`).
- Apache dengan `mod_rewrite` aktif (`.htaccess`).
- Sertifikat **SSL/HTTPS aktif** pada domain (wajib untuk Telegram Webhook).

---

## 2. Cara Instalasi di Shared Hosting (cPanel)
1. **Upload File:** Upload seluruh isi folder `sparepart-store/` ke `public_html/` (atau ke subfolder, misalnya `public_html/toko/`).
2. **Import Database via phpMyAdmin:**
   - Buat database baru di cPanel (misalnya `u12345_sparepart`) beserta user database-nya.
   - Buka **phpMyAdmin**, pilih database tersebut, lalu **Import** `database/schema.sql`.
   - Lanjutkan **Import** `database/seed.sql`.
3. **Konfigurasi Aplikasi:**
   - Buka `config/app.php`: jika diletakkan di subfolder (mis. `https://domainanda.com/toko`), ubah `define('BASE_URL', '/toko');`. Jika di root domain, biarkan `''`.
   - Buka `config/database.php`: isi `host`, `database`, `username`, dan `password` sesuai database cPanel Anda.
   - Buka `config/telegram.php`: isi `bot_token` (dari `@BotFather`), `webhook_secret` (string acak min 16 karakter), dan `webhook_url` (`https://domainanda.com/bot/webhook.php`).
4. **Izin Folder (`chmod`):**
   - Pastikan folder `uploads/products/`, `uploads/receipts/`, dan `logs/` dapat ditulisi PHP (`755`).
5. **Buat Akun Owner Pertama:**
   - Buka `https://domainanda.com/` di browser.
   - Sistem otomatis mengarahkan ke `admin/setup.php` (hanya aktif saat tabel `users` masih kosong).
   - Isi data Owner dan **Telegram User ID** Anda (bisa dicek lewat `@userinfobot` di Telegram).
6. **Daftarkan Webhook Telegram:**
   - Login sebagai Owner → buka menu **Pengaturan** → klik tombol **"Daftarkan / Refresh Webhook Telegram"**.

---

## 3. Pengujian Sistem
1. **Web Dashboard & POS:**
   - Tambahkan produk di menu **Produk**, lalu uji transaksi di **Kasir (POS Web)** dan pastikan stok berkurang otomatis serta muncul di **Transaksi**.
   - Uji **Pembelian** (terima barang → stok bertambah), **Stok Opname**, **Retur**, **Pengeluaran**, dan **Laporan** (ekspor CSV/Excel & Cetak PDF).
2. **Telegram Bot:**
   - Buka bot Anda di Telegram dan kirim `/start` atau `/menu`.
   - Uji `/jual` → cari produk → pilih dari tombol inline → masukkan jumlah → pilih metode bayar → konfirmasi → cek struk balasan dan verifikasi transaksi tersebut langsung muncul di Web Dashboard.
   - Uji akses dari akun Telegram lain yang belum terdaftar di menu **Manajemen Pengguna**: bot akan menolak akses.
