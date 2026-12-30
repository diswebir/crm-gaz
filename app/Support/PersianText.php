<?php
declare(strict_types=1);

namespace App\Support;

final class PersianText
{
    private const FA_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    private const AR_DIGITS = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];

    /** Convert ASCII/Arabic digits in a string to Persian digits (for display). */
    public static function toFa(string $text): string
    {
        $out = strtr($text, array_combine(range('0', '9'), self::FA_DIGITS));
        return strtr($out, array_combine(self::AR_DIGITS, self::FA_DIGITS));
    }

    /** Normalize Persian/Arabic digits to ASCII (for DB storage, parsing, search). */
    public static function toEn(string $text): string
    {
        $out = strtr($text, array_combine(self::FA_DIGITS, range('0', '9')));
        return strtr($out, array_combine(self::AR_DIGITS, range('0', '9')));
    }

    /** Number with Persian thousand separator, Persian digits. */
    public static function thousands(int $number): string
    {
        return self::toFa(number_format($number, 0, '.', '٬'));
    }

    /** Strip everything except digits and leading minus (after digit normalization). */
    public static function onlyNumber(string $text): string
    {
        $text = self::toEn($text);
        $text = str_replace(['٬', ',', ' ', "٬"], '', $text);
        $negative = str_starts_with(ltrim($text), '-');
        $digits = preg_replace('/\D/', '', $text) ?? '';
        return ($negative ? '-' : '') . $digits;
    }

    public static function normalizePhone(string $raw): string
    {
        $digits = preg_replace('/\D/', '', self::toEn($raw)) ?? '';
        // +98 / 0098 / 98 prefixes → leading 0
        if (str_starts_with($digits, '0098')) {
            $digits = '0' . substr($digits, 4);
        } elseif (str_starts_with($digits, '98') && strlen($digits) === 12) {
            $digits = '0' . substr($digits, 2);
        }
        return $digits;
    }

    public static function isValidIrPhone(string $phone): bool
    {
        $p = self::normalizePhone($phone);
        return (bool)preg_match('/^09\d{9}$/', $p);
    }

    /** Iranian national ID checksum validation (10 digits). */
    public static function isValidNationalId(?string $raw): bool
    {
        $id = preg_replace('/\D/', '', self::toEn((string)$raw)) ?? '';
        if (strlen($id) !== 10) {
            return false;
        }
        if (preg_match('/^(\d)\1{9}$/', $id)) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $sum += (int)$id[$i] * (10 - $i);
        }
        $remainder = $sum % 11;
        $check = (int)$id[9];
        return $remainder < 2 ? $check === $remainder : $check === (11 - $remainder);
    }
}
