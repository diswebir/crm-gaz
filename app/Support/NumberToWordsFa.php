<?php
declare(strict_types=1);

namespace App\Support;

/** Converts non-negative integers to Persian words, e.g. «یک میلیارد و دویست میلیون تومان». */
final class NumberToWordsFa
{
    private const ONES = ['', 'یک', 'دو', 'سه', 'چهار', 'پنج', 'شش', 'هفت', 'هشت', 'نه'];
    private const TEENS = ['ده', 'یازده', 'دوازده', 'سیزده', 'چهارده', 'پانزده', 'شانزده', 'هفده', 'هجده', 'نوزده'];
    private const TENS = ['', '', 'بیست', 'سی', 'چهل', 'پنجاه', 'شصت', 'هفتاد', 'هشتاد', 'نود'];
    private const HUNDREDS = ['', 'یکصد', 'دویست', 'سیصد', 'چهارصد', 'پانصد', 'ششصد', 'هفتصد', 'هشتصد', 'نهصد'];
    private const SCALES = ['', 'هزار', 'میلیون', 'میلیارد'];

    public static function convert(int $number): string
    {
        if ($number === 0) {
            return 'صفر';
        }
        $number = abs($number);
        $chunks = [];
        while ($number > 0) {
            $chunks[] = $number % 1000;
            $number = intdiv($number, 1000);
        }
        $parts = [];
        foreach ($chunks as $i => $chunk) {
            if ($chunk === 0) {
                continue;
            }
            $words = self::threeDigits($chunk);
            $scale = self::SCALES[$i] ?? '';
            $parts[] = trim($words . ' ' . $scale);
        }
        return implode(' و ', array_reverse($parts));
    }

    public static function convertWithUnit(int $number, string $unit): string
    {
        return trim(self::convert($number) . ' ' . $unit);
    }

    private static function threeDigits(int $n): string
    {
        $out = [];
        $hundred = intdiv($n, 100);
        $rest = $n % 100;
        if ($hundred > 0) {
            $out[] = self::HUNDREDS[$hundred];
        }
        if ($rest >= 20) {
            $ten = intdiv($rest, 10);
            $one = $rest % 10;
            $out[] = self::TENS[$ten] . ($one > 0 ? ' و ' . self::ONES[$one] : '');
        } elseif ($rest >= 10) {
            $out[] = self::TEENS[$rest - 10];
        } elseif ($rest > 0) {
            $out[] = self::ONES[$rest];
        }
        return implode(' و ', $out);
    }
}
