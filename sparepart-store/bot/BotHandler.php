<?php
/**
 * BotHandler.php — Otak bot Telegram.
 *
 * File ini menerjemahkan update dari Telegram (pesan teks atau klik tombol)
 * menjadi aksi aplikasi: cek produk, catat penjualan, tambah/ubah/hapus produk,
 * dan menampilkan laporan.
 *
 * Dua jalur utama di method handle():
 *   1. Pesan teks  -> dikenali sebagai perintah (/, mis. /produk) atau sebagai
 *      jawaban langkah wizard (state machine).
 *   2. Callback    -> klik tombol inline; datanya berupa string seperti
 *      "ap_cat:1" (ap = add product, cat = kategori, 1 = id kategori).
 *
 * State (sedang di langkah apa) disimpan di tabel bot_sessions, bukan di memori,
 * karena webhook bersifat stateless: setiap pesan datang sebagai request baru.
 */

declare(strict_types=1);

class BotHandler
{
    /** Objek pembungkus Telegram Bot API (kirim pesan, jawab callback). */
    private TelegramApi $api;

    /** Saat dibuat, siapkan objek TelegramApi. */
    public function __construct()
    {
        $this->api = new TelegramApi();
    }

    /**
     * Titik masuk semua update Telegram.
     *
     * Urutan pemrosesan:
     *   1. Ambil chat_id, id pengguna Telegram, dan isi pesan/tombol.
     *   2. Cari user di database; kalau belum ada -> daftarkan otomatis (publik).
     *   3. Tangani perintah global (/start, /menu, /batal, /produk, ...).
     *   4. Kalau berupa callback -> handleCallback().
     *   5. Kalau berupa teks -> lanjutkan wizard sesuai current_step di session.
     */
    public function handle(array $update): void
    {
        // callback_query = klik tombol inline; message = pesan teks biasa.
        $isCallback = isset($update['callback_query']);
        $msg        = $isCallback ? ($update['callback_query']['message'] ?? []) : ($update['message'] ?? []);
        $from       = $isCallback ? ($update['callback_query']['from'] ?? []) : ($update['message']['from'] ?? []);

        $chatId   = $msg['chat']['id'] ?? null;
        $tgUserId = isset($from['id']) ? (int) $from['id'] : 0;
        $text     = trim((string) ($isCallback ? ($update['callback_query']['data'] ?? '') : ($msg['text'] ?? '')));

        if (!$chatId || $tgUserId <= 0) {
            return;
        }

        if ($isCallback) {
            $this->api->answerCallbackQuery((string) $update['callback_query']['id']);
        }

        // Pendaftaran Owner pertama lewat chat: /daftar <TELEGRAM_REGISTER_CODE>
        if (!$isCallback && preg_match('#^/daftar(?:\s+(.+))?$#i', $text, $m)) {
            $this->handleRegistration($chatId, $tgUserId, $from, trim((string) ($m[1] ?? '')));
            return;
        }

        // Validasi pengguna terdaftar berdasarkan telegram_user_id
        $user = Database::fetchOne(
            'SELECT id, name, username, role, is_active FROM users WHERE telegram_user_id = ? LIMIT 1',
            [$tgUserId]
        );

        // Bot terbuka untuk umum: pengguna baru otomatis dibuatkan akun.
        if (!$user) {
            $user = $this->registerPublicUser($tgUserId, $from);
            if (!$user) {
                $this->api->sendMessage($chatId, "⛔ Gagal membuat akun otomatis. Coba kirim /start lagi sebentar lagi.");
                return;
            }
            $this->api->sendMessage(
                $chatId,
                "👋 *Selamat datang, {$user['name']}!*\nAkun Anda otomatis dibuat dengan role `{$user['role']}`."
            );
        }

        if ((int) $user['is_active'] !== 1) {
            $this->api->sendMessage(
                $chatId,
                "⛔ *Akun Dinonaktifkan*\nAkun Telegram Anda (`{$tgUserId}`) sedang tidak aktif. Hubungi Owner untuk mengaktifkan kembali."
            );
            return;
        }

        $userId = (int) $user['id'];
        $role   = $user['role'];
        $session = $this->getSession($tgUserId, $userId);

        // Tombol reply keyboard dikirim Telegram sebagai teks biasa,
        // sehingga perlu dipetakan ke nama perintah yang sesuai.
        $mapButtons = [
            '🛒 Transaksi Baru' => '/jual',
            '🔍 Cari Produk'    => '/produk',
            '➕ Tambah Produk'  => '/tambahproduk',
            '✏️ Edit Produk'    => '/editproduk',
            '🗑 Hapus Produk'   => '/hapusproduk',
            '🗑️ Hapus Produk'  => '/hapusproduk',
            '📦 Stok Semua'     => '/stok',
            '📦 Cek Stok'       => '/stok',
            '📊 Laporan'        => '/laporan',
            '❌ Batal'          => '/batal',
        ];
        if (isset($mapButtons[$text])) {
            $text = $mapButtons[$text];
        }

        // Perintah global
        if ($text === '/start' || $text === '/menu') {
            $this->resetSession($tgUserId, $userId);
            $this->sendMainMenu($chatId, $user);
            return;
        }

        if ($text === '/batal') {
            $this->resetSession($tgUserId, $userId);
            $this->api->sendMessage($chatId, "❌ Proses dibatalkan.\nKetik /menu untuk kembali.");
            return;
        }

        if (str_starts_with($text, '/produk')) {
            $kw = trim(substr($text, 7));
            if ($kw === '') {
                $this->sendProductList($chatId);
            } else {
                $this->sendProductSearch($chatId, $kw, false);
            }
            return;
        }

        if ($text === '/stok') {
            $this->sendStockList($chatId);
            return;
        }

        if ($text === '/laporan') {
            if (!in_array($role, ['owner', 'admin'], true)) {
                $this->api->sendMessage($chatId, "⛔ Hanya Owner/Admin yang dapat melihat laporan.");
                return;
            }
            $this->sendDailyReport($chatId);
            return;
        }

        if ($text === '/jual') {
            if (!in_array($role, ['owner', 'admin', 'kasir'], true)) {
                $this->api->sendMessage($chatId, "⛔ Role Anda (`{$role}`) tidak memiliki izin transaksi kasir.");
                return;
            }
            $this->setSession($tgUserId, $userId, 'pos_search_product', [], []);
            $this->api->sendMessage($chatId, "🛒 *Transaksi POS Baru*\nKetik *nomor ID, nama produk, SKU, atau barcode* untuk mencari barang (atau /batal):");
            return;
        }

        if (str_starts_with($text, '/tambahproduk')) {
            if (!in_array($role, ['owner', 'admin'], true)) {
                $this->api->sendMessage($chatId, "⛔ Hanya Owner/Admin yang dapat menambah produk.");
                return;
            }
            $this->startAddProduct($chatId, $tgUserId, $userId);
            return;
        }

        if (str_starts_with($text, '/editproduk')) {
            if (!in_array($role, ['owner', 'admin'], true)) {
                $this->api->sendMessage($chatId, "⛔ Hanya Owner/Admin yang dapat mengubah produk.");
                return;
            }
            $kw = trim(substr($text, 11));
            $this->setSession($tgUserId, $userId, 'editprod_search', [], $kw !== '' ? ['search' => $kw] : []);
            if ($kw !== '') {
                $this->showEditProductChoices($chatId, $kw);
            } else {
                $this->api->sendMessage($chatId, "✏️ *Edit Produk*\n\nKetik *nomor ID, nama, atau SKU* produk yang ingin diubah (contoh: `6`):");
            }
            return;
        }

        if (str_starts_with($text, '/hapusproduk')) {
            if (!in_array($role, ['owner', 'admin'], true)) {
                $this->api->sendMessage($chatId, "⛔ Hanya Owner/Admin yang dapat menghapus produk.");
                return;
            }
            $kw = trim(substr($text, 12));
            $this->setSession($tgUserId, $userId, 'delprod_search', [], []);
            if ($kw !== '') {
                $this->showDeleteProductChoices($chatId, $kw);
            } else {
                $this->api->sendMessage($chatId, "🗑 *Hapus Produk*\n\nKetik *nomor ID, nama, atau SKU* produk yang ingin dihapus (contoh: `6`):\n\n_Perhatian: produk yang sudah punya riwayat transaksi tidak bisa dihapus, hanya bisa dinonaktifkan._");
            }
            return;
        }

        // Callback Inline Keyboard untuk alur POS
        if ($isCallback) {
            $this->handleCallback($chatId, $tgUserId, $userId, $text, $session);
            return;
        }

        // State machine: teks bebas diarahkan ke langkah wizard yang aktif.
        // Nilai current_step contohnya: addprod_name, editprod_input, pos_input_qty.
        $step = $session['current_step'] ?? 'idle';
        if (str_starts_with($step, 'addprod_')) {
            $this->handleAddProductStep($chatId, $tgUserId, $userId, $text, $session);
            return;
        }
        if (str_starts_with($step, 'editprod_')) {
            $this->handleEditProductStep($chatId, $tgUserId, $userId, $text, $session);
            return;
        }
        if ($step === 'delprod_search') {
            if (trim($text) === '') {
                $this->api->sendMessage($chatId, "⚠️ Ketik nomor ID, nama, atau SKU produk.");
                return;
            }
            $this->showDeleteProductChoices($chatId, $text);
            return;
        }
        if ($step === 'quick_search_product') {
            $this->resetSession($tgUserId, $userId);
            $this->sendProductSearch($chatId, $text, false);
            return;
        }

        if ($step === 'pos_search_product') {
            $this->sendProductSearch($chatId, $text, true);
            return;
        }

        if ($step === 'pos_input_qty') {
            $qty = (int) $text;
            if ($qty <= 0) {
                $this->api->sendMessage($chatId, "⚠️ Masukkan angka jumlah beli yang valid (minimal 1):");
                return;
            }
            $temp = json_decode($session['temp_data_json'] ?? '{}', true) ?: [];
            $productId = (int) ($temp['selected_product_id'] ?? 0);
            $product = ProductService::find($productId);
            if (!$product || (int) $product['stock'] < $qty) {
                $avail = $product ? (int) $product['stock'] : 0;
                $this->api->sendMessage($chatId, "⚠️ Stok tidak mencukupi (tersedia: {$avail}). Masukkan jumlah lain atau /batal:");
                return;
            }

            $cart = json_decode($session['cart_json'] ?? '[]', true) ?: [];
            $cart[] = [
                'product_id' => $productId,
                'name'       => $product['name'],
                'sell_price' => (float) $product['sell_price'],
                'qty'        => $qty,
            ];
            $this->setSession($tgUserId, $userId, 'pos_cart_menu', $cart, []);
            $this->sendCartSummary($chatId, $cart);
            return;
        }

        // Fallback
        $this->sendMainMenu($chatId, $user);
    }

