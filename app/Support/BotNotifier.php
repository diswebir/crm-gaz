<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Builds Persian notifications and enqueues them for the bot queue (FR-17).
 * Silently no-ops when the bot is disabled/unconfigured — pages must never
 * fail because of notifications.
 */
final class BotNotifier
{
    public static function isConfigured(?array $settings = null): bool
    {
        $s = $settings ?? Settings::all();
        if (($s['bot_enabled'] ?? '0') !== '1') {
            return false;
        }
        $provider = (string)($s['bot_provider'] ?? 'bale');
        $token = $provider === 'telegram' ? ($s['telegram_token'] ?? '') : ($s['bale_token'] ?? '');
        return trim((string)$token) !== '' && trim((string)($s['bot_chat_ids'] ?? '')) !== '';
    }

    private static function enabled(?array $settings = null): array
    {
        $s = $settings ?? Settings::all();
        return [$s, self::isConfigured($s)];
    }

    public static function customerCreated(array $customer, string $userName): void
    {
        [$s, $ok] = self::enabled();
        if (!$ok || ($s['bot_notify_customer'] ?? '0') !== '1') {
            return;
        }
        $channelFa = ['in_person' => 'فروشگاه حضوری', 'online' => 'فروش اینترنتی', 'b2b' => 'سازمانی'];
        $text = "🆕 مشتری جدید ثبـت شد\n"
            . "نام: {$customer['full_name']} — {$customer['phone']}\n"
            . "کانال: " . ($channelFa[$customer['channel'] ?? ''] ?? ($customer['channel'] ?? '—')) . "\n"
            . "فروشنده: {$userName}\n"
            . 'زمان: ' . Jalali::format(Clock::nowUtcString(), 'datetime');
        Jobs::enqueue('bot.send', ['provider' => (string)($s['bot_provider'] ?? 'bale'), 'text' => $text]);
    }

    public static function invoiceCreated(array $invoice, string $customerName, string $userName, string $grandTotalFormatted): void
    {
        [$s, $ok] = self::enabled();
        if (!$ok || ($s['bot_notify_invoice'] ?? '0') !== '1') {
            return;
        }
        $text = "🧾 فاکتور جدید\n"
            . "شماره: {$invoice['number']}\n"
            . "مشتری: {$customerName}\n"
            . "مبلغ: {$grandTotalFormatted}\n"
            . "فروشنده: {$userName}\n"
            . 'زمان: ' . Jalali::format(Clock::nowUtcString(), 'datetime');
        Jobs::enqueue('bot.send', ['provider' => (string)($s['bot_provider'] ?? 'bale'), 'text' => $text]);
    }

    /** Used by the cron digest (ENH-04) for checks/installments due soon. */
    public static function dueDigest(string $text): void
    {
        [$s, $ok] = self::enabled();
        if (!$ok) {
            return;
        }
        Jobs::enqueue('bot.send', ['provider' => (string)($s['bot_provider'] ?? 'bale'), 'text' => $text]);
    }
}
