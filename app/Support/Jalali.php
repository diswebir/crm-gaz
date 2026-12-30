<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Jalaali (Persian) calendar via the Borkowski algorithm (valid for jalaali years -61..3177).
 * All timestamps stored in DB are UTC; conversion happens only at presentation time.
 */
final class Jalali
{
    private const BREAKS = [-61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181, 1210, 1635, 2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178];
    private const MIN_YEAR = -61;
    private const MAX_YEAR = 3177;

    public const MONTHS_FA = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
    public const WEEKDAYS_FA = ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'];

    public static function gregorianToJalali(int $gy, int $gm, int $gd): array
    {
        $gdm = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        $gy2 = $gm > 2 ? $gy + 1 : $gy;
        $days = 355666 + 365 * $gy + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100) + intdiv($gy2 + 399, 400) + $gd + $gdm[$gm - 1];
        $jy = -1595 + 33 * intdiv($days, 12053);
        $days %= 12053;
        $jy += 4 * intdiv($days, 1461);
        $days %= 1461;
        if ($days > 365) {
            $jy += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }
        $jm = $days < 186 ? 1 + intdiv($days, 31) : 7 + intdiv($days - 186, 30);
        $jd = 1 + ($days < 186 ? $days % 31 : ($days - 186) % 30);
        return ['jy' => $jy, 'jm' => $jm, 'jd' => $jd];
    }

    public static function jalaliToGregorian(int $jy, int $jm, int $jd): array
    {
        return self::d2g(self::j2d($jy, $jm, $jd));
    }

    public static function isLeap(int $jy): bool
    {
        return self::jalCalLeap($jy) === 0;
    }

    public static function monthLength(int $jy, int $jm): int
    {
        if ($jm <= 6) {
            return 31;
        }
        if ($jm <= 11) {
            return 30;
        }
        return self::isLeap($jy) ? 30 : 29;
    }

    public static function isValid(int $jy, int $jm, int $jd): bool
    {
        return $jy >= self::MIN_YEAR && $jy <= self::MAX_YEAR
            && $jm >= 1 && $jm <= 12
            && $jd >= 1 && $jd <= self::monthLength($jy, $jm);
    }

    /** @return array{jy:int,jm:int,jd:int}|null */
    public static function fromGregorianDate(?\DateTimeInterface $dt): ?array
    {
        if ($dt === null) {
            return null;
        }
        return self::gregorianToJalali((int)$dt->format('Y'), (int)$dt->format('n'), (int)$dt->format('j'));
    }

    /** Format a UTC timestamp (or datetime string) in Tehran time. fmt: date|datetime|long|weekday */
    public static function format(?string $utcTs, string $fmt = 'long'): string
    {
        if ($utcTs === null || $utcTs === '' || $utcTs === '0000-00-00 00:00:00') {
            return '—';
        }
        $utc = new \DateTimeImmutable($utcTs, new \DateTimeZone('UTC'));
        $tehran = $utc->setTimezone(new \DateTimeZone('Asia/Tehran'));
        $j = self::fromGregorianDate($tehran);
        $pad = static fn(int $n): string => str_pad((string)$n, 2, '0', STR_PAD_LEFT);
        switch ($fmt) {
            case 'date':
                return sprintf('%04d/%02d/%02d', $j['jy'], $j['jm'], $j['jd']);
            case 'datetime':
                return sprintf('%04d/%02d/%02d %s:%s', $j['jy'], $j['jm'], $j['jd'], $pad((int)$tehran->format('H')), $pad((int)$tehran->format('i')));
            case 'time':
                return sprintf('%s:%s', $pad((int)$tehran->format('H')), $pad((int)$tehran->format('i')));
            case 'full':
                return sprintf('%s، %d %s %d — ساعت %s:%s', self::weekdayName($tehran), $j['jd'], self::MONTHS_FA[$j['jm'] - 1], $j['jy'], $pad((int)$tehran->format('H')), $pad((int)$tehran->format('i')));
            case 'long':
            default:
                return sprintf('%d %s %d — %s:%s', $j['jd'], self::MONTHS_FA[$j['jm'] - 1], $j['jy'], $pad((int)$tehran->format('H')), $pad((int)$tehran->format('i')));
        }
    }

    public static function weekdayName(\DateTimeInterface $tehran): string
    {
        $w = (int)$tehran->format('w'); // 0=Sunday..6=Saturday
        $index = ($w + 1) % 7;          // Sat=0 .. Fri=6
        return self::WEEKDAYS_FA[$index];
    }

    /** Format a plain Gregorian DATE column (no tz math) as Y/m/d جلالی. */
    public static function dateOnly(?string $gregorianDate): string
    {
        if ($gregorianDate === null || $gregorianDate === '' || str_starts_with($gregorianDate, '0000')) {
            return '—';
        }
        $g = new \DateTimeImmutable(substr($gregorianDate, 0, 10));
        $j = self::fromGregorianDate($g);
        $pad = static fn(int $n): string => str_pad((string)$n, 2, '0', STR_PAD_LEFT);
        return sprintf('%04d/%s/%s', $j['jy'], $pad($j['jm']), $pad($j['jd']));
    }

    /** Jalali date string (Y/m/d) + age from a gregorian DATE column value. */
    public static function birthInfo(?string $gregorianDate): ?array
    {
        if ($gregorianDate === null || $gregorianDate === '' || str_starts_with($gregorianDate, '0000')) {
            return null;
        }
        $g = new \DateTimeImmutable($gregorianDate, new \DateTimeZone('UTC'));
        $j = self::fromGregorianDate($g);
        $nowTehran = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Tehran')));
        $nowJ = self::fromGregorianDate($nowTehran);
        $age = $nowJ['jy'] - $j['jy'];
        if ($nowJ['jm'] < $j['jm'] || ($nowJ['jm'] === $j['jm'] && $nowJ['jd'] < $j['jd'])) {
            $age--;
        }
        return [
            'jalali' => sprintf('%d %s %d', $j['jd'], self::MONTHS_FA[$j['jm'] - 1], $j['jy']),
            'slash'  => sprintf('%04d/%02d/%02d', $j['jy'], $j['jm'], $j['jd']),
            'age'    => $age,
        ];
    }

    /** "۲ سال و ۳ ماه" style membership duration. */
    public static function membershipDuration(string $utcCreated): string
    {
        $start = new \DateTimeImmutable($utcCreated, new \DateTimeZone('UTC'));
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $years = (int)$now->format('Y') - (int)$start->format('Y');
        $months = (int)$now->format('n') - (int)$start->format('n');
        $days = (int)$now->format('j') - (int)$start->format('j');
        if ($days < 0) {
            $months -= 1;
        }
        if ($months < 0) {
            $years -= 1;
            $months += 12;
        }
        if ($years <= 0 && $months <= 0) {
            return 'کمتر از یک ماه';
        }
        $parts = [];
        if ($years > 0) {
            $parts[] = $years . ' سال';
        }
        if ($months > 0) {
            $parts[] = $months . ' ماه';
        }
        return implode(' و ', $parts);
    }

    // ---- low-level Borkowski internals ----------------------------------

    private static function div(int $a, int $b): int
    {
        return intdiv($a, $b);
    }

    private static function mod(int $a, int $b): int
    {
        return $a - intdiv($a, $b) * $b;
    }

    private static function j2d(int $jy, int $jm, int $jd): int
    {
        [$gy, $march] = self::jalCalShort($jy);
        return self::g2d($gy, 3, $march) + ($jm - 1) * 31 - self::div($jm, 7) * ($jm - 7) + $jd - 1;
    }

    private static function d2j(int $jdn): array
    {
        $gy = self::d2g($jdn)['gy'];
        $jy = min($gy - 621, self::MAX_YEAR);
        $jc = self::jalCal($jy);
        $jdn1f = self::g2d($jc['gy'], 3, $jc['march']);
        $leap = $jc['leap'];
        $k = $jdn - $jdn1f;
        if ($k >= 0) {
            if ($k <= 185) {
                return ['jy' => $jy, 'jm' => 1 + self::div($k, 31), 'jd' => self::mod($k, 31) + 1];
            }
            $k -= 186;
        } else {
            $jy -= 1;
            $k += 179;
            if ($leap === 1) {
                $k += 1;
            }
        }
        return ['jy' => $jy, 'jm' => 7 + self::div($k, 30), 'jd' => self::mod($k, 30) + 1];
    }

    private static function g2d(int $gy, int $gm, int $gd): int
    {
        $d = self::div(($gy + self::div($gm - 8, 6) + 100100) * 1461, 4)
            + self::div(153 * self::mod($gm + 9, 12) + 2, 5)
            + $gd
            - 34840408;
        return $d - self::div(self::div($gy + 100100 + self::div($gm - 8, 6), 100) * 3, 4) + 752;
    }

    private static function d2g(int $jdn): array
    {
        $j = 4 * $jdn + 139361631;
        $j = $j + self::div(self::div(4 * $jdn + 183187720, 146097) * 3, 4) * 4 - 3908;
        $i = self::div(self::mod($j, 1461), 4) * 5 + 308;
        $gd = self::div(self::mod($i, 153), 5) + 1;
        $gm = self::mod(self::div($i, 153), 12) + 1;
        $gy = self::div($j, 1461) - 100100 + self::div(8 - $gm, 6);
        return ['gy' => $gy, 'gm' => $gm, 'gd' => $gd];
    }

    /** @return array{gy:int, march:int, jump:int, n:int} */
    private static function jalCal(int $jy): array
    {
        $r = self::jalCalCore($jy);
        return ['gy' => $r['gy'], 'march' => $r['march'], 'jump' => $r['jump'], 'n' => $r['n'], 'leap' => self::leapFromCycle($r['jump'], $r['n'])];
    }

    /** @return array{gy:int, march:int} */
    private static function jalCalShort(int $jy): array
    {
        $r = self::jalCalCore($jy);
        return [$r['gy'], $r['march']];
    }

    private static function jalCalLeap(int $jy): int
    {
        self::assertYear($jy);
        $jp = self::BREAKS[0];
        $jm = 0;
        $jump = 0;
        foreach (self::BREAKS as $i => $br) {
            if ($i === 0) {
                continue;
            }
            $jm = $br;
            $jump = $jm - $jp;
            if ($jy < $jm) {
                break;
            }
            $jp = $jm;
        }
        return self::leapFromCycle($jump, $jy - $jp);
    }

    private static function jalCalCore(int $jy): array
    {
        self::assertYear($jy);
        $gy = $jy + 621;
        $leapJ = -14;
        $jp = self::BREAKS[0];
        $jm = 0;
        $jump = 0;
        foreach (self::BREAKS as $i => $br) {
            if ($i === 0) {
                continue;
            }
            $jm = $br;
            $jump = $jm - $jp;
            if ($jy < $jm) {
                break;
            }
            $leapJ = $leapJ + self::div($jump, 33) * 8 + self::div(self::mod($jump, 33), 4);
            $jp = $jm;
        }
        $n = $jy - $jp;
        $leapJ = $leapJ + self::div($n, 33) * 8 + self::div(self::mod($n, 33) + 3, 4);
        if (self::mod($jump, 33) === 4 && $jump - $n === 4) {
            $leapJ += 1;
        }
        // Gregorian leap-day count up to year gy (same formula as jalaali-js):
        $leapG = self::div($gy, 4) - self::div((self::div($gy, 100) + 1) * 3, 4) - 150;
        $march = 20 + $leapJ - $leapG;
        return ['gy' => $gy, 'march' => $march, 'jump' => $jump, 'n' => $n];
    }

    private static function leapFromCycle(int $jump, int $n): int
    {
        $adjusted = $n;
        if ($jump - $n < 6) {
            $adjusted = $n - $jump + self::div($jump + 4, 33) * 33;
        }
        $leap = self::mod(self::mod($adjusted + 1, 33) - 1, 4);
        return $leap === -1 ? 4 : $leap;
    }

    private static function assertYear(int $jy): void
    {
        if ($jy < self::MIN_YEAR || $jy > self::MAX_YEAR) {
            throw new \RangeError("Invalid Jalaali year {$jy}");
        }
    }
}
