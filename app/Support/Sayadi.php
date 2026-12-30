<?php
declare(strict_types=1);

namespace App\Support;

/**
 * شناسهٔ صیادی (Sayadi) — structural validation only.
 * There is NO public checksum algorithm for the 16-digit Sayadi ID;
 * real verification happens in the CBI (پیچک) system. We normalize Persian/Arabic
 * digits and enforce format, and treat the ID as an opaque reference.
 */
final class Sayadi
{
    public static function normalize(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $digits = preg_replace('/\D/', '', PersianText::toEn($raw)) ?? '';
        return $digits === '' ? null : $digits;
    }

    /**
     * @return array{0:bool,1:?string,2:?string} [ok, normalized, errorMessage]
     */
    public static function validate(string $raw): array
    {
        $n = self::normalize($raw);
        if ($n === null) {
            return [false, null, 'شناسه صیادی وارد نشده است.'];
        }
        if (strlen($n) !== 16) {
            return [false, $n, 'شناسه صیادی باید دقیقاً ۱۶ رقم باشد (شما ' . PersianText::toFa((string)strlen($n)) . ' رقم وارد کرده‌اید).'];
        }
        if (preg_match('/^0+$/', $n)) {
            return [false, $n, 'شناسه صیادی نامعتبر است.'];
        }
        return [true, $n, null];
    }
}
