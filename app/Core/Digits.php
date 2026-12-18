<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Persian/Arabic digit normalization and Iranian phone/identifier cleanup helpers.
 */
final class Digits
{
    private const PERSIAN = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    private const ARABIC  = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
    private const LATIN   = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

    public static function toLatin(string $value): string
    {
        $value = str_replace(self::PERSIAN, self::LATIN, $value);
        $value = str_replace(self::ARABIC, self::LATIN, $value);
        // Normalize Persian/Arabic decimal & thousand separators when present
        return str_replace(['٫', '٬', '،'], ['.', '', ''], $value);
    }

    public static function toPersian(string|int|float $value): string
    {
        return str_replace(self::LATIN, self::PERSIAN, (string) $value);
    }

    /**
     * Normalize Persian/Arabic Yeh & Kaf variants for consistent searching & storage.
     */
    public static function normalizePersianText(string $value): string
    {
        return str_replace(['ي', 'ك', 'ة', 'أ', 'إ'], ['ی', 'ک', 'ه', 'ا', 'ا'], $value);
    }

    /**
     * Normalize Iranian mobile numbers (+989..., 00989..., 989..., 9...) to 09xxxxxxxxx.
     * Returns null when the input is not a valid Iranian mobile number.
     */
    public static function normalizeMobile(string $value): ?string
    {
        $latin = self::toLatin(trim($value));
        $digits = preg_replace('/\D+/', '', $latin) ?? '';

        if (str_starts_with($digits, '0098') && strlen($digits) === 14) {
            $digits = '0' . substr($digits, 4);
        } elseif (str_starts_with($digits, '98') && strlen($digits) === 12) {
            $digits = '0' . substr($digits, 2);
        } elseif (str_starts_with($digits, '9') && strlen($digits) === 10) {
            $digits = '0' . $digits;
        }

        if (preg_match('/^09\d{9}$/', $digits) === 1) {
            return $digits;
        }

        return null;
    }

    /**
     * Normalize any phone number (mobile or landline) for duplicate checks.
     */
    public static function normalizePhone(string $value): string
    {
        $mobile = self::normalizeMobile($value);
        if ($mobile !== null) {
            return $mobile;
        }

        $latin = self::toLatin(trim($value));
        $digits = preg_replace('/\D+/', '', $latin) ?? '';

        if (str_starts_with($digits, '0098') && strlen($digits) >= 12) {
            $digits = '0' . substr($digits, 4);
        } elseif (str_starts_with($digits, '98') && strlen($digits) >= 10 && !str_starts_with($digits, '980')) {
            $digits = '0' . substr($digits, 2);
        }

        return $digits;
    }

    public static function onlyDigits(string $value): string
    {
        return preg_replace('/\D+/', '', self::toLatin($value)) ?? '';
    }
}
