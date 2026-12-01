<?php
declare(strict_types=1);

class BotHandler
{
    private TelegramApi $api;

    public function __construct()
    {
        $this->api = new TelegramApi();
    }

    public function handle(array $update): void
    {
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

        // Validasi pengguna terdaftar berdasarkan telegram_user_id
        $user = Database::fetchOne(
            'SELECT id, name, username, role, is_active FROM users WHERE telegram_user_id = ? LIMIT 1',
            [$tgUserId]
        );

        if (!$user || (int) $user['is_active'] !== 1) {
            $this->api->sendMessage(
                $chatId,
                "⛔ *Akses Ditolak*\nAkun Telegram Anda (`{$tgUserId}`) belum terdaftar atau tidak aktif.\nHubungi Owner/Admin untuk mengaitkan Telegram User ID Anda di menu *Manajemen Pengguna*."
            );
            return;
        }

        $userId = (int) $user['id'];
        $role   = $user['role'];
        $session = $this->getSession($tgUserId, $userId);

        // Normalisasi tombol Reply Keyboard
        $mapButtons = [
            '🛒 Transaksi Baru' => '/jual',
            '🔍 Cari Produk'    => '/produk',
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
            $this->api->sendMessage($chatId, "❌ Proses transaksi dibatalkan dan keranjang dikosongkan.\nKetik /menu untuk kembali.");
            return;
        }

        if (str_starts_with($text, '/produk')) {
            $kw = trim(substr($text, 7));
            if ($kw === '') {
                $this->setSession($tgUserId, $userId, 'quick_search_product', [], []);
                $this->api->sendMessage($chatId, "🔍 Ketik nama produk, SKU, atau barcode yang ingin dicari:");
            } else {
                $this->sendProductSearch($chatId, $kw, false);
            }
            return;
        }

        if ($text === '/stok') {
            $this->sendLowStockReport($chatId);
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
            $this->api->sendMessage($chatId, "🛒 *Transaksi POS Baru*\nKetik *nama produk, SKU, atau barcode* untuk mencari barang (atau /batal):");
            return;
        }

        // Callback Inline Keyboard untuk alur POS
        if ($isCallback) {
            $this->handleCallback($chatId, $tgUserId, $userId, $text, $session);
            return;
        }

        // State Machine teks input
        $step = $session['current_step'] ?? 'idle';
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

    private function handleCallback(int|string $chatId, int $tgUserId, int $userId, string $data, array $session): void
    {
        $cart = json_decode($session['cart_json'] ?? '[]', true) ?: [];

        if (str_starts_with($data, 'pick_prod:')) {
            $productId = (int) substr($data, 10);
            $product = ProductService::find($productId);
            if (!$product || $product['status'] !== 'active' || (int) $product['stock'] <= 0) {
                $this->api->sendMessage($chatId, "⚠️ Produk tidak tersedia atau stok habis.");
                return;
            }
            $this->setSession($tgUserId, $userId, 'pos_input_qty', $cart, ['selected_product_id' => $productId]);
            $this->api->sendMessage(
                $chatId,
                "📦 *{$product['name']}*\nHarga: " . Helper::formatRupiah($product['sell_price']) . "\nStok tersedia: *{$product['stock']} {$product['unit']}*\n\nMasukkan *jumlah beli* (angka):"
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

    private function sendMainMenu(int|string $chatId, array $user): void
    {
        $storeName = Helper::getSetting('store_name', 'Sparepart Store');
        $text = "🖥️ *{$storeName} — Bot Kasir*\nHalo, *{$user['name']}* (Role: `{$user['role']}`)\n\nPilih menu di bawah atau gunakan perintah:\n• /jual — Transaksi POS baru\n• /produk — Cari produk\n• /stok — Cek stok menipis\n• /laporan — Ringkasan harian\n• /batal — Batalkan transaksi";

        $this->api->sendMessage($chatId, $text, [
            'keyboard'          => [
                [['text' => '🛒 Transaksi Baru'], ['text' => '🔍 Cari Produk']],
                [['text' => '📦 Cek Stok'], ['text' => '📊 Laporan']],
                [['text' => '❌ Batal']],
            ],
            'resize_keyboard'   => true,
            'one_time_keyboard' => false,
        ]);
    }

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
            $lines[] = "• *{$p['name']}* (`{$p['sku']}`)\n  Harga: " . Helper::formatRupiah($p['sell_price']) . " | Stok: *{$p['stock']}*";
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

    private function sendLowStockReport(int|string $chatId): void
    {
        $rows = ProductService::list(['low_stock' => true, 'status' => 'active', 'limit' => 15]);
        if (empty($rows)) {
            $this->api->sendMessage($chatId, "✅ Semua stok produk aman di atas batas minimum.");
            return;
        }
        $lines = ["⚠️ *Daftar Produk Stok Menipis:*"];
        foreach ($rows as $r) {
            $lines[] = "• *{$r['name']}* (`{$r['sku']}`) — Stok: *{$r['stock']}* (Min: {$r['min_stock']})";
        }
        $this->api->sendMessage($chatId, implode("\n", $lines));
    }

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

    private function setSession(int $tgUserId, int $userId, string $step, array $cart, array $temp): void
    {
        Database::execute(
            'INSERT INTO bot_sessions (telegram_user_id, user_id, current_step, cart_json, temp_data_json)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), current_step = VALUES(current_step), cart_json = VALUES(cart_json), temp_data_json = VALUES(temp_data_json)',
            [$tgUserId, $userId, $step, json_encode($cart, JSON_UNESCAPED_UNICODE), json_encode($temp, JSON_UNESCAPED_UNICODE)]
        );
    }

    private function resetSession(int $tgUserId, int $userId): void
    {
        $this->setSession($tgUserId, $userId, 'idle', [], []);
    }
}
