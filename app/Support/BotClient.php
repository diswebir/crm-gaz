<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Thin adapter for Bale (first-class, reachable directly from Iran) and
 * Telegram (only via a custom Base URL/proxy per ADR-011).
 *
 * Transport is injectable so CI can exercise send logic without network.
 */
final class BotClient
{
    /** @return array{ok:bool,error?:string} */
    public static function send(string $provider, array $settings, string $text, ?callable $transport = null): array
    {
        [$url, $error] = self::endpoint($provider, $settings);
        if ($url === null) {
            return ['ok' => false, 'error' => $error ?? 'ربات تنظیم نشده است.'];
        }
        $chatIds = array_values(array_filter(array_map('trim', explode(',', (string)($settings['bot_chat_ids'] ?? ''))), static fn($v) => $v !== ''));
        if ($chatIds === []) {
            return ['ok' => false, 'error' => 'شناسهٔ گفتگو (chat_id) تنظیم نشده است.'];
        }
        if ($transport === null) {
            $transport = self::curlTransport();
        }
        foreach ($chatIds as $chatId) {
            $r = $transport($url, ['chat_id' => $chatId, 'text' => $text]);
            if (!is_array($r) || ($r['ok'] ?? false) !== true) {
                $msg = is_array($r) ? (string)($r['error'] ?? 'خطای نامشخص') : 'پاسخ نامعتبر';
                return ['ok' => false, 'error' => $msg];
            }
        }
        return ['ok' => true];
    }

    /**
     * @return array{0:?string,1:?string} [url, error]
     */
    public static function endpoint(string $provider, array $settings): array
    {
        if ($provider === 'bale') {
            $token = trim((string)($settings['bale_token'] ?? ''));
            if ($token === '') {
                return [null, 'توکن بله تنظیم نشده است.'];
            }
            $base = rtrim(trim((string)($settings['bale_base_url'] ?? '')), '/');
            if ($base === '') {
                $base = 'https://tapi.bale.ai';
            }
            return [$base . '/bot' . $token . '/sendMessage', null];
        }
        if ($provider === 'telegram') {
            $token = trim((string)($settings['telegram_token'] ?? ''));
            if ($token === '') {
                return [null, 'توکن تلگرام تنظیم نشده است.'];
            }
            $base = rtrim(trim((string)($settings['telegram_base_url'] ?? '')), '/');
            if ($base === '') {
                $base = 'https://api.telegram.org';
            }
            return [$base . '/bot' . $token . '/sendMessage', null];
        }
        return [null, 'ارائه‌دهندهٔ ربات نامعتبر است.'];
    }

    /**
     * Default curl transport (5s connect+total budget). Real network is only
     * exercised from HTTP contexts; tests inject a mock instead.
     */
    private static function curlTransport(): callable
    {
        return static function (string $url, array $fields): array {
            if (!function_exists('curl_init')) {
                return ['ok' => false, 'error' => 'افزونهٔ curl در PHP فعال نیست.'];
            }
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query($fields),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 5,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
            ]);
            $body = curl_exec($ch);
            $errno = curl_errno($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            if ($errno !== 0 || $body === false) {
                return ['ok' => false, 'error' => 'خطای شبکه در اتصال به ربات (curl #' . $errno . ').'];
            }
            $decoded = json_decode((string)$body, true);
            $apiOk = is_array($decoded) ? ($decoded['ok'] ?? null) : null;
            if ($code >= 200 && $code < 300 && $apiOk !== false) {
                return ['ok' => true];
            }
            $detail = is_array($decoded) ? (string)($decoded['description'] ?? '') : mb_substr((string)$body, 0, 140);
            return ['ok' => false, 'error' => 'خطای API ربات (HTTP ' . $code . ($detail !== '' ? ' — ' . $detail : '') . ')'];
        };
    }
}
