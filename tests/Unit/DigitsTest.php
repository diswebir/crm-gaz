<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Digits;
use Tests\TestCase;

final class DigitsTest extends TestCase
{
    public function testPersianAndArabicDigitConversion(): void
    {
        $this->assertSame('0123456789', Digits::toLatin('۰۱۲۳۴۵۶۷۸۹'));
        $this->assertSame('0123456789', Digits::toLatin('٠١٢٣٤٥٦٧٨٩'));
        $this->assertSame('12500.50', Digits::toLatin('۱۲٬۵۰۰٫۵۰'));
        $this->assertSame('۱۴۰۵/۰۹/۲۶', Digits::toPersian('1405/09/26'));
        $this->assertSame('گز پسته کادویی', Digits::normalizePersianText('گز پسته كادويي'));
    }

    public function testIranianMobileNormalization(): void
    {
        $this->assertSame('09123456789', Digits::normalizeMobile('09123456789'));
        $this->assertSame('09123456789', Digits::normalizeMobile('۰۹۱۲-۳۴۵-۶۷۸۹'));
        $this->assertSame('09123456789', Digits::normalizeMobile('+98 912 345 6789'));
        $this->assertSame('09123456789', Digits::normalizeMobile('00989123456789'));
        $this->assertSame('09123456789', Digits::normalizeMobile('989123456789'));
        $this->assertSame('09123456789', Digits::normalizeMobile('9123456789'));

        $this->assertNull(Digits::normalizeMobile('03132221111'));
        $this->assertNull(Digits::normalizeMobile('091234567'));
        $this->assertNull(Digits::normalizeMobile('abc'));
    }

    public function testNormalizePhoneSupportsLandline(): void
    {
        $this->assertSame('03132221111', Digits::normalizePhone('+98-31-3222-1111'));
        $this->assertSame('09131112233', Digits::normalizePhone('۰۹۱۳ ۱۱۱ ۲۲۳۳'));
    }
}