    /**
     * Tangani klik tombol inline (callback_data).
     *
     * Format callback_data memakai prefix agar mudah dibedakan:
     *   ap_*  = alur tambah produk      ep_* = alur edit produk
     *   dp_*  = alur hapus produk       pick_prod / pos_* = alur transaksi (POS)
     */
    private function handleCallback(int|string $chatId, int $tgUserId, int $userId, string $data, array $session): void
    {
        // Keranjang disimpan sebagai JSON di session, jadi perlu di-decode dulu.
        $cart = json_decode($session['cart_json'] ?? '[]', true) ?: [];

        if (str_starts_with($data, 'ap_') || str_starts_with($data, 'ep_') || str_starts_with($data, 'dp_')) {
            $this->handleProductAdminCallback($chatId, $tgUserId, $userId, $data, $session);
            return;
        }

        if (str_starts_with($data, 'pick_prod:')) {
            $productId = (int) substr($data, 10);
            $product = ProductService::find($productId);
            if (!$product || $product['status'] !== 'active' || (int) $product['stock'] <= 0) {
                $this->api->sendMessage($chatId, "⚠️ Produk tidak tersedia atau stok habis.");
                return;
            }
            $this->setSession($tgUserId, $userId, 'pos_input_qty', $cart, ['selected_product_id' => $productId]);
                        $this->api->sendMessage($chatId, "📦 *{$product['name']}* (`{$product['sku']}`)\nHarga: " . Helper::formatRupiah($product['sell_price']) . "\nStok tersedia: *{$product['stock']} {$product['unit']}*\n\nMasukkan *jumlah beli* (angka):"
            );
            return;
        }

        if ($data === 'pos_add_more') {
            $this->setSession($tgUserId, $userId, 'pos_search_product', $cart, []);
            $this->api->sendMessage($chatId, "🔍 Ketik nama produk, SKU, atau barcode berikutnya:");
            return;
        }

        if ($data === 'pos_choose_payment') {
            if (empty($cart)) {
                $this->api->sendMessage($chatId, "⚠️ Keranjang kosong.");
                return;
            }
            $this->setSession($tgUserId, $userId, 'pos_select_payment', $cart, []);
            $this->api->sendMessage($chatId, "💳 Pilih *Metode Pembayaran*:", [
                'inline_keyboard' => [
                    [
                        ['text' => '💵 Tunai', 'callback_data' => 'pay_method:cash'],
                        ['text' => '📱 QRIS', 'callback_data' => 'pay_method:qris'],
                    ],
                    [
                        ['text' => '🏦 Transfer Bank', 'callback_data' => 'pay_method:bank_transfer'],
                        ['text' => '💳 Debit / Kredit', 'callback_data' => 'pay_method:debit_credit'],
                    ],
                    [['text' => '❌ Batal', 'callback_data' => 'pos_cancel']],
                ],
            ]);
            return;
        }

        if (str_starts_with($data, 'pay_method:')) {
            $method = substr($data, 11);
            $subtotal = array_reduce($cart, fn($s, $i) => $s + ($i['sell_price'] * $i['qty']), 0.0);
            $taxEnabled = Helper::getSetting('tax_enabled', '0') === '1';
            $taxRate = (float) Helper::getSetting('tax_rate', '11');
            $tax = $taxEnabled ? round($subtotal * ($taxRate / 100), 2) : 0.0;
            $grand = $subtotal + $tax;

            $this->setSession($tgUserId, $userId, 'pos_confirm', $cart, ['payment_method' => $method]);
            $this->api->sendMessage(
                $chatId,
                "✅ *Konfirmasi Transaksi*\nTotal Tagihan: *" . Helper::formatRupiah($grand) . "*\nMetode: *" . strtoupper($method) . "*\n\nLanjutkan simpan transaksi?",
                [
                    'inline_keyboard' => [
                        [
                            ['text' => '✅ Konfirmasi & Simpan', 'callback_data' => 'pos_confirm_save'],
                            ['text' => '❌ Batal', 'callback_data' => 'pos_cancel'],
                        ],
                    ],
                ]
            );
            return;
        }

        if ($data === 'pos_confirm_save') {
            $temp = json_decode($session['temp_data_json'] ?? '{}', true) ?: [];
            $method = $temp['payment_method'] ?? 'cash';
            if (empty($cart)) {
                $this->api->sendMessage($chatId, "⚠️ Keranjang kosong atau transaksi sudah diproses.");
                return;
            }
            try {
                $subtotal = array_reduce($cart, fn($s, $i) => $s + ($i['sell_price'] * $i['qty']), 0.0);
                $taxEnabled = Helper::getSetting('tax_enabled', '0') === '1';
                $taxRate = (float) Helper::getSetting('tax_rate', '11');
                $grand = $subtotal + ($taxEnabled ? round($subtotal * ($taxRate / 100), 2) : 0.0);

                $items = array_map(fn($i) => ['product_id' => $i['product_id'], 'qty' => $i['qty']], $cart);
                $payments = [['method' => $method, 'amount' => $grand]];

                $trx = PosService::createSale($items, $payments, $userId, ['channel' => 'telegram_bot']);
                $this->resetSession($tgUserId, $userId);
                $this->api->sendMessage($chatId, PosService::formatReceiptText($trx));
            } catch (Throwable $e) {
                $this->api->sendMessage($chatId, "❌ Gagal menyimpan transaksi: " . $e->getMessage());
            }
            return;
        }

        if ($data === 'pos_cancel') {
            $this->resetSession($tgUserId, $userId);
            $this->api->sendMessage($chatId, "❌ Transaksi dibatalkan.");
        }
    }

