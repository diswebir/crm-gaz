<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Crypto;
use App\Core\Exceptions\ValidationException;
use App\Core\Request;
use App\Repositories\BotLogRepository;
use App\Repositories\JobRepository;

/**
 * Bale (primary) and Telegram (direct, optional custom_base_url, NO proxy) bot notification service (FR-17).
 * Tokens are encrypted at rest with AES-256-GCM via Crypto.
 */
final class BotNotificationService
{
    public const BALE_DEFAULT_BASE = 'https://tapi.bale.ai';
    public const TELEGRAM_DEFAULT_BASE = 'https://api.telegram.org';

    /** @var callable(string, array<string, mixed>):array{ok:bool, status:int, body:string, error:?string} */
    private $transport;

    public function __construct(
        private readonly SettingService $settings,
        private readonly Crypto $crypto,
        private readonly JobRepository $jobs,
        private readonly BotLogRepository $logs,
        private readonly AuditLogger $audit,
        ?callable $transport = null
    ) {
        $this->transport = $transport ?? fn(string $url, array $payload): array => $this->curlPostJson($url, $payload);
    }

    /** @return array<string, mixed> */
    public function getConfigMasked(): array
    {
        return [
            'bale' => [
                'enabled' => $this->settings->getString('bot_bale_enabled', '0') === '1',
                'has_token' => $this->settings->getString('bot_bale_token_enc', '') !== '',
                'chat_id' => $this->settings->getString('bot_bale_chat_id', ''),
                'base_url' => $this->settings->getString('bot_bale_base_url', self::BALE_DEFAULT_BASE),
            ],
            'telegram' => [
                'enabled' => $this->settings->getString('bot_telegram_enabled', '0') === '1',
                'has_token' => $this->settings->getString('bot_telegram_token_enc', '') !== '',
                'chat_id' => $this->settings->getString('bot_telegram_chat_id', ''),
                'base_url' => $this->settings->getString('bot_telegram_base_url', self::TELEGRAM_DEFAULT_BASE),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $data
     */
    public function saveConfig(array $actor, array $data, ?Request $request = null): void
    {
        $updates = [];
        foreach (['bale' => self::BALE_DEFAULT_BASE, 'telegram' => self::TELEGRAM_DEFAULT_BASE] as $prov => $defaultBase) {
            $enabled = in_array((string) ($data[$prov . '_enabled'] ?? '0'), ['1', 'true', 'on'], true) ? '1' : '0';
            $chatId = trim((string) ($data[$prov . '_chat_id'] ?? ''));
            $baseUrl = rtrim(trim((string) ($data[$prov . '_base_url'] ?? $defaultBase)), '/');
            if ($baseUrl === '') {
                $baseUrl = $defaultBase;
            }
            if (!$this->isSafeBotBaseUrl($baseUrl)) {
                throw new ValidationException([$prov . '_base_url' => ['آدرس API نامعتبر یا ناامن است (تنها HTTPS عمومی مجاز است).']]);
            }
            $updates["bot_{$prov}_enabled"] = $enabled;
            $updates["bot_{$prov}_chat_id"] = $chatId;
            $updates["bot_{$prov}_base_url"] = $baseUrl;

            $token = trim((string) ($data[$prov . '_token'] ?? ''));
            if ($token !== '') {
                $updates["bot_{$prov}_token_enc"] = $this->crypto->encrypt($token);
            }
        }

        $this->settings->setMany($updates);
        $this->audit->log($actor, 'bots.config_updated', 'setting', null, null, [
            'bale_enabled' => $updates['bot_bale_enabled'],
            'telegram_enabled' => $updates['bot_telegram_enabled'],
        ], $request);
    }

    public function enqueueMessage(string $provider, string $text, string $eventType = 'notification', ?string $chatIdOverride = null): int
    {
        $prov = $provider === 'telegram' ? 'telegram' : 'bale';
        $chatId = $chatIdOverride ?: $this->settings->getString("bot_{$prov}_chat_id", '');
        return $this->jobs->enqueue('bot.send_message', [
            'provider' => $prov,
            'chat_id' => $chatId,
            'text' => $text,
            'event_type' => $eventType,
        ]);
    }

    public function enqueueForEnabled(string $eventType, string $text): int
    {
        $count = 0;
        foreach (['bale', 'telegram'] as $prov) {
            if ($this->settings->getString("bot_{$prov}_enabled", '0') === '1'
                && $this->settings->getString("bot_{$prov}_token_enc", '') !== ''
                && $this->settings->getString("bot_{$prov}_chat_id", '') !== '') {
                $this->enqueueMessage($prov, $text, $eventType);
                $count++;
            }
        }
        return $count;
    }

    /**
     * Execute actual delivery for a queued message and write an audit entry to bot_logs.
     *
     * @return array{ok:bool, error:?string}
     */
    public function deliverNow(string $provider, string $chatId, string $text, string $eventType = 'notification', ?int $jobId = null): array
    {
        $prov = $provider === 'telegram' ? 'telegram' : 'bale';
        $enc = $this->settings->getString("bot_{$prov}_token_enc", '');
        $defaultBase = $prov === 'telegram' ? self::TELEGRAM_DEFAULT_BASE : self::BALE_DEFAULT_BASE;
        $baseUrl = rtrim($this->settings->getString("bot_{$prov}_base_url", $defaultBase), '/');
        if ($baseUrl === '') {
            $baseUrl = $defaultBase;
        }
        $preview = mb_substr($text, 0, 200);

        if ($enc === '' || $chatId === '') {
            $err = 'توکن یا شناسه چت (Chat ID) تنظیم نشده است.';
            $this->logs->log($prov, $eventType, $chatId, 'failed', null, $preview, $err, $jobId);
            return ['ok' => false, 'error' => $err];
        }
        if (!$this->isSafeBotBaseUrl($baseUrl)) {
            $err = 'آدرس پایه ربات نامعتبر است.';
            $this->logs->log($prov, $eventType, $chatId, 'failed', null, $preview, $err, $jobId);
            return ['ok' => false, 'error' => $err];
        }

        try {
            $token = $this->crypto->decrypt($enc);
        } catch (\Throwable $e) {
            $err = 'خطا در رمزگشایی توکن ربات.';
            $this->logs->log($prov, $eventType, $chatId, 'failed', null, $preview, $err, $jobId);
            return ['ok' => false, 'error' => $err];
        }

        $url = "{$baseUrl}/bot{$token}/sendMessage";
        try {
            $res = ($this->transport)($url, ['chat_id' => $chatId, 'text' => $text]);
        } catch (\Throwable $e) {
            // P3-T03 hardening: a throwing transport must never leak the token-bearing
            // URL into bot_logs or jobs.last_error via the queue worker's catch-all.
            $safeErr = str_replace($token, '[REDACTED]', $e->getMessage());
            $this->logs->log($prov, $eventType, $chatId, 'failed', null, $preview, $safeErr, $jobId);
            return ['ok' => false, 'error' => $safeErr];
        }

        if ($res['ok']) {
            $this->logs->log($prov, $eventType, $chatId, 'sent', $res['status'], $preview, null, $jobId);
            return ['ok' => true, 'error' => null];
        }

        // Scrub token from any error message before storing
        $safeErr = str_replace($token, '[REDACTED]', (string) ($res['error'] ?: $res['body'] ?: 'HTTP error'));
        $this->logs->log($prov, $eventType, $chatId, 'failed', $res['status'], $preview, $safeErr, $jobId);
        return ['ok' => false, 'error' => $safeErr];
    }

    /** SSRF protection for custom_base_url (HTTPS only, blocks private/loopback/link-local). */
    public function isSafeBotBaseUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return false;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }
        return true;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok:bool, status:int, body:string, error:?string}
     */
    private function curlPostJson(string $url, array $payload): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'افزونه cURL در PHP فعال نیست.'];
        }
        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'خطا در مقداردهی cURL.'];
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8'],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body = curl_exec($ch);
        $err = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false) {
            return ['ok' => false, 'status' => $status, 'body' => '', 'error' => $err ?: 'خطای شبکه'];
        }
        $decoded = json_decode((string) $body, true);
        $ok = $status >= 200 && $status < 300 && is_array($decoded) && !empty($decoded['ok']);
        return [
            'ok' => $ok,
            'status' => $status,
            'body' => mb_substr((string) $body, 0, 500),
            'error' => $ok ? null : (is_array($decoded) ? (string) ($decoded['description'] ?? 'API error') : 'HTTP ' . $status),
        ];
    }
}
