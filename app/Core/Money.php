<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Currency formatting and parsing helper for Toman (IRT) and Rial (IRR).
 */
final class Money
{
    public const CURRENCIES = [
        'IRT' => 'تومان',
        'IRR' => 'ریال',
    ];

    public static function isValidCurrency(string $code): bool
    {
        return array_key_exists(strtoupper($code), self::CURRENCIES);
    }

    public static function unitLabel(string $currencyCode = 'IRT'): string
    {
        return self::CURRENCIES[strtoupper($currencyCode)] ?? 'تومان';
    }

    public static function format(int|float|string $amount, string $currencyCode = 'IRT', bool $withUnit = true, bool $persianDigits = true): string
    {
        $intVal = (int) round((float) $amount);
        $formatted = number_format(abs($intVal), 0, '.', ',');
        if ($intVal < 0) {
            $formatted = '-' . $formatted;
        }
        if ($persianDigits) {
            $formatted = Digits::toPersian($formatted);
        }
        if (!$withUnit) {
            return $formatted;
        }
        return $formatted . ' ' . self::unitLabel($currencyCode);
    }

    /**
     * Parse a formatted amount (with commas and/or Persian digits) into an integer.
     */
    public static function parse(string|int|float|null $input): int
    {
        if ($input === null || $input === '') {
            return 0;
        }
        if (is_int($input)) {
            return $input;
        }
        if (is_float($input)) {
            return (int) round($input);
        }
        $latin = Digits::toLatin(trim($input));
        $negative = str_starts_with($latin, '-');
        $digits = preg_replace('/[^\d]/', '', $latin) ?? '';
        if ($digits === '') {
            return 0;
        }
        $val = (int) $digits;
        return $negative ? -$val : $val;
    }

    /**
     * Convert an integer amount into formal Persian words for printable A4 invoices.
     */
    public static function toWords(int $amount, ?string $currencyCode = null): string
    {
        $suffix = $currencyCode !== null ? ' ' . self::unitLabel($currencyCode) : '';
        if ($amount === 0) {
            return 'صفر' . $suffix;
        }

        $prefix = $amount < 0 ? 'منفی ' : '';
        $n = abs($amount);

        $ones = ['', 'یک', 'دو', 'سه', 'چهار', 'پنج', 'شش', 'هفت', 'هشت', 'نه'];
        $teens = ['ده', 'یازده', 'دوازده', 'سیزده', 'چهارده', 'پانزده', 'شانزده', 'هفده', 'هجده', 'نوزده'];
        $tens = ['', '', 'بیست', 'سی', 'چهل', 'پنجاه', 'شصت', 'هفتاد', 'هشتاد', 'نود'];
        $hundreds = ['', 'یکصد', 'دویست', 'سیصد', 'چهارصد', 'پانصد', 'ششصد', 'هفتصد', 'هشتصد', 'نهصد'];
        $scales = ['', 'هزار', 'میلیون', 'میلیارد', 'تریلیون'];

        $groups = [];
        $scaleIdx = 0;

        while ($n > 0) {
            $chunk = $n % 1000;
            if ($chunk > 0) {
                $parts = [];
                $h = intdiv($chunk, 100);
                $rem = $chunk % 100;
                if ($h > 0) {
                    $parts[] = $hundreds[$h];
                }
                if ($rem >= 10 && $rem <= 19) {
                    $parts[] = $teens[$rem - 10];
                } else {
                    $t = intdiv($rem, 10);
                    $o = $rem % 10;
                    if ($t > 0) {
                        $parts[] = $tens[$t];
                    }
                    if ($o > 0) {
                        $parts[] = $ones[$o];
                    }
                }
                $text = implode(' و ', $parts);
                $scale = $scales[$scaleIdx] ?? '';
                if ($scale !== '') {
                    $text .= ' ' . $scale;
                }
                array_unshift($groups, $text);
            }
            $n = intdiv($n, 1000);
            $scaleIdx++;
        }

        return $prefix . implode(' و ', $groups) . $suffix;
    }
}