    /**
     * Buat akun otomatis untuk pengguna Telegram baru (karena bot terbuka untuk umum).
     * Role default: admin. Return array user, atau null bila gagal.
     */
    private function registerPublicUser(int $tgUserId, array $from): ?array
    {
        $name = trim((string) (($from['first_name'] ?? '') . ' ' . ($from['last_name'] ?? '')));
        $name = $name !== '' ? mb_substr($name, 0, 120) : 'User ' . $tgUserId;
        $username = 'tg_' . $tgUserId;

        try {
            $newId = Database::insert(
                'INSERT INTO users (name, username, password_hash, role, telegram_user_id, telegram_username, is_active)
                 VALUES (?, ?, ?, "admin", ?, ?, 1)',
                [
                    $name,
                    $username,
                    password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
                    $tgUserId,
                    isset($from['username']) ? (string) $from['username'] : null,
                ]
            );
            Logger::audit($newId, 'public_signup', 'users', $newId, null, ['telegram_user_id' => $tgUserId]);

            return ['id' => $newId, 'name' => $name, 'username' => $username, 'role' => 'admin', 'is_active' => 1];
        } catch (Throwable $e) {
            Logger::error('Gagal auto-register pengguna publik: ' . $e->getMessage());
        }

        // Bisa jadi user baru saja dibuat oleh request lain yang bersamaan.
        return Database::fetchOne(
            'SELECT id, name, username, role, is_active FROM users WHERE telegram_user_id = ? LIMIT 1',
            [$tgUserId]
        );
    }

    /**
     * Tangani perintah /daftar <kode>.
     *
     * Kode diambil dari .env (TELEGRAM_REGISTER_CODE) dan dibandingkan dengan
     * hash_equals. Kode benar = akun pengirim dinaikkan menjadi owner.
     */
    private function handleRegistration(int|string $chatId, int $tgUserId, array $from, string $givenCode): void
    {
        $cfg = require ROOT_PATH . '/config/telegram.php';
        $expectedCode = trim((string) ($cfg['register_code'] ?? ''));

        if ($expectedCode === '') {
            $this->api->sendMessage($chatId, "⛔ Pendaftaran lewat chat dinonaktifkan (TELEGRAM_REGISTER_CODE kosong).");
            return;
        }
        if ($givenCode === '' || !hash_equals($expectedCode, $givenCode)) {
            $this->api->sendMessage($chatId, "⛔ Kode pendaftaran salah.\nFormat: `/daftar <kode>`");
            return;
        }

        // Kode benar: naikkan akun pengirim menjadi Owner (termasuk akun publik yang dibuat otomatis).
        $existing = Database::fetchOne('SELECT id, role FROM users WHERE telegram_user_id = ? LIMIT 1', [$tgUserId]);
        if ($existing) {
            if ($existing['role'] === 'owner') {
                $this->api->sendMessage($chatId, "ℹ️ Akun Anda sudah Owner. Ketik /menu untuk mulai.");
                return;
            }
            Database::execute('UPDATE users SET role = "owner", is_active = 1 WHERE id = ?', [(int) $existing['id']]);
            Logger::audit((int) $existing['id'], 'upgrade_owner', 'users', (int) $existing['id']);
            $this->api->sendMessage($chatId, "✅ *Akun dinaikkan menjadi Owner* (ID: `{$existing['id']}`).");
            $this->sendMainMenu($chatId, ['name' => (string) ($from['first_name'] ?? 'Owner'), 'role' => 'owner']);
            return;
        }

        $count = Database::fetchOne('SELECT COUNT(*) AS total FROM users');
        if ((int) ($count['total'] ?? 0) > 0) {
            $this->api->sendMessage($chatId, "ℹ️ Owner pertama sudah terdaftar. Minta Owner menautkan Telegram ID Anda (`{$tgUserId}`) di menu Manajemen Pengguna melalui REST API.");
            return;
        }

        $name = trim((string) (($from['first_name'] ?? '') . ' ' . ($from['last_name'] ?? ''))) ?: 'Owner';
        $username = 'owner_' . $tgUserId;

        try {
            $newId = Database::insert(
                'INSERT INTO users (name, username, password_hash, role, telegram_user_id, telegram_username, is_active)
                 VALUES (?, ?, ?, "owner", ?, ?, 1)',
                [
                    $name,
                    $username,
                    password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
                    $tgUserId,
                    isset($from['username']) ? (string) $from['username'] : null,
                ]
            );
            Logger::audit($newId, 'bootstrap_owner', 'users', $newId, null, ['telegram_user_id' => $tgUserId]);

            $user = ['name' => $name, 'role' => 'owner'];
            $this->api->sendMessage($chatId, "✅ *Pendaftaran berhasil!*\nAnda terdaftar sebagai *Owner* (ID: `{$newId}`).");
            $this->sendMainMenu($chatId, $user);
        } catch (Throwable $e) {
            Logger::error('Gagal mendaftarkan owner via Telegram: ' . $e->getMessage());
            $this->api->sendMessage($chatId, "❌ Pendaftaran gagal. Coba lagi atau hubungi administrator.");
        }
    }

    /**
     * Kirim menu utama beserta reply keyboard (tombol permanen di bawah chat).
     * Reply keyboard dikenali dari key 'keyboard'; tombol inline memakai 'inline_keyboard'.
     */
    private function sendMainMenu(int|string $chatId, array $user): void
    {
        $storeName = Helper::getSetting('store_name', 'Sparepart Store');
        $text = "🖥️ *{$storeName} — Bot Kasir*\nHalo, *{$user['name']}* (Role: `{$user['role']}`)\n\nPilih menu di bawah atau gunakan perintah:\n• /jual — Transaksi POS baru\n• /produk — Daftar & cari produk\n• /tambahproduk — Tambah produk baru\n• /editproduk — Ubah harga/stok/nama produk\n• /hapusproduk — Hapus produk dari database\n• /stok — Stok semua produk\n• /laporan — Ringkasan harian\n• /batal — Batalkan proses";

        $this->api->sendMessage($chatId, $text, [
            'keyboard'          => [
                [['text' => '🛒 Transaksi Baru'], ['text' => '🔍 Cari Produk']],
                [['text' => '➕ Tambah Produk'], ['text' => '✏️ Edit Produk']],
                [['text' => '📦 Stok Semua'], ['text' => '📊 Laporan']],
                [['text' => '🗑 Hapus Produk'], ['text' => '❌ Batal']],
            ],
            'resize_keyboard'   => true,
            'one_time_keyboard' => false,
        ]);
    }

