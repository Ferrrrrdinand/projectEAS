<?php
declare(strict_types=1);

class TelegramApi
{
    private string $token;
    private string $webhookSecret;
    private string $webhookUrl;

    public function __construct()
    {
        $cfg = require ROOT_PATH . '/config/telegram.php';
        $this->token         = (string) ($cfg['bot_token'] ?? '');
        $this->webhookSecret = (string) ($cfg['webhook_secret'] ?? '');
        $this->webhookUrl    = (string) ($cfg['webhook_url'] ?? '');
    }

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
            CURLOPT_TIMEOUT        => 15,
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            Logger::error('TelegramApi cURL error: ' . $err, ['method' => $method]);
            return ['ok' => false, 'description' => $err];
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : ['ok' => false, 'description' => 'Invalid JSON response'];
    }

    public function sendMessage(int|string $chatId, string $text, ?array $replyMarkup = null, string $parseMode = 'Markdown'): array
    {
        $payload = [
            'chat_id'    => $chatId,
            'text'       => $text,
            'parse_mode' => $parseMode,
        ];
        if ($replyMarkup !== null) {
            $payload['reply_markup'] = $replyMarkup;
        }
        return $this->request('sendMessage', $payload);
    }

    public function answerCallbackQuery(string $callbackQueryId, string $text = '', bool $showAlert = false): array
    {
        return $this->request('answerCallbackQuery', [
            'callback_query_id' => $callbackQueryId,
            'text'              => $text,
            'show_alert'        => $showAlert,
        ]);
    }

    public function setWebhook(): array
    {
        if ($this->webhookUrl === '') {
            return ['ok' => false, 'description' => 'TELEGRAM_WEBHOOK_URL belum diisi di .env'];
        }
        // callback_query wajib didaftarkan; tanpa ini Telegram tidak mengirim tombol inline.
        $params = [
            'url'             => $this->webhookUrl,
            'allowed_updates' => ['message', 'callback_query'],
        ];
        if ($this->webhookSecret !== '') {
            $params['secret_token'] = $this->webhookSecret;
        }
        return $this->request('setWebhook', $params);
    }
}
