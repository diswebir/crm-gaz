<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Registry of the 5 curated color palettes (FR-18) and supported theme modes (FR-15).
 */
final class Themes
{
    public const DEFAULT_PALETTE = 'pistachio';
    public const DEFAULT_MODE = 'light';
    public const MODES = ['light', 'dark', 'system'];

    /** @var array<string, array{slug:string, name_fa:string, description_fa:string, primary_hex:string, accent_hex:string, dark_hex:string}> */
    public const PALETTES = [
        'pistachio' => [
            'slug' => 'pistachio',
            'name_fa' => 'سبز پسته‌ای',
            'description_fa' => 'الهام از پسته تازه گز اصفهان',
            'primary_hex' => '#047857',
            'accent_hex' => '#B45309',
            'dark_hex' => '#10B981',
        ],
        'saffron' => [
            'slug' => 'saffron',
            'name_fa' => 'طلایی زعفرانی',
            'description_fa' => 'گرم، اصیل و لوکس',
            'primary_hex' => '#B45309',
            'accent_hex' => '#9A3412',
            'dark_hex' => '#F59E0B',
        ],
        'turquoise' => [
            'slug' => 'turquoise',
            'name_fa' => 'فیروزه‌ای اصفهان',
            'description_fa' => 'الهام از کاشی‌کاری ایرانی',
            'primary_hex' => '#0E7490',
            'accent_hex' => '#0369A1',
            'dark_hex' => '#22D3EE',
        ],
        'slate' => [
            'slug' => 'slate',
            'name_fa' => 'سرمه‌ای کلاسیک',
            'description_fa' => 'رسمی و مناسب فروش سازمانی',
            'primary_hex' => '#1E40AF',
            'accent_hex' => '#0F766E',
            'dark_hex' => '#60A5FA',
        ],
        'charcoal' => [
            'slug' => 'charcoal',
            'name_fa' => 'زغالی مینیمال',
            'description_fa' => 'ساده، مدرن و پرتضاد',
            'primary_hex' => '#18181B',
            'accent_hex' => '#52525B',
            'dark_hex' => '#F4F4F5',
        ],
    ];

    public static function isValidPalette(?string $slug): bool
    {
        return $slug !== null && array_key_exists($slug, self::PALETTES);
    }

    public static function isValidMode(?string $mode): bool
    {
        return $mode !== null && in_array($mode, self::MODES, true);
    }

    public static function sanitizePalette(?string $slug, string $fallback = self::DEFAULT_PALETTE): string
    {
        return self::isValidPalette($slug) ? (string) $slug : $fallback;
    }

    public static function sanitizeMode(?string $mode, string $fallback = self::DEFAULT_MODE): string
    {
        return self::isValidMode($mode) ? (string) $mode : $fallback;
    }

    /** @return array<int, array{slug:string, name_fa:string, description_fa:string, primary_hex:string, accent_hex:string, dark_hex:string}> */
    public static function all(): array
    {
        return array_values(self::PALETTES);
    }
}