    /** Kirim daftar SEMUA produk aktif (dipotong otomatis per ~3500 byte). */
    private function sendProductList(int|string $chatId): void
    {
        $products = ProductService::list(['status' => 'active']);
        if (empty($products)) {
            $this->api->sendMessage($chatId, "📦 Belum ada produk di database.");
            return;
        }

        $lines = ["📦 *Daftar Produk* (" . count($products) . " barang)\n"];
        foreach ($products as $p) {
            $lines[] = "• #{$p['id']} *{$p['name']}*\n  SKU: `{$p['sku']}`\n  Harga: " . Helper::formatRupiah($p['sell_price']) . " | Stok: *{$p['stock']} {$p['unit']}*";
        }
        $lines[] = "\n🔍 Cari singkat pakai ID: `/produk 6`\nAtau nama/SKU: `/produk ram`";

        $this->sendLongMessage($chatId, $lines);
    }

    /**
     * Kirim banyak baris dengan memecah pesan agar tidak melebihi batas Telegram.
     *
     * @param string[] $lines
     */
    /**
     * Kirim banyak baris dengan memecah pesan.
     *
     * Telegram membatasi panjang pesan (~4096 karakter), jadi baris
     * dikumpulkan di $buffer; bila melebihi $maxBytes, pesan dikirim lalu
     * buffer dimulai lagi dari baris berikutnya.
     */
    private function sendLongMessage(int|string $chatId, array $lines, int $maxBytes = 3500): void
    {
        $buffer = '';
        foreach ($lines as $line) {
            $candidate = $buffer === '' ? $line : $buffer . "\n" . $line;
            if ($buffer !== '' && strlen($candidate) > $maxBytes) {
                $this->api->sendMessage($chatId, $buffer);
                $buffer = $line;
                continue;
            }
            $buffer = $candidate;
        }
        if ($buffer !== '') {
            $this->api->sendMessage($chatId, $buffer);
        }
    }

    /**
     * Kirim hasil pencarian produk.
     * Bila $forPos = true (alur /jual), setiap produk diberi tombol "➕" agar
     * bisa langsung dipilih sebagai item keranjang.
     */
    private function sendProductSearch(int|string $chatId, string $keyword, bool $forPos): void
    {
        $products = ProductService::searchForPos($keyword, 8);
        if (empty($products)) {
            $this->api->sendMessage($chatId, "🔍 Produk dengan kata kunci `{$keyword}` tidak ditemukan.");
            return;
        }

        $lines = ["🔍 *Hasil Pencarian:* `{$keyword}`\n"];
        $buttons = [];
        foreach ($products as $p) {
            $lines[] = "• #{$p['id']} *{$p['name']}* (`{$p['sku']}`)\n  Harga: " . Helper::formatRupiah($p['sell_price']) . " | Stok: *{$p['stock']}*";
            if ($forPos && (int) $p['stock'] > 0) {
                $buttons[] = [['text' => "➕ {$p['name']} (" . Helper::formatRupiah($p['sell_price']) . ")", 'callback_data' => 'pick_prod:' . $p['id']]];
            }
        }
        if ($forPos) {
            $buttons[] = [['text' => '❌ Batal', 'callback_data' => 'pos_cancel']];
        }
        $markup = $forPos ? ['inline_keyboard' => $buttons] : null;
        $this->api->sendMessage($chatId, implode("\n", $lines), $markup);
    }

    /** Tampilkan isi keranjang + subtotal dan tombol tambah item / bayar. */
    private function sendCartSummary(int|string $chatId, array $cart): void
    {
        $lines = ["🛒 *Keranjang Saat Ini:*"];
        $total = 0.0;
        foreach ($cart as $i) {
            $sub = $i['sell_price'] * $i['qty'];
            $total += $sub;
            $lines[] = "• {$i['name']} ({$i['qty']}x) = " . Helper::formatRupiah($sub);
        }
        $lines[] = "\n*Subtotal: " . Helper::formatRupiah($total) . "*";

        $this->api->sendMessage($chatId, implode("\n", $lines), [
            'inline_keyboard' => [
                [
                    ['text' => '➕ Tambah Item', 'callback_data' => 'pos_add_more'],
                    ['text' => '💳 Bayar Sekarang', 'callback_data' => 'pos_choose_payment'],
                ],
                [['text' => '❌ Batal', 'callback_data' => 'pos_cancel']],
            ],
        ]);
    }

    /**
     * Tampilkan stok semua produk. Produk yang stoknya <= minimum diurutkan
     * paling atas dan diberi tanda ⚠️ (usort = urutkan array dengan fungsi sendiri).
     */
    private function sendStockList(int|string $chatId): void
    {
        $rows = ProductService::list(['status' => 'active']);
        if (empty($rows)) {
            $this->api->sendMessage($chatId, "📦 Belum ada produk di database.");
            return;
        }

        // Produk yang perlu perhatian (stok <= minimum) tampil paling atas.
        usort($rows, function (array $a, array $b): int {
            $aLow = (int) $a['stock'] <= (int) $a['min_stock'];
            $bLow = (int) $b['stock'] <= (int) $b['min_stock'];
            if ($aLow !== $bLow) {
                return $aLow ? -1 : 1;
            }
            return strcmp((string) $a['name'], (string) $b['name']);
        });

        $lowCount = count(array_filter($rows, fn(array $r): bool => (int) $r['stock'] <= (int) $r['min_stock']));
        $totalStock = array_sum(array_map(fn(array $r): int => (int) $r['stock'], $rows));

        $lines = [
            "📦 *Stok Semua Produk* (" . count($rows) . " barang)",
            "Total unit: *{$totalStock}* | Perlu restock: *{$lowCount}*",
            "⚠️ = stok ≤ minimum\n",
        ];
        foreach ($rows as $r) {
            $flag = (int) $r['stock'] <= (int) $r['min_stock'] ? ' ⚠️' : '';
            $lines[] = "• #{$r['id']} *{$r['name']}*\n  SKU: `{$r['sku']}`\n  Stok: *{$r['stock']} {$r['unit']}* (min {$r['min_stock']}){$flag}";
        }

        $this->sendLongMessage($chatId, $lines);
    }

    /** Ringkasan penjualan hari ini (transaksi, omzet, laba kotor, pengeluaran). */
    private function sendDailyReport(int|string $chatId): void
    {
        $today = date('Y-m-d');
        $sum = ReportService::summary($today, $today);
        $text = "📊 *Laporan Harian (" . date('d/m/Y') . ")*\n"
            . "--------------------------------\n"
            . "Transaksi : *{$sum['total_transactions']}*\n"
            . "Omzet     : *" . Helper::formatRupiah($sum['total_revenue']) . "*\n"
            . "Laba Kotor: *" . Helper::formatRupiah($sum['gross_profit']) . "*\n"
            . "Pengeluaran: " . Helper::formatRupiah($sum['total_expenses']);
        $this->api->sendMessage($chatId, $text);
    }

    // -------------------------------------------------------------------
    // Tambah produk (wizard)
    // -------------------------------------------------------------------

    /** Mulai wizard tambah produk: set session ke langkah pertama (nama). */
    private function startAddProduct(int|string $chatId, int $tgUserId, int $userId): void
    {
        $this->setSession($tgUserId, $userId, 'addprod_name', [], []);
        $this->api->sendMessage(
            $chatId,
            "➕ *Tambah Produk Baru*\n\nLangkah 1/8 — Ketik *nama produk*.\nContoh: `Fan Casing 12cm`\n\nKetik /batal untuk membatalkan."
        );
    }

