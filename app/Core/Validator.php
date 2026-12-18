<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Exceptions\ValidationException;

/**
 * Declarative validator with Persian messages and Iranian domain rules.
 */
final class Validator
{
    /** @var array<string, string[]> */
    private array $errors = [];

    /**
     * @param array<string, mixed> $data
     * @param array<string, string|array<int, string>> $rules
     * @param array<string, string> $labels
     */
    public static function make(array $data, array $rules, array $labels = []): self
    {
        $instance = new self();
        $instance->validate($data, $rules, $labels);
        return $instance;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string|array<int, string>> $rules
     * @param array<string, string> $labels
     */
    public static function assert(array $data, array $rules, array $labels = []): void
    {
        $validator = self::make($data, $rules, $labels);
        if ($validator->fails()) {
            throw new ValidationException($validator->errors());
        }
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function passes(): bool
    {
        return !$this->fails();
    }

    /** @return array<string, string[]> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function addError(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
    }

    /**
     * Validate a 10-digit Iranian National ID using the official weighted mod-11 checksum.
     */
    public static function isValidIranNationalId(string $input): bool
    {
        $digits = Digits::onlyDigits($input);
        if (strlen($digits) !== 10) {
            return false;
        }
        // Reject identical-digit sequences (0000000000 .. 9999999999)
        if (preg_match('/^(\d)\1{9}$/', $digits) === 1) {
            return false;
        }

        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $sum += ((int) $digits[$i]) * (10 - $i);
        }
        $remainder = $sum % 11;
        $check = (int) $digits[9];

        return $remainder < 2 ? ($check === $remainder) : ($check === (11 - $remainder));
    }

    public static function isValidIranMobile(string $input): bool
    {
        return Digits::normalizeMobile($input) !== null;
    }

    public static function isValidIranPostalCode(string $input): bool
    {
        $digits = Digits::onlyDigits($input);
        return preg_match('/^[13-9]{1}\d{9}$/', $digits) === 1 && preg_match('/^(\d)\1{9}$/', $digits) !== 1;
    }

    public static function isValidSayadiId(string $input): bool
    {
        $digits = Digits::onlyDigits($input);
        return preg_match('/^\d{16}$/', $digits) === 1;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string|array<int, string>> $rules
     * @param array<string, string> $labels
     */
    private function validate(array $data, array $rules, array $labels): void
    {
        foreach ($rules as $field => $fieldRules) {
            $ruleList = is_array($fieldRules) ? $fieldRules : explode('|', $fieldRules);
            $label = $labels[$field] ?? $field;
            $raw = $data[$field] ?? null;
            $isEmpty = $raw === null || (is_string($raw) && trim($raw) === '') || (is_array($raw) && $raw === []);

            $isRequired = in_array('required', $ruleList, true);
            if ($isEmpty) {
                if ($isRequired) {
                    $this->addError($field, "وارد کردن {$label} الزامی است.");
                }
                continue;
            }

            foreach ($ruleList as $rule) {
                $rule = trim($rule);
                if ($rule === '' || $rule === 'required' || $rule === 'nullable') {
                    continue;
                }

                [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);
                $this->applyRule($field, $label, $raw, $name, $param, $data);
            }
        }
    }

    /** @param array<string, mixed> $data */
    private function applyRule(string $field, string $label, mixed $raw, string $name, ?string $param, array $data): void
    {
        $str = is_scalar($raw) ? trim((string) $raw) : '';
        $latin = Digits::toLatin($str);

        switch ($name) {
            case 'string':
                if (!is_string($raw) && !is_numeric($raw)) {
                    $this->addError($field, "{$label} باید متن معتبر باشد.");
                }
                break;

            case 'min':
                $min = (int) $param;
                if (mb_strlen($str) < $min) {
                    $this->addError($field, "{$label} باید حداقل " . Digits::toPersian($min) . ' کاراکتر باشد.');
                }
                break;

            case 'max':
                $max = (int) $param;
                if (mb_strlen($str) > $max) {
                    $this->addError($field, "{$label} نباید بیشتر از " . Digits::toPersian($max) . ' کاراکتر باشد.');
                }
                break;

            case 'integer':
                if (preg_match('/^-?\d+$/', $latin) !== 1) {
                    $this->addError($field, "{$label} باید یک عدد صحیح باشد.");
                }
                break;

            case 'numeric':
                if (!is_numeric($latin)) {
                    $this->addError($field, "{$label} باید مقدار عددی معتبر باشد.");
                }
                break;

            case 'min_val':
                $minVal = (float) $param;
                if (!is_numeric($latin) || (float) $latin < $minVal) {
                    $this->addError($field, "{$label} نمی‌تواند کمتر از " . Digits::toPersian((string) $param) . ' باشد.');
                }
                break;

            case 'max_val':
                $maxVal = (float) $param;
                if (!is_numeric($latin) || (float) $latin > $maxVal) {
                    $this->addError($field, "{$label} نمی‌تواند بیشتر از " . Digits::toPersian((string) $param) . ' باشد.');
                }
                break;

            case 'email':
                if (filter_var($str, FILTER_VALIDATE_EMAIL) === false) {
                    $this->addError($field, "فرمت {$label} معتبر نیست.");
                }
                break;

            case 'in':
                $allowed = array_map('trim', explode(',', (string) $param));
                if (!in_array($str, $allowed, true)) {
                    $this->addError($field, "مقدار انتخاب‌شده برای {$label} معتبر نیست.");
                }
                break;

            case 'alpha_dash':
                if (preg_match('/^[a-zA-Z0-9._-]+$/', $str) !== 1) {
                    $this->addError($field, "{$label} فقط می‌تواند شامل حروف انگلیسی، عدد، نقطه، خط‌تیره و زیرخط باشد.");
                }
                break;

            case 'confirmed':
                $confirmVal = (string) ($data[$field . '_confirmation'] ?? '');
                if ((string) $raw !== $confirmVal) {
                    $this->addError($field, "{$label} با تکرار آن مطابقت ندارد.");
                }
                break;

            case 'iran_mobile':
                if (!self::isValidIranMobile($str)) {
                    $this->addError($field, "{$label} باید یک شماره موبایل معتبر ایرانی (مانند ۰۹۱۲۳۴۵۶۷۸۹) باشد.");
                }
                break;

            case 'iran_phone':
                $digits = Digits::normalizePhone($str);
                if (strlen($digits) < 7 || strlen($digits) > 15) {
                    $this->addError($field, "فرمت {$label} معتبر نیست.");
                }
                break;

            case 'iran_national_id':
                if (!self::isValidIranNationalId($str)) {
                    $this->addError($field, "{$label} معتبر نیست.");
                }
                break;

            case 'iran_postal_code':
                if (!self::isValidIranPostalCode($str)) {
                    $this->addError($field, "{$label} باید یک کد پستی ۱۰ رقمی معتبر باشد.");
                }
                break;

            case 'sayadi_id':
                if (!self::isValidSayadiId($str)) {
                    $this->addError($field, "{$label} باید یک شناسه صیادی ۱۶ رقمی باشد.");
                }
                break;

            case 'boolean':
                if (!in_array($raw, [true, false, 0, 1, '0', '1', 'true', 'false', 'on', 'off'], true)) {
                    $this->addError($field, "مقدار {$label} معتبر نیست.");
                }
                break;
        }
    }
}
