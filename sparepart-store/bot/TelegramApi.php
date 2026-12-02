<?php
/**
 * TelegramApi.php — Pembungkus (wrapper) pemanggilan Telegram Bot API.
 *
 * Telegram Bot API adalah layanan HTTP: kita mengirim POST ke
 * https://api.telegram.org/bot<TOKEN>/<method> dengan body JSON, lalu
 * menerima balasan JSON. Semua method di kelas ini memakai request().
 *
 * Method yang dipakai aplikasi:
 *   - sendMessage           : mengirim pesan teks + tombol (reply/inline keyboard)
 *   - answerCallbackQuery   : memberi tahu Telegram bahwa klik tombol sudah diproses
 *   - setWebhook            : mendaftarkan URL webhook bot
 */

declare(strict_types=1);

class TelegramApi
{
    /** Token bot dari @BotFather. */
    private string $token;
    /** Kunci rahasia untuk memverifikasi bahwa request benar dari Telegram. */
    private string $webhookSecret;
    /** URL publik endpoint webhook.php. */
    private string $webhookUrl;

    /** Saat objek dibuat, konfigurasi dibaca dari config/telegram.php (.env). */
    public function __construct()
    {
        $cfg = require ROOT_PATH . '/config/telegram.php';
        $this->token         = (string) ($cfg['bot_token'] ?? '');
        $this->webhookSecret = (string) ($cfg['webhook_secret'] ?? '');
        $this->webhookUrl    = (string) ($cfg['webhook_url'] ?? '');
    }

    /**
     * Kirim request HTTP POST ke Telegram dan kembalikan hasil JSON-nya.
     *
     * cURL dipakai karena mendukung timeout, header kustom, dan POST JSON.
     * CURLOPT_RETURNTRANSFER = true agar hasilnya dikembalikan (bukan langsung dicetak).
     */
    public function request(string $method, array $params = []): array
    {
        if ($this->token === '') {
            return ['ok' => false, 'description' => 'TELEGRAM_BOT_TOKEN belum dikonfigurasi di .env'];
        }

        $url = "https://api.telegram.org/bot{$this->token}/{$method}";
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode($params, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT        => 15, // jangan menggantung lebih dari 15 detik
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);

        // Gagal koneksi (server Telegram tidak terjangkau / timeout).
        if ($raw === false) {
            Logger::error('TelegramApi cURL error: ' . $err, ['method' => $method]);
            return ['ok' => false, 'description' => $err];
        }

        // Ubah JSON balasan menjadi array PHP.
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : ['ok' => false, 'description' => 'Invalid JSON response'];
    }

    /**
     * Kirim pesan teks.
     *
     * @param int|string   $chatId      ID chat tujuan
     * @param string       $text        Isi pesan (boleh Markdown)
     * @param array|null   $replyMarkup Tombol: ['inline_keyboard' => [...]] atau ['keyboard' => [...]]
     * @param string       $parseMode   'Markdown' atau 'HTML'
     */
    public function sendMessage(int|string $chatId, string $text, ?array $replyMarkup = null, string $parseMode = 'Markdown'): array
    {
        $payload = [
            'chat_id'    => $chatId,
            'text'       => $text,
            'parse_mode' => $parseMode,
        ];

        // reply_markup hanya dikirim bila memang ada tombol.
        if ($replyMarkup !== null) {
            $payload['reply_markup'] = $replyMarkup;
        }

        $result = $this->request('sendMessage', $payload);

        // Jaring pengaman: nama pengguna/produk bisa mengandung karakter Markdown
        // (mis. underscore pada username Telegram) yang membuat Telegram menolak
        // pesan dengan error "can't parse entities". Bila itu terjadi, pesan
        // dikirim ulang sebagai teks biasa agar pengguna tetap menerima balasan.
        if (($result['ok'] ?? true) === false
            && str_contains((string) ($result['description'] ?? ''), 'parse entities')) {
            unset($payload['parse_mode']);
            $result = $this->request('sendMessage', $payload);
        }

        return $result;
    }

    /**
     * Jawab klik tombol inline.
     *
     * Wajib dipanggil agar indikator loading pada tombol berhenti.
     * $showAlert = true menampilkan popup, false hanya notifikasi singkat.
     */
    public function answerCallbackQuery(string $callbackQueryId, string $text = '', bool $showAlert = false): array
    {
        return $this->request('answerCallbackQuery', [
            'callback_query_id' => $callbackQueryId,
            'text'              => $text,
            'show_alert'        => $showAlert,
        ]);
    }

    /**
     * Daftarkan URL webhook ke Telegram.
     *
     * PENTING: `allowed_updates` harus memuat "callback_query". Bila hanya
     * "message", Telegram tidak akan meneruskan klik tombol inline sehingga
     * tombol terlihat mati.
     */
    public function setWebhook(): array
    {
        if ($this->webhookUrl === '') {
            return ['ok' => false, 'description' => 'TELEGRAM_WEBHOOK_URL belum diisi di .env'];
        }

        $params = [
            'url'             => $this->webhookUrl,
            'allowed_updates' => ['message', 'callback_query'],
        ];

        // secret_token membuat Telegram mengirim header verifikasi di setiap request.
        if ($this->webhookSecret !== '') {
            $params['secret_token'] = $this->webhookSecret;
        }

        return $this->request('setWebhook', $params);
    }
}