    /**
     * Lanjutkan wizard tambah produk sesuai langkah yang tersimpan.
     *
     * Data yang sudah diisi dikumpulkan di $temp (array sementara) yang
     * disimpan sebagai JSON di kolom temp_data_json, sehingga tidak hilang
     * antar-request. switch($step) menentukan langkah mana yang sedang aktif.
     */
    private function handleAddProductStep(int|string $chatId, int $tgUserId, int $userId, string $text, array $session): void
    {
        $step = (string) ($session['current_step'] ?? 'idle');
        $temp = json_decode((string) ($session['temp_data_json'] ?? '{}'), true) ?: [];
        $text = trim($text);

        if ($text === '') {
            $this->api->sendMessage($chatId, "⚠️ Input tidak boleh kosong.");
            return;
        }

        switch ($step) {
            case 'addprod_name':
                if (mb_strlen($text) < 2) {
                    $this->api->sendMessage($chatId, "⚠️ Nama produk minimal 2 karakter.");
                    return;
                }
                $temp['name'] = $text;
                $this->setSession($tgUserId, $userId, 'addprod_sku', [], $temp);
                $this->api->sendMessage(
                    $chatId,
                    "Langkah 2/8 — Ketik *SKU* (kode unik barang).\nContoh: `FAN-12CM`\n\nKetik `-` agar SKU dibuat otomatis."
                );
                return;

            case 'addprod_sku':
                if ($text === '-') {
                    $temp['sku'] = $this->generateSku();
                } else {
                    $sku = strtoupper((string) preg_replace('/\s+/', '-', $text));
                    if ($sku === '') {
                        $this->api->sendMessage($chatId, "⚠️ SKU tidak valid.");
                        return;
                    }
                    if (Database::fetchOne('SELECT id FROM products WHERE sku = ? LIMIT 1', [$sku])) {
                        $this->api->sendMessage($chatId, "⚠️ SKU `{$sku}` sudah dipakai. Ketik SKU lain atau `-` untuk otomatis.");
                        return;
                    }
                    $temp['sku'] = $sku;
                }
                $this->showAddProductCategories($chatId, $tgUserId, $userId, $temp);
                return;

            case 'addprod_cost':
                $cost = $this->parseNumber($text);
                if ($cost === null) {
                    $this->api->sendMessage($chatId, "⚠️ Harga beli harus berupa angka. Contoh: `25000`");
                    return;
                }
                $temp['cost_price'] = $cost;
                $this->setSession($tgUserId, $userId, 'addprod_sell', [], $temp);
                $this->api->sendMessage($chatId, "Langkah 6/8 — Ketik *harga jual* (angka).\nContoh: `45000`");
                return;

            case 'addprod_sell':
                $sell = $this->parseNumber($text);
                if ($sell === null || $sell <= 0) {
                    $this->api->sendMessage($chatId, "⚠️ Harga jual harus lebih dari 0. Contoh: `45000`");
                    return;
                }
                $temp['sell_price'] = $sell;
                $this->setSession($tgUserId, $userId, 'addprod_stock', [], $temp);
                $this->api->sendMessage($chatId, "Langkah 7/8 — Ketik *stok awal* (angka).\nContoh: `20`");
                return;

            case 'addprod_stock':
                $stock = $this->parseInt($text);
                if ($stock === null) {
                    $this->api->sendMessage($chatId, "⚠️ Stok harus berupa angka 0 atau lebih. Contoh: `20`");
                    return;
                }
                $temp['stock'] = $stock;
                $this->setSession($tgUserId, $userId, 'addprod_min', [], $temp);
                $this->api->sendMessage($chatId, "Langkah 8/8 — Ketik *stok minimum* (batas peringatan restock).\nKetik `-` untuk default 5.");
                return;

            case 'addprod_min':
                if ($text === '-') {
                    $temp['min_stock'] = 5;
                } else {
                    $min = $this->parseInt($text);
                    if ($min === null) {
                        $this->api->sendMessage($chatId, "⚠️ Stok minimum harus berupa angka. Ketik `-` untuk default 5.");
                        return;
                    }
                    $temp['min_stock'] = $min;
                }
                $this->setSession($tgUserId, $userId, 'addprod_confirm', [], $temp);
                $this->sendAddProductSummary($chatId, $temp);
                return;

            case 'addprod_category':
            case 'addprod_brand':
                // Pengguna mengetik teks, bukan memencet tombol pilihan.
                // Jangan reset sesi: cukup ingatkan agar memakai tombol yang sudah dikirim.
                $this->api->sendMessage(
                    $chatId,
                    "⚠️ Untuk langkah ini silakan *pencet tombol* pilihan di atas.\nKetik /batal bila ingin membatalkan."
                );
                return;

            case 'addprod_confirm':
                $this->api->sendMessage($chatId, "Tekan tombol *✅ Simpan* atau *❌ Batal* pada ringkasan di atas.");
                return;
        }

        $this->resetSession($tgUserId, $userId);
        $this->api->sendMessage($chatId, "⚠️ Sesi tambah produk tidak dikenal. Ketik /tambahproduk untuk mulai lagi.");
    }

    /**
     * Tampilkan pilihan kategori sebagai tombol inline (2 kolom).
     * Tiap tombol membawa callback_data "ap_cat:<id>".
     */
    private function showAddProductCategories(int|string $chatId, int $tgUserId, int $userId, array $temp): void
    {
        $categories = CategoryBrandService::listCategories(true);
        if (empty($categories)) {
            $this->resetSession($tgUserId, $userId);
            $this->api->sendMessage($chatId, "❌ Belum ada kategori. Tambahkan kategori lewat API lebih dulu.");
            return;
        }

        $this->setSession($tgUserId, $userId, 'addprod_category', [], $temp);

        $buttons = [];
        $row = [];
        foreach ($categories as $c) {
            $row[] = ['text' => (string) $c['name'], 'callback_data' => 'ap_cat:' . (int) $c['id']];
            if (count($row) === 2) {
                $buttons[] = $row;
                $row = [];
            }
        }
        if ($row !== []) {
            $buttons[] = $row;
        }
        $buttons[] = [['text' => '❌ Batal', 'callback_data' => 'ap_cancel']];

        $this->api->sendMessage($chatId, "Langkah 3/8 — Pilih *kategori* produk:", ['inline_keyboard' => $buttons]);
    }

    /** Tampilkan pilihan merek (brand) sebagai tombol inline, callback "ap_brand:<id>". */
    private function showAddProductBrands(int|string $chatId, int $tgUserId, int $userId, array $temp): void
    {
        $brands = CategoryBrandService::listBrands(true);
        if (empty($brands)) {
            $this->resetSession($tgUserId, $userId);
            $this->api->sendMessage($chatId, "❌ Belum ada brand. Tambahkan brand lewat API lebih dulu.");
            return;
        }

        $this->setSession($tgUserId, $userId, 'addprod_brand', [], $temp);

        $buttons = [];
        $row = [];
        foreach ($brands as $b) {
            $row[] = ['text' => (string) $b['name'], 'callback_data' => 'ap_brand:' . (int) $b['id']];
            if (count($row) === 2) {
                $buttons[] = $row;
                $row = [];
            }
        }
        if ($row !== []) {
            $buttons[] = $row;
        }
        $buttons[] = [['text' => '❌ Batal', 'callback_data' => 'ap_cancel']];

        $this->api->sendMessage($chatId, "Langkah 4/8 — Pilih *merek/brand*:", ['inline_keyboard' => $buttons]);
    }

