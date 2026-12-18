<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Pure-PHP Gregorian <-> Jalali (Solar Hijri / Shamsi) calendar converter.
 * Based on Kazimierz M. Borkowski's algorithm (same break table as jalaali-js),
 * accurate across 1300-1500+ including exact 33-year/29-year/37-year leap cycles (e.g., 1399, 1403, 1408).
 */
final class Jalali
{
    private const BREAKS = [
        -61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181, 1210,
        1635, 2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178,
    ];

    private const MONTH_NAMES = [
        1 => 'فروردین',
        2 => 'اردیبهشت',
        3 => 'خرداد',
        4 => 'تیر',
        5 => 'مرداد',
        6 => 'شهریور',
        7 => 'مهر',
        8 => 'آبان',
        9 => 'آذر',
        10 => 'دی',
        11 => 'بهمن',
        12 => 'اسفند',
    ];

    private const WEEKDAY_NAMES = [
        0 => 'یکشنبه',
        1 => 'دوشنبه',
        2 => 'سه‌شنبه',
        3 => 'چهارشنبه',
        4 => 'پنجشنبه',
        5 => 'جمعه',
        6 => 'شنبه',
    ];

    /** @return array{0:int, 1:int, 2:int} [jy, jm, jd] */
    public static function toJalaliDate(int $gy, int $gm, int $gd): array
    {
        return self::d2j(self::g2d($gy, $gm, $gd));
    }

    /** @return array{0:int, 1:int, 2:int} [gy, gm, gd] */
    public static function toGregorianDate(int $jy, int $jm, int $jd): array
    {
        return self::d2g(self::j2d($jy, $jm, $jd));
    }

    public static function isLeapYear(int $jy): bool
    {
        return self::jalCal($jy, true)['leap'] === 0;
    }

    public static function monthLength(int $jy, int $jm): int
    {
        if ($jm <= 6) {
            return 31;
        }
        if ($jm <= 11) {
            return 30;
        }
        return self::isLeapYear($jy) ? 30 : 29;
    }

    public static function isValidDate(int $jy, int $jm, int $jd): bool
    {
        if ($jy < 1 || $jy > 3177 || $jm < 1 || $jm > 12 || $jd < 1) {
            return false;
        }
        return $jd <= self::monthLength($jy, $jm);
    }

    public static function monthName(int $jm): string
    {
        return self::MONTH_NAMES[$jm] ?? '';
    }

