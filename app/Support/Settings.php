<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Database;

/**
 * Key/value application settings stored in the `settings` table.
 * Safe to call before the table exists (setup) — returns built-in defaults.
 */
final class Settings
{
    /** @var array<string,string|null>|null */
    private static ?array $cache = null;

    private const DEFAULTS = [
        'currency'           => 'TOMAN',
        'tax_rate_default'   => '10',
        'invoice_prefix'     => 'INV',
        'default_theme'      => 'pistachio',
        'default_mode'       => 'light',
        'wizard_completed'   => '0',
        'brand_name'         => '',
        'brand_tagline'      => '',
        'brand_phone'        => '',
        'brand_address'      => '',
        'brand_site'         => '',
        'brand_invoice_header' => '',
        'brand_invoice_footer' => 'با تشکر از انتخاب شما',
        'brand_receipt_thanks' => 'با تشکر از خرید شما',
    ];

    /** @return array<string,string> */
    public static function all(): array
    {
        if (self::$cache === null) {
            $cache = self::DEFAULTS;
            try {
                foreach (Database::all('SELECT `key`, `value` FROM settings') as $row) {
                    $cache[$row['key']] = $row['value'];
                }
            } catch (\Throwable) {
                // Table not migrated yet (setup phase).
            }
            self::$cache = $cache;
        }
        return self::$cache;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::all();
        return $all[$key] ?? $default ?? (self::DEFAULTS[$key] ?? null);
    }

    public static function set(string $key, ?string $value): void
    {
        Database::execute(
            'INSERT INTO settings (`key`, `value`, `updated_at`) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), `updated_at` = VALUES(`updated_at`)',
            [$key, $value, Clock::nowUtcString()]
        );
        self::$cache = null;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }
}
