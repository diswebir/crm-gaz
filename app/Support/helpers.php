<?php
// Global view helpers (escaping, URLs, flash rendering).
declare(strict_types=1);

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'), '/');
        return $base . '/resources/' . ltrim($path, '/');
    }
}

if (!function_exists('url')) {
    function url(string $path = '/'): string
    {
        $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'), '/');
        $path = '/' . ltrim($path, '/');
        if ($base === '') {
            $base = '';
        }
        return $base . $path;
    }
}

if (!function_exists('redirect')) {
    function redirect(string $path): never
    {
        header('Location: ' . url($path), true, 302);
        exit;
    }
}

if (!function_exists('old')) {
    function old(string $key, mixed $default = ''): mixed
    {
        return $_SESSION['_old'][$key] ?? $default;
    }
}

if (!function_exists('fa_digits')) {
    function fa_digits(mixed $value): string
    {
        return App\Support\PersianText::toFa((string)$value);
    }
}

if (!function_exists('fa_money')) {
    function fa_money(int $amount, ?string $unit = null): string
    {
        return App\Support\Money::format($amount, $unit);
    }
}

if (!function_exists('fa_date')) {
    function fa_date(?string $utcTs, string $fmt = 'long'): string
    {
        return App\Support\Jalali::format($utcTs, $fmt);
    }
}

// --- mbstring polyfills (cPanel safety net; real mbstring wins when present) -------------
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $string, ?string $encoding = null): int
    {
        $n = preg_match_all('/./us', $string);
        if ($n === false) {
            return strlen($string); // invalid UTF-8: fall back to byte count, never throw
        }
        return $n;
    }
}
if (!function_exists('mb_substr')) {
    function mb_substr(string $string, int $start, ?int $length = null, ?string $encoding = null): string
    {
        $chars = preg_split('//u', $string, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === false) {
            return $length === null ? substr($string, $start) : substr($string, $start, $length);
        }
        if ($start < 0) {
            $start = max(0, count($chars) + $start);
        }
        $slice = $length === null ? array_slice($chars, $start) : array_slice($chars, $start, $length);
        return implode('', $slice);
    }
}
if (!function_exists('mb_strtolower')) {
    function mb_strtolower(string $string, ?string $encoding = null): string
    {
        // Build the case map at runtime (no mbstring required). Covers ASCII,
        // Latin-1, Greek and Cyrillic capitals; Arabic/Persian/Hebrew/CJK pass through.
        static $map = null;
        if ($map === null) {
            $cpToUtf8 = static function (int $cp): string {
                if ($cp < 0x80) {
                    return chr($cp);
                }
                if ($cp < 0x800) {
                    return chr(0xC0 | ($cp >> 6)) . chr(0x80 | ($cp & 0x3F));
                }
                if ($cp < 0x10000) {
                    return chr(0xE0 | ($cp >> 12)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
                }
                return chr(0xF0 | ($cp >> 18)) . chr(0x80 | (($cp >> 12) & 0x3F)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
            };
            $pairs = [];
            for ($cp = 0x41; $cp <= 0x5A; $cp++) {           // ASCII
                $pairs[$cp] = $cp + 0x20;
            }
            for ($cp = 0xC0; $cp <= 0xD6; $cp++) {           // Latin-1 letters
                $pairs[$cp] = $cp + 0x20;
            }
            $pairs[0xD8] = 0xF8;                              // Ø → ø
            for ($cp = 0xD9; $cp <= 0xDE; $cp++) {            // Ù…Þ (× excluded by range)
                if ($cp !== 0xD7) {
                    $pairs[$cp] = $cp + 0x20;
                }
            }
            for ($cp = 0x391; $cp <= 0x3A9; $cp++) {          // Greek Α…Ω (0x3A2 unused)
                if ($cp !== 0x3A2) {
                    $pairs[$cp] = $cp + 0x20;
                }
            }
            for ($cp = 0x410; $cp <= 0x42F; $cp++) {          // Cyrillic А…Я
                $pairs[$cp] = $cp + 0x20;
            }
            $pairs[0x401] = 0x451;                            // Ё → ё
            $map = [];
            foreach ($pairs as $upper => $lower) {
                $map[$cpToUtf8($upper)] = $cpToUtf8($lower);
            }
        }
        return strtr($string, $map);
    }
}
if (!function_exists('mb_strimwidth')) {
    function mb_strimwidth(string $string, int $start, int $width, string $trimMarker = '', ?string $encoding = null): string
    {
        $chars = preg_split('//u', $string, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === false) {
            return '';
        }
        $out = implode('', array_slice($chars, $start, $width));
        if (count($chars) > $start + $width) {
            $out .= $trimMarker;
        }
        return $out;
    }
}