    /** Ringkasan data produk baru + tombol "Simpan" (ap_save) dan "Batal". */
    private function sendAddProductSummary(int|string $chatId, array $temp): void
    {
        $text = "📋 *Ringkasan Produk Baru*\n\n"
            . "Nama: *{$temp['name']}*\n"
            . "SKU: `{$temp['sku']}`\n"
            . "Kategori: {$temp['category_name']}\n"
            . "Merek: {$temp['brand_name']}\n"
            . "Harga beli: " . Helper::formatRupiah((float) $temp['cost_price']) . "\n"
            . "Harga jual: " . Helper::formatRupiah((float) $temp['sell_price']) . "\n"
            . "Stok awal: *{$temp['stock']}*\n"
            . "Stok minimum: {$temp['min_stock']}\n\n"
            . "Simpan produk ini?";

        $this->api->sendMessage($chatId, $text, [
            'inline_keyboard' => [
                [
                    ['text' => '✅ Simpan', 'callback_data' => 'ap_save'],
                    ['text' => '❌ Batal', 'callback_data' => 'ap_cancel'],
                ],
            ],
        ]);
    }

    // -------------------------------------------------------------------
    // Edit produk (wizard)
    // -------------------------------------------------------------------

    /** Tampilkan hasil pencarian produk sebagai tombol pilihan untuk diedit. */
    private function showEditProductChoices(int|string $chatId, string $keyword): void
    {
        $rows = ProductService::searchForPos($keyword, 8);
        if (empty($rows)) {
            $this->api->sendMessage($chatId, "🔍 Produk `{$keyword}` tidak ditemukan. Coba nama/SKU lain atau lihat /produk.");
            return;
        }

        $buttons = [];
        foreach ($rows as $r) {
            $buttons[] = [[
                'text'          => '#' . (int) $r['id'] . ' ' . (string) $r['name'],
                'callback_data' => 'ep_pick:' . (int) $r['id'],
            ]];
        }
        $buttons[] = [['text' => '❌ Batal', 'callback_data' => 'ep_cancel']];

        $this->api->sendMessage($chatId, "Pilih produk yang ingin diedit:", ['inline_keyboard' => $buttons]);
    }

    /** Menu edit: tampilkan data produk + tombol field yang bisa diubah. */
    private function showEditProductMenu(int|string $chatId, array $p): void
    {
        $text = "✏️ *Edit Produk*\n\n"
            . "#{$p['id']} *{$p['name']}*\n"
            . "SKU: `{$p['sku']}`\n"
            . "Harga beli: " . Helper::formatRupiah((float) $p['cost_price']) . "\n"
            . "Harga jual: " . Helper::formatRupiah((float) $p['sell_price']) . "\n"
            . "Stok: *{$p['stock']} {$p['unit']}* (min {$p['min_stock']})\n\n"
            . "Pilih yang ingin diubah:";

        $this->api->sendMessage($chatId, $text, [
            'inline_keyboard' => [
                [
                    ['text' => '💰 Harga Jual', 'callback_data' => 'ep_field:sell'],
                    ['text' => '💵 Harga Beli', 'callback_data' => 'ep_field:cost'],
                ],
                [
                    ['text' => '📦 Stok', 'callback_data' => 'ep_field:stock'],
                    ['text' => '📉 Stok Minimum', 'callback_data' => 'ep_field:min'],
                ],
                [['text' => '📝 Nama Produk', 'callback_data' => 'ep_field:name']],
                [['text' => '❌ Batal', 'callback_data' => 'ep_cancel']],
            ],
        ]);
    }

    // -------------------------------------------------------------------
    // Hapus produk
    // -------------------------------------------------------------------

    /** Tampilkan hasil pencarian produk sebagai tombol pilihan untuk dihapus. */
    private function showDeleteProductChoices(int|string $chatId, string $keyword): void
    {
        $rows = ProductService::searchForPos($keyword, 8);
        if (empty($rows)) {
            $this->api->sendMessage($chatId, "🔍 Produk `{$keyword}` tidak ditemukan. Coba nama/ID/SKU lain atau lihat /produk.");
            return;
        }

        $buttons = [];
        foreach ($rows as $r) {
            $buttons[] = [[
                'text'          => '#' . (int) $r['id'] . ' ' . (string) $r['name'],
                'callback_data' => 'dp_pick:' . (int) $r['id'],
            ]];
        }
        $buttons[] = [['text' => '❌ Batal', 'callback_data' => 'dp_cancel']];

        $this->api->sendMessage($chatId, "Pilih produk yang ingin *dihapus*:", ['inline_keyboard' => $buttons]);
    }

    /** Tampilkan konfirmasi sebelum produk benar-benar dihapus (aksi permanen). */
    private function confirmDeleteProduct(int|string $chatId, int $productId): void
    {
        $p = ProductService::find($productId);
        if (!$p) {
            $this->api->sendMessage($chatId, "❌ Produk tidak ditemukan.");
            return;
        }

        $text = "🗑 *Konfirmasi Hapus Produk*\n\n"
            . "#{$p['id']} *{$p['name']}*\n"
            . "SKU: `{$p['sku']}`\n"
            . "Harga jual: " . Helper::formatRupiah((float) $p['sell_price']) . "\n"
            . "Stok: *{$p['stock']} {$p['unit']}*\n\n"
            . "Penghapusan *permanen*. Yakin?";

        $this->api->sendMessage($chatId, $text, [
            'inline_keyboard' => [
                [
                    ['text' => '🗑 Ya, Hapus', 'callback_data' => 'dp_confirm:' . $productId],
                    ['text' => '❌ Batal', 'callback_data' => 'dp_cancel'],
                ],
            ],
        ]);
    }

    /**
     * Proses input teks pada alur edit produk (nilai baru untuk field yang dipilih).
     * Perubahan stok memakai InventoryService agar tercatat di kartu stok;
     * field lain disimpan lewat ProductService::save().
     */
    private function handleEditProductStep(int|string $chatId, int $tgUserId, int $userId, string $text, array $session): void
    {
        $step = (string) ($session['current_step'] ?? 'idle');
        $temp = json_decode((string) ($session['temp_data_json'] ?? '{}'), true) ?: [];
        $text = trim($text);

        if ($step === 'editprod_search' || $step === 'editprod_pick') {
            if ($text === '') {
                $this->api->sendMessage($chatId, "⚠️ Ketik nomor ID, nama, atau SKU produk.");
                return;
            }
            $this->showEditProductChoices($chatId, $text);
            return;
        }

        if ($step !== 'editprod_input') {
            $this->resetSession($tgUserId, $userId);
            $this->api->sendMessage($chatId, "⚠️ Sesi edit produk berakhir. Ketik /editproduk untuk mulai lagi.");
            return;
        }

        $productId = (int) ($temp['edit_product_id'] ?? 0);
        $field = (string) ($temp['edit_field'] ?? '');
        $product = ProductService::find($productId);
        if (!$product) {
            $this->resetSession($tgUserId, $userId);
            $this->api->sendMessage($chatId, "❌ Produk tidak ditemukan. Ketik /editproduk untuk mulai lagi.");
            return;
        }

        try {
            if ($field === 'stock') {
                $newStock = $this->parseInt($text);
                if ($newStock === null) {
                    $this->api->sendMessage($chatId, "⚠️ Stok baru harus berupa angka 0 atau lebih.");
                    return;
                }
                $diff = $newStock - (int) $product['stock'];
                if ($diff === 0) {
                    $this->api->sendMessage($chatId, "ℹ️ Stok sudah *{$newStock}*, tidak ada perubahan. Ketik angka lain atau /batal.");
                    return;
                }
                InventoryService::adjustStock($productId, 'adjustment', $diff, 'Edit stok via bot', $userId, 'manual', null);
            } else {
                $merged = [
                    'sku'            => $product['sku'],
                    'barcode'        => $product['barcode'],
                    'name'           => $product['name'],
                    'category_id'    => $product['category_id'],
                    'brand_id'       => $product['brand_id'],
                    'cost_price'     => $product['cost_price'],
                    'sell_price'     => $product['sell_price'],
                    'min_stock'      => $product['min_stock'],
                    'unit'           => $product['unit'],
                    'description'    => $product['description'],
                    'status'         => $product['status'],
                    'existing_image' => $product['image_path'],
                ];

                if ($field === 'name') {
                    if (mb_strlen($text) < 2) {
                        $this->api->sendMessage($chatId, "⚠️ Nama produk minimal 2 karakter.");
                        return;
                    }
                    $merged['name'] = $text;
                } elseif ($field === 'sell' || $field === 'cost') {
                    $value = $this->parseNumber($text);
                    if ($value === null || ($field === 'sell' && $value <= 0)) {
                        $this->api->sendMessage($chatId, "⚠️ Harga harus berupa angka. Contoh: `45000`");
                        return;
                    }
                    $merged[$field === 'sell' ? 'sell_price' : 'cost_price'] = $value;
                } elseif ($field === 'min') {
                    $value = $this->parseInt($text);
                    if ($value === null) {
                        $this->api->sendMessage($chatId, "⚠️ Stok minimum harus berupa angka 0 atau lebih.");
                        return;
                    }
                    $merged['min_stock'] = $value;
                } else {
                    $this->resetSession($tgUserId, $userId);
                    $this->api->sendMessage($chatId, "⚠️ Jenis perubahan tidak dikenal. Ketik /editproduk.");
                    return;
                }

                ProductService::save($productId, $merged, null, $userId);
            }

            $fresh = ProductService::find($productId);
            $this->resetSession($tgUserId, $userId);
            $this->api->sendMessage(
                $chatId,
                "✅ *Produk diperbarui*\n\n"
                . "#{$fresh['id']} *{$fresh['name']}*\n"
                . "SKU: `{$fresh['sku']}`\n"
                . "Harga beli: " . Helper::formatRupiah((float) $fresh['cost_price']) . "\n"
                . "Harga jual: " . Helper::formatRupiah((float) $fresh['sell_price']) . "\n"
                . "Stok: *{$fresh['stock']} {$fresh['unit']}* (min {$fresh['min_stock']})\n\n"
                . "Ketik /editproduk untuk ubah lagi atau /produk untuk melihat daftar."
            );
        } catch (Throwable $e) {
            $this->api->sendMessage($chatId, "❌ Gagal menyimpan perubahan: " . $e->getMessage());
        }
    }

