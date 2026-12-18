<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Jalali;
use Tests\TestCase;

final class JalaliTest extends TestCase
{
    public function testKnownReferenceDatesAndLeapYears(): void
    {
        // Leap years in Iranian solar calendar
        $this->assertTrue(Jalali::isLeapYear(1399));
        $this->assertTrue(Jalali::isLeapYear(1403));
        $this->assertFalse(Jalali::isLeapYear(1404));
        $this->assertFalse(Jalali::isLeapYear(1405));
        $this->assertTrue(Jalali::isLeapYear(1408));

        // 1403/01/01 = 2024-03-20
        $this->assertSame('1403/01/01', Jalali::format('2024-03-20', 'Y/m/d', 'Asia/Tehran', false));
        // 1403/12/30 (leap day) = 2025-03-20
        $this->assertSame('1403/12/30', Jalali::format('2025-03-20', 'Y/m/d', 'Asia/Tehran', false));
        // 1404/01/01 = 2025-03-21
        $this->assertSame('1404/01/01', Jalali::format('2025-03-21', 'Y/m/d', 'Asia/Tehran', false));
        // 1405/09/26 = 2026-12-17
        $this->assertSame('۱۴۰۵/۰۹/۲۶', Jalali::format('2026-12-17', 'Y/m/d', 'Asia/Tehran', true));
        $this->assertSame('۲۶ آذر ۱۴۰۵', Jalali::format('2026-12-17', 'j F Y', 'Asia/Tehran', true));
    }

    public function testUtcToTehranMidnightRollover(): void
    {
        // 2026-12-16 21:00:00 UTC == 2026-12-17 00:30:00 Asia/Tehran (+03:30) == 1405/09/26 00:30
        $this->assertSame('1405/09/26 00:30', Jalali::format('2026-12-16 21:00:00', 'Y/m/d H:i', 'Asia/Tehran', false));
        // 2026-12-16 20:29:00 UTC == 2026-12-16 23:59:00 Asia/Tehran == 1405/09/25 23:59
        $this->assertSame('1405/09/25 23:59', Jalali::format('2026-12-16 20:29:00', 'Y/m/d H:i', 'Asia/Tehran', false));
    }

    public function testFromJalaliParsesAndValidatesLeapDay(): void
    {
        $this->assertSame('2025-03-20', Jalali::fromJalali('1403/12/30'));
        $this->assertSame('2026-12-17', Jalali::fromJalali('۱۴۰۵-۹-۲۶'));
        $this->assertNull(Jalali::fromJalali('1404/12/30')); // 1404 is not a leap year
        $this->assertNull(Jalali::fromJalali('1405/07/31')); // Mehr has 30 days
        $this->assertNull(Jalali::fromJalali('1405/13/01'));
        $this->assertNull(Jalali::fromJalali('not-a-date'));
        $this->assertNull(Jalali::fromJalali(''));
    }

    public function testMonthAndDayBoundsUtc(): void
    {
        // 2026-12-17 10:00:00 UTC is inside Azar 1405 (1405/09/01 = 2026-11-22, 1405/10/01 = 2026-12-22)
        $bounds = Jalali::monthBoundsUtc('2026-12-17 10:00:00');
        $this->assertSame(1405, $bounds['year']);
        $this->assertSame(9, $bounds['month']);
        $this->assertSame('2026-11-21 20:30:00', $bounds['start']);
        $this->assertSame('2026-12-21 20:30:00', $bounds['end']);
    }

    public function testMembershipDuration(): void
    {
        $this->assertSame('امروز عضو شده', Jalali::membershipDuration('2026-12-17 08:00:00', '2026-12-17 16:00:00'));
        $this->assertSame('۵ روز', Jalali::membershipDuration('2026-12-12 08:00:00', '2026-12-17 10:00:00'));
        $this->assertSame('۲ سال و ۳ ماه', Jalali::membershipDuration('2024-09-01 00:00:00', '2026-12-17 00:00:00'));
    }
}
