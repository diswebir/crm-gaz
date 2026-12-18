<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Money;
use App\Core\Themes;
use Tests\TestCase;

final class MoneyAndThemesTest extends TestCase
{
    public function testMoneyFormattingAndParsing(): void
    {
        $this->assertSame('۱,۲۵۰,۰۰۰ تومان', Money::format(1250000, 'IRT'));
        $this->assertSame('1,250,000 ریال', Money::format(1250000, 'IRR', true, false));
        $this->assertSame('۰ تومان', Money::format(0, 'IRT'));
        $this->assertSame('-۵۰,۰۰۰', Money::format(-50000, 'IRT', false));

        $this->assertSame(1250000, Money::parse('۱,۲۵۰,۰۰۰'));
        $this->assertSame(930000, Money::parse('930,000 تومان'));
        $this->assertSame(0, Money::parse(''));
    }

    public function testMoneyToWords(): void
    {
        $this->assertSame('صفر تومان', Money::toWords(0, 'IRT'));
        $this->assertSame('پانزده', Money::toWords(15));
        $this->assertSame('یک هزار تومان', Money::toWords(1000, 'IRT'));
        $this->assertSame('یکصد و بیست و پنج هزار', Money::toWords(125000));
        $this->assertSame('نهصد و سی هزار تومان', Money::toWords(930000, 'IRT'));
        $this->assertSame('یک میلیارد ریال', Money::toWords(1000000000, 'IRR'));
    }

    public function testThemesRegistryHas5PalettesAnd3Modes(): void
    {
        $this->assertCount(5, Themes::all());
        $this->assertTrue(Themes::isValidPalette('pistachio'));
        $this->assertTrue(Themes::isValidPalette('saffron'));
        $this->assertTrue(Themes::isValidPalette('turquoise'));
        $this->assertTrue(Themes::isValidPalette('slate'));
        $this->assertTrue(Themes::isValidPalette('charcoal'));
        $this->assertFalse(Themes::isValidPalette('neon'));

        $this->assertSame('pistachio', Themes::sanitizePalette('invalid'));
        $this->assertSame('dark', Themes::sanitizeMode('dark'));
        $this->assertSame('light', Themes::sanitizeMode('invalid'));
    }
}