    /**
     * Router callback untuk alur admin produk (tambah, edit, hapus).
     * Setiap blok diawali pengecekan langkah session agar tombol lama tidak
     * bisa dipakai setelah sesi berubah.
     */
    private function handleProductAdminCallback(int|string $chatId, int $tgUserId, int $userId, string $data, array $session): void
    {
        $step = (string) ($session['current_step'] ?? 'idle');
        $temp = json_decode((string) ($session['temp_data_json'] ?? '{}'), true) ?: [];

        if ($data === 'ap_cancel' || $data === 'ep_cancel' || $data === 'dp_cancel') {
            $this->resetSession($tgUserId, $userId);
            $this->api->sendMessage($chatId, "❌ Dibatalkan.");
            return;
        }

        // --- tambah produk ---
        if (str_starts_with($data, 'ap_cat:')) {
            if ($step !== 'addprod_category') {
                $this->api->sendMessage($chatId, "⚠️ Sesi tambah produk sudah tidak aktif. Ketik /tambahproduk.");
                return;
            }
            $categoryId = (int) substr($data, 7);
            $category = Database::fetchOne('SELECT id, name FROM categories WHERE id = ? LIMIT 1', [$categoryId]);
            if (!$category) {
                $this->api->sendMessage($chatId, "❌ Kategori tidak ditemukan.");
                return;
            }
            $temp['category_id'] = $categoryId;
            $temp['category_name'] = (string) $category['name'];
            $this->showAddProductBrands($chatId, $tgUserId, $userId, $temp);
            return;
        }

        if (str_starts_with($data, 'ap_brand:')) {
            if ($step !== 'addprod_brand') {
                $this->api->sendMessage($chatId, "⚠️ Sesi tambah produk sudah tidak aktif. Ketik /tambahproduk.");
                return;
            }
            $brandId = (int) substr($data, 9);
            $brand = Database::fetchOne('SELECT id, name FROM brands WHERE id = ? LIMIT 1', [$brandId]);
            if (!$brand) {
                $this->api->sendMessage($chatId, "❌ Merek tidak ditemukan.");
                return;
            }
            $temp['brand_id'] = $brandId;
            $temp['brand_name'] = (string) $brand['name'];
            $this->setSession($tgUserId, $userId, 'addprod_cost', [], $temp);
            $this->api->sendMessage($chatId, "Langkah 5/8 — Ketik *harga beli* (angka, tanpa titik).\nContoh: `25000`");
            return;
        }

        if ($data === 'ap_save') {
            if ($step !== 'addprod_confirm') {
                $this->api->sendMessage($chatId, "⚠️ Sesi tambah produk sudah tidak aktif. Ketik /tambahproduk.");
                return;
            }

            $required = ['name', 'sku', 'category_id', 'brand_id', 'cost_price', 'sell_price', 'stock', 'min_stock'];
            foreach ($required as $key) {
                if (!isset($temp[$key]) || $temp[$key] === '') {
                    $this->api->sendMessage($chatId, "⚠️ Data belum lengkap ({$key}). Ketik /tambahproduk untuk mulai lagi.");
                    return;
                }
            }

            try {
                $newId = ProductService::save(null, [
                    'sku'         => (string) $temp['sku'],
                    'name'        => (string) $temp['name'],
                    'category_id' => (int) $temp['category_id'],
                    'brand_id'    => (int) $temp['brand_id'],
                    'cost_price'  => (float) $temp['cost_price'],
                    'sell_price'  => (float) $temp['sell_price'],
                    'stock'       => (int) $temp['stock'],
                    'min_stock'   => (int) $temp['min_stock'],
                    'unit'        => 'pcs',
                    'description' => '',
                    'status'      => 'active',
                ], null, $userId);

                $product = ProductService::find($newId);
                $this->resetSession($tgUserId, $userId);
                $this->api->sendMessage(
                    $chatId,
                    "✅ *Produk berhasil ditambahkan*\n\n"
                    . "#{$product['id']} *{$product['name']}*\n"
                    . "SKU: `{$product['sku']}`\n"
                    . "Harga jual: " . Helper::formatRupiah((float) $product['sell_price']) . "\n"
                    . "Stok: *{$product['stock']} pcs*\n\n"
                    . "Ketik /tambahproduk untuk menambah lagi atau /produk untuk melihat daftar."
                );
            } catch (Throwable $e) {
                $this->api->sendMessage($chatId, "❌ Gagal menyimpan produk: " . $e->getMessage());
            }
            return;
        }

        // --- edit produk ---
        if (str_starts_with($data, 'ep_pick:')) {
            $productId = (int) substr($data, 8);
            $product = ProductService::find($productId);
            if (!$product) {
                $this->api->sendMessage($chatId, "❌ Produk tidak ditemukan.");
                return;
            }
            $this->setSession($tgUserId, $userId, 'editprod_menu', [], ['edit_product_id' => $productId]);
            $this->showEditProductMenu($chatId, $product);
            return;
        }

        if (str_starts_with($data, 'ep_field:')) {
            if ($step !== 'editprod_menu') {
                $this->api->sendMessage($chatId, "⚠️ Sesi edit produk sudah tidak aktif. Ketik /editproduk.");
                return;
            }
            $field = substr($data, 9);
            if (!in_array($field, ['name', 'sell', 'cost', 'stock', 'min'], true)) {
                $this->api->sendMessage($chatId, "⚠️ Pilihan tidak valid.");
                return;
            }

            $productId = (int) ($temp['edit_product_id'] ?? 0);
            if ($productId <= 0) {
                $this->api->sendMessage($chatId, "⚠️ Produk tidak dikenal. Ketik /editproduk.");
                return;
            }

            $temp['edit_field'] = $field;
            $this->setSession($tgUserId, $userId, 'editprod_input', [], $temp);

            $prompts = [
                'name'  => "Ketik *nama baru* produk:",
                'sell'  => "Ketik *harga jual baru* (angka). Contoh: `45000`",
                'cost'  => "Ketik *harga beli baru* (angka). Contoh: `25000`",
                'stock' => "Ketik *jumlah stok baru* (total, bukan tambahan). Contoh: `20`",
                'min'   => "Ketik *stok minimum baru*. Contoh: `5`",
            ];
            $this->api->sendMessage($chatId, $prompts[$field] . "\n\n/batal untuk membatalkan.");
            return;
        }

        // --- hapus produk ---
        if (str_starts_with($data, 'dp_pick:')) {
            $this->confirmDeleteProduct($chatId, (int) substr($data, 8));
            return;
        }

        if (str_starts_with($data, 'dp_confirm:')) {
            $actor = Database::fetchOne('SELECT role FROM users WHERE id = ? LIMIT 1', [$userId]);
            if (!$actor || !in_array($actor['role'], ['owner', 'admin'], true)) {
                $this->api->sendMessage($chatId, "⛔ Hanya Owner/Admin yang dapat menghapus produk.");
                return;
            }

            $productId = (int) substr($data, 11);
            $product = ProductService::find($productId);
            if (!$product) {
                $this->resetSession($tgUserId, $userId);
                $this->api->sendMessage($chatId, "ℹ️ Produk sudah tidak ada di database.");
                return;
            }

            try {
                ProductService::delete($productId, $userId);
                $this->resetSession($tgUserId, $userId);
                $this->api->sendMessage(
                    $chatId,
                    "✅ *Produk dihapus*\n\n#{$product['id']} *{$product['name']}* (`{$product['sku']}`) sudah dihapus dari database.\n\nKetik /hapusproduk untuk menghapus produk lain atau /produk untuk melihat daftar."
                );
            } catch (Throwable $e) {
                $this->api->sendMessage(
                    $chatId,
                    "⚠️ *Tidak bisa dihapus*\n\n" . $e->getMessage() . "\n\nNonaktifkan produk ini saja?",
                    [
                        'inline_keyboard' => [
                            [['text' => '🚫 Nonaktifkan', 'callback_data' => 'dp_deactivate:' . $productId]],
                            [['text' => '❌ Batal', 'callback_data' => 'dp_cancel']],
                        ],
                    ]
                );
            }
            return;
        }

        if (str_starts_with($data, 'dp_deactivate:')) {
            // Pengecekan role juga dilakukan di sini agar tombol lama tidak bisa
            // dipakai oleh akun yang haknya sudah diturunkan/dinonaktifkan.
            $actor = Database::fetchOne('SELECT role FROM users WHERE id = ? LIMIT 1', [$userId]);
            if (!$actor || !in_array($actor['role'], ['owner', 'admin'], true)) {
                $this->api->sendMessage($chatId, "⛔ Hanya Owner/Admin yang dapat menonaktifkan produk.");
                return;
            }

            $productId = (int) substr($data, 14);
            $product = ProductService::find($productId);
            if (!$product) {
                $this->api->sendMessage($chatId, "❌ Produk tidak ditemukan.");
                return;
            }

            try {
                ProductService::save($productId, [
                    'sku'            => $product['sku'],
                    'barcode'        => $product['barcode'],
                    'name'           => $product['name'],
                    'category_id'    => $product['category_id'],
                    'brand_id'       => $product['brand_id'],
                    'cost_price'     => $product['cost_price'],
                    'sell_price'     => $product['sell_price'],
                    'min_stock'      => $product['min_stock'],
                    'unit'           => $product['unit'],
                    'description'    => $product['description'],
                    'status'         => 'inactive',
                    'existing_image' => $product['image_path'],
                ], null, $userId);

                $this->resetSession($tgUserId, $userId);
                $this->api->sendMessage(
                    $chatId,
                    "🚫 *Produk dinonaktifkan*\n\n#{$product['id']} *{$product['name']}* tidak akan muncul di daftar produk, pencarian, maupun transaksi.\n\nKetik /produk untuk melihat daftar produk aktif."
                );
            } catch (Throwable $e) {
                $this->api->sendMessage($chatId, "❌ Gagal menonaktifkan produk: " . $e->getMessage());
            }
            return;
        }

        $this->api->sendMessage($chatId, "⚠️ Aksi tidak dikenal.");
    }

