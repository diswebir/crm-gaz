<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Validator;
use Tests\TestCase;

final class ValidatorTest extends TestCase
{
    public function testIranianNationalIdChecksum(): void
    {
        // Valid checksum IDs (remainder >= 2 and remainder < 2)
        $this->assertTrue(Validator::isValidIranNationalId('0013542419'));
        $this->assertTrue(Validator::isValidIranNationalId('۰۰۱۳۵۴۲۴۱۹'));
        $this->assertTrue(Validator::isValidIranNationalId('0499370899'));
        $this->assertTrue(Validator::isValidIranNationalId('1270000004'));
        $this->assertTrue(Validator::isValidIranNationalId('1000000011'));

        // Invalid repeated digits
        $this->assertFalse(Validator::isValidIranNationalId('0000000000'));
        $this->assertFalse(Validator::isValidIranNationalId('1111111111'));
        $this->assertFalse(Validator::isValidIranNationalId('9999999999'));
        // Wrong check digit or length
        $this->assertFalse(Validator::isValidIranNationalId('0013542418'));
        $this->assertFalse(Validator::isValidIranNationalId('001354241'));
        $this->assertFalse(Validator::isValidIranNationalId('00135424199'));
        $this->assertFalse(Validator::isValidIranNationalId(''));
    }

    public function testPostalCodeAndSayadi(): void
    {
        $this->assertTrue(Validator::isValidIranPostalCode('81465-13111'));
        $this->assertTrue(Validator::isValidIranPostalCode('۸۱۴۶۵۱۳۱۱۱'));
        $this->assertFalse(Validator::isValidIranPostalCode('0146513111'));
        $this->assertFalse(Validator::isValidIranPostalCode('1111111111'));
        $this->assertFalse(Validator::isValidIranPostalCode('12345'));

        $this->assertTrue(Validator::isValidSayadiId('1234567890123456'));
        $this->assertFalse(Validator::isValidSayadiId('123456789012345'));
    }

    public function testDeclarativeRulesReturnPersianMessages(): void
    {
        $v = Validator::make(
            [
                'name' => '',
                'mobile' => '12345',
                'nid' => '1111111111',
                'age' => '۱۵۰',
                'role' => 'hacker',
                'password' => 'secret123',
                'password_confirmation' => 'different',
                'email' => 'not-an-email',
            ],
            [
                'name' => 'required|min:2',
                'mobile' => 'required|iran_mobile',
                'nid' => 'nullable|iran_national_id',
                'age' => 'integer|min_val:1|max_val:120',
                'role' => 'in:super_admin,sales_manager,sales_rep',
                'password' => 'required|min:8|confirmed',
                'email' => 'nullable|email',
            ],
            [
                'name' => 'نام',
                'mobile' => 'شماره موبایل',
                'nid' => 'کد ملی',
                'password' => 'رمز عبور',
            ]
        );

        $this->assertTrue($v->fails());
        $errors = $v->errors();
        $this->assertStringContains('الزامی', $errors['name'][0]);
        $this->assertStringContains('موبایل', $errors['mobile'][0]);
        $this->assertStringContains('کد ملی', $errors['nid'][0]);
        $this->assertArrayHasKey('age', $errors);
        $this->assertArrayHasKey('role', $errors);
        $this->assertArrayHasKey('password', $errors);
        $this->assertArrayHasKey('email', $errors);

        $ok = Validator::make(
            [
                'name' => 'علی رضایی',
                'mobile' => '۰۹۱۲۳۴۵۶۷۸۹',
                'nid' => '',
                'qty' => '۲۵',
            ],
            [
                'name' => 'required|min:2|max:50',
                'mobile' => 'required|iran_mobile',
                'nid' => 'nullable|iran_national_id',
                'qty' => 'required|integer|min_val:0',
            ]
        );
        $this->assertTrue($ok->passes());
    }
}
