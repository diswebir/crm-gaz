<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Money is stored as integer units of the configured currency (Toman by default).
 * No automatic currency conversion ever happens — the unit label comes from settings.
 */
final class Money
{
    public static function unitLabel(): string
    {
        $unit = strtoupper((string)Settings::get('currency', 'TOMAN'));
        return $unit === 'RIAL' ? 'ریال' : 'تومان';
    }

    public static function format(int $amount, ?string $unit = null, bool $withUnit = true): string
    {
        $unit = $unit ?? self::unitLabel();
        $abs = abs($amount);
        $formatted = PersianText::toFa(number_format($abs, 0, '.', '٬'));
        $sign = $amount < 0 ? '-' : '';
        return $withUnit ? "{$sign}{$formatted} {$unit}" : "{$sign}{$formatted}";
    }

    /** Parse user input like "۱٬۲۵۰٬۰۰۰" or "1250000" into int. */
    public static function parse(mixed $input): int
    {
        $text = PersianText::onlyNumber((string)$input);
        if ($text === '' || $text === '-') {
            return 0;
        }
        return (int)$text;
    }
}