    /**
     * Buat SKU acak (P- + 6 karakter hex). Dicoba maksimal 5 kali agar
     * tidak bentrok dengan SKU yang sudah ada; bila tetap gagal, pakai tanggal.
     */
    private function generateSku(): string
    {
        for ($i = 0; $i < 5; $i++) {
            $sku = 'P-' . strtoupper(bin2hex(random_bytes(3)));
            if (!Database::fetchOne('SELECT id FROM products WHERE sku = ? LIMIT 1', [$sku])) {
                return $sku;
            }
        }
        return 'P-' . date('ymdHis');
    }

    /**
     * Ubah input pengguna menjadi angka. Karakter selain digit dibuang,
     * jadi "Rp 45.000" tetap terbaca 45000. Null bila tidak ada angka.
     */
    private function parseNumber(string $input): ?float
    {
        $clean = preg_replace('/[^0-9]/', '', $input);
        if ($clean === null || $clean === '') {
            return null;
        }
        return (float) $clean;
    }

    /** Versi integer dari parseNumber(), dipakai untuk stok dan stok minimum. */
    private function parseInt(string $input): ?int
    {
        $number = $this->parseNumber($input);
        return $number === null ? null : (int) $number;
    }

    /**
     * Ambil session percakapan user. Bila belum ada, buat baris baru dengan
     * langkah "idle" (tidak sedang dalam wizard apa pun).
     */
    private function getSession(int $tgUserId, int $userId): array
    {
        $row = Database::fetchOne('SELECT * FROM bot_sessions WHERE telegram_user_id = ? LIMIT 1', [$tgUserId]);
        if (!$row) {
            Database::execute(
                'INSERT INTO bot_sessions (telegram_user_id, user_id, current_step, cart_json, temp_data_json) VALUES (?, ?, "idle", "[]", "{}")',
                [$tgUserId, $userId]
            );
            return ['telegram_user_id' => $tgUserId, 'user_id' => $userId, 'current_step' => 'idle', 'cart_json' => '[]', 'temp_data_json' => '{}'];
        }
        return $row;
    }

    /**
     * Simpan session. ON DUPLICATE KEY UPDATE = INSERT bila belum ada,
     * UPDATE bila barisnya sudah ada (dijamin oleh UNIQUE telegram_user_id).
     */
    private function setSession(int $tgUserId, int $userId, string $step, array $cart, array $temp): void
    {
        Database::execute(
            'INSERT INTO bot_sessions (telegram_user_id, user_id, current_step, cart_json, temp_data_json)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), current_step = VALUES(current_step), cart_json = VALUES(cart_json), temp_data_json = VALUES(temp_data_json)',
            [$tgUserId, $userId, $step, json_encode($cart, JSON_UNESCAPED_UNICODE), json_encode($temp, JSON_UNESCAPED_UNICODE)]
        );
    }

    /** Kembalikan session ke kondisi awal (dipakai /batal dan /menu). */
    private function resetSession(int $tgUserId, int $userId): void
    {
        $this->setSession($tgUserId, $userId, 'idle', [], []);
    }
}