    /**
     * Format a UTC datetime (or YYYY-MM-DD date) into a Jalali string in Asia/Tehran.
     * Supports tokens: Y, m, d, n, j, F, l, H, i, s.
     */
    public static function format(?string $utcDateTime, string $format = 'Y/m/d', string $tz = 'Asia/Tehran', bool $persianDigits = true): string
    {
        if ($utcDateTime === null || trim($utcDateTime) === '') {
            return '—';
        }

        $trimmed = trim($utcDateTime);
        // Pure calendar date (YYYY-MM-DD) should not shift day due to timezone
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $trimmed, $m) === 1) {
            $dt = new DateTimeImmutable($trimmed . ' 12:00:00', new DateTimeZone('UTC'));
            [$jy, $jm, $jd] = self::toJalaliDate((int) $m[1], (int) $m[2], (int) $m[3]);
            $h = '00';
            $i = '00';
            $s = '00';
            $w = (int) $dt->format('w');
        } else {
            try {
                $dt = (new DateTimeImmutable($trimmed, new DateTimeZone('UTC')))
                    ->setTimezone(new DateTimeZone($tz));
            } catch (\Throwable) {
                return '—';
            }
            [$jy, $jm, $jd] = self::toJalaliDate(
                (int) $dt->format('Y'),
                (int) $dt->format('n'),
                (int) $dt->format('j')
            );
            $h = $dt->format('H');
            $i = $dt->format('i');
            $s = $dt->format('s');
            $w = (int) $dt->format('w');
        }

        $replacements = [
            'Y' => sprintf('%04d', $jy),
            'm' => sprintf('%02d', $jm),
            'd' => sprintf('%02d', $jd),
            'n' => (string) $jm,
            'j' => (string) $jd,
            'F' => self::MONTH_NAMES[$jm] ?? '',
            'l' => self::WEEKDAY_NAMES[$w] ?? '',
            'H' => $h,
            'i' => $i,
            's' => $s,
        ];

        $out = '';
        $len = strlen($format);
        for ($k = 0; $k < $len; $k++) {
            $ch = $format[$k];
            if ($ch === '\\' && $k + 1 < $len) {
                $out .= $format[++$k];
                continue;
            }
            $out .= $replacements[$ch] ?? $ch;
        }

        return $persianDigits ? Digits::toPersian($out) : $out;
    }

    /** Alias for format(). */
    public static function toJalali(?string $utcDateTime, string $format = 'Y/m/d', string $tz = 'Asia/Tehran', bool $persianDigits = true): string
    {
        return self::format($utcDateTime, $format, $tz, $persianDigits);
    }

    /**
     * Parse a Jalali date string (e.g., "1405/09/26" or "۱۴۰۵-۹-۲۶") into Gregorian "YYYY-MM-DD".
     * Returns null when invalid (including 12/30 in a non-leap year).
     */
    public static function fromJalali(?string $jalaliDate): ?string
    {
        if ($jalaliDate === null) {
            return null;
        }
        $latin = Digits::toLatin(trim($jalaliDate));
        if ($latin === '') {
            return null;
        }
        if (preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $latin, $m) !== 1) {
            return null;
        }
        $jy = (int) $m[1];
        $jm = (int) $m[2];
        $jd = (int) $m[3];

        if (!self::isValidDate($jy, $jm, $jd)) {
            return null;
        }

        [$gy, $gm, $gd] = self::toGregorianDate($jy, $jm, $jd);
        return sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
    }

    public static function currentYear(?string $utcNow = null, string $tz = 'Asia/Tehran'): int
    {
        $dt = ($utcNow !== null ? new DateTimeImmutable($utcNow, new DateTimeZone('UTC')) : new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone($tz));
        return self::toJalaliDate((int) $dt->format('Y'), (int) $dt->format('n'), (int) $dt->format('j'))[0];
    }

    /**
     * Compute inclusive-start / exclusive-end UTC bounds for the given date's local day.
     *
     * @return array{start:string, end:string}
     */
    public static function dayBoundsUtc(?string $utcNow = null, string $tz = 'Asia/Tehran'): array
    {
        $zone = new DateTimeZone($tz);
        $utc = new DateTimeZone('UTC');
        $local = ($utcNow !== null ? new DateTimeImmutable($utcNow, $utc) : new DateTimeImmutable('now', $utc))->setTimezone($zone);
        $startLocal = $local->setTime(0, 0, 0);
        $endLocal = $startLocal->modify('+1 day');

        return [
            'start' => $startLocal->setTimezone($utc)->format('Y-m-d H:i:s'),
            'end' => $endLocal->setTimezone($utc)->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Compute inclusive-start / exclusive-end UTC bounds for the current Jalali month in Asia/Tehran.
     *
     * @return array{start:string, end:string, year:int, month:int, label:string}
     */
    public static function monthBoundsUtc(?string $utcNow = null, string $tz = 'Asia/Tehran'): array
    {
        $zone = new DateTimeZone($tz);
        $utc = new DateTimeZone('UTC');
        $local = ($utcNow !== null ? new DateTimeImmutable($utcNow, $utc) : new DateTimeImmutable('now', $utc))->setTimezone($zone);
        [$jy, $jm] = self::toJalaliDate((int) $local->format('Y'), (int) $local->format('n'), (int) $local->format('j'));

        [$sGy, $sGm, $sGd] = self::toGregorianDate($jy, $jm, 1);
        $nextJy = $jm === 12 ? $jy + 1 : $jy;
        $nextJm = $jm === 12 ? 1 : $jm + 1;
        [$eGy, $eGm, $eGd] = self::toGregorianDate($nextJy, $nextJm, 1);

        $startLocal = new DateTimeImmutable(sprintf('%04d-%02d-%02d 00:00:00', $sGy, $sGm, $sGd), $zone);
        $endLocal = new DateTimeImmutable(sprintf('%04d-%02d-%02d 00:00:00', $eGy, $eGm, $eGd), $zone);

        return [
            'start' => $startLocal->setTimezone($utc)->format('Y-m-d H:i:s'),
            'end' => $endLocal->setTimezone($utc)->format('Y-m-d H:i:s'),
            'year' => $jy,
            'month' => $jm,
            'label' => self::monthName($jm) . ' ' . Digits::toPersian($jy),
        ];
    }

    /**
     * Human-readable Persian membership duration (e.g. "۲ سال و ۳ ماه", "امروز عضو شده").
     */
    public static function membershipDuration(string $utcCreatedAt, ?string $utcNow = null): string
    {
        $utc = new DateTimeZone('UTC');
        try {
            $start = new DateTimeImmutable($utcCreatedAt, $utc);
            $end = $utcNow !== null ? new DateTimeImmutable($utcNow, $utc) : new DateTimeImmutable('now', $utc);
        } catch (\Throwable) {
            return '—';
        }

        if ($end <= $start) {
            return 'امروز عضو شده';
        }

        $diff = $start->diff($end);
        $years = (int) $diff->y;
        $months = (int) $diff->m;
        $days = (int) $diff->d;

        $parts = [];
        if ($years > 0) {
            $parts[] = Digits::toPersian($years) . ' سال';
        }
        if ($months > 0) {
            $parts[] = Digits::toPersian($months) . ' ماه';
        }
        if ($days > 0 && count($parts) < 2) {
            $parts[] = Digits::toPersian($days) . ' روز';
        }

        if ($parts === []) {
            return 'امروز عضو شده';
        }

        return implode(' و ', $parts);
    }

    /**
     * @return array{leap:int, gy:int, march:int}
     */
    private static function jalCal(int $jy, bool $withoutLeap = false): array
    {
        $bl = count(self::BREAKS);
        $gy = $jy + 621;
        $leapJ = -14;
        $jp = self::BREAKS[0];
        $jump = 0;

        for ($i = 1; $i < $bl; $i++) {
            $jm = self::BREAKS[$i];
            $jump = $jm - $jp;
            if ($jy < $jm) {
                break;
            }
            $leapJ += self::div($jump, 33) * 8 + self::div($jump % 33, 4);
            $jp = $jm;
        }
        $n = $jy - $jp;

        $leapJ += self::div($n, 33) * 8 + self::div(($n % 33) + 3, 4);
        if (($jump % 33) === 4 && ($jump - $n) === 4) {
            $leapJ++;
        }

        $leapG = self::div($gy, 4) - self::div((self::div($gy, 100) + 1) * 3, 4) - 150;
        $march = 20 + $leapJ - $leapG;

        if ($withoutLeap) {
            if (($jump - $n) < 6) {
                $n = $n - $jump + self::div($jump + 4, 33) * 33;
            }
            $leap = (($n + 1) % 33 - 1) % 4;
            if ($leap === -1) {
                $leap = 4;
            }
            return ['leap' => $leap, 'gy' => $gy, 'march' => $march];
        }

        return ['leap' => 0, 'gy' => $gy, 'march' => $march];
    }

    private static function j2d(int $jy, int $jm, int $jd): int
    {
        $r = self::jalCal($jy, false);
        return self::g2d($r['gy'], 3, $r['march']) + ($jm - 1) * 31 - self::div($jm, 7) * ($jm - 7) + $jd - 1;
    }

    /** @return array{0:int, 1:int, 2:int} */
    private static function d2j(int $jdn): array
    {
        $gy = self::d2g($jdn)[0];
        $jy = $gy - 621;
        $r = self::jalCal($jy, false);
        $jdn1f = self::g2d($gy, 3, $r['march']);
        $k = $jdn - $jdn1f;

        if ($k >= 0) {
            if ($k <= 185) {
                $jm = 1 + self::div($k, 31);
                $jd = ($k % 31) + 1;
                return [$jy, $jm, $jd];
            }
            $k -= 186;
        } else {
            $jy--;
            $k += 179;
            if (self::jalCal($jy, true)['leap'] === 0) {
                $k++;
            }
        }

        $jm = 7 + self::div($k, 30);
        $jd = ($k % 30) + 1;
        return [$jy, $jm, $jd];
    }

    private static function g2d(int $gy, int $gm, int $gd): int
    {
        $d = self::div(($gy + self::div($gm - 8, 6) + 100100) * 1461, 4)
            + self::div(153 * (($gm + 9) % 12) + 2, 5)
            + $gd - 34840408;
        return $d - self::div(self::div($gy + 100100 + self::div($gm - 8, 6), 100) * 3, 4) + 752;
    }

    /** @return array{0:int, 1:int, 2:int} */
    private static function d2g(int $jdn): array
    {
        $j = 4 * $jdn + 139361631;
        $j += self::div(self::div(4 * $jdn + 183187720, 146097) * 3, 4) * 4 - 3908;
        $i = self::div($j % 1461, 4) * 5 + 308;
        $gd = self::div($i % 153, 5) + 1;
        $gm = (self::div($i, 153) % 12) + 1;
        $gy = self::div($j, 1461) - 100100 + self::div(8 - $gm, 6);
        return [$gy, $gm, $gd];
    }

    private static function div(int $a, int $b): int
    {
        return intdiv($a, $b);
    }
}
