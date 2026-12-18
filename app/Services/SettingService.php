<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Crypto;
use App\Core\Money;
use App\Core\Themes;
use App\Repositories\SettingRepository;
use RuntimeException;

final class SettingService
{
    /** @var array<string, ?string>|null */
    private ?array $cache = null;

    public function __construct(
        private readonly SettingRepository $repo,
        private readonly ?Crypto $crypto = null
    ) {
    }

    public function flushCache(): void
    {
        $this->cache = null;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->loadAll();
        if (!array_key_exists($key, $all) || $all[$key] === null) {
            return $default;
        }
        return $all[$key];
    }

    public function getString(string $key, string $default = ''): string
    {
        $val = $this->get($key, $default);
        return is_scalar($val) ? (string) $val : $default;
    }

    public function set(string $key, mixed $value, bool $encrypt = false): void
    {
        $str = $value === null ? null : (string) $value;
        $stored = $str;

        if ($encrypt && $str !== null && $str !== '') {
            if ($this->crypto === null) {
                throw new RuntimeException('Crypto service is required to store encrypted settings.');
            }
            $stored = $this->crypto->encrypt($str);
        } else {
            $encrypt = false;
        }

        $this->repo->set($key, $stored, $encrypt);
        if ($this->cache !== null) {
            $this->cache[$key] = $str;
        }
    }

    /** @param array<string, mixed> $pairs */
    public function setMany(array $pairs, bool $encrypt = false): void
    {
        foreach ($pairs as $k => $v) {
            $this->set((string) $k, $v, $encrypt);
        }
    }

    public function isAppInstalledInDb(): bool
    {
        try {
            $row = $this->repo->get('app_installed');
            return $row !== null && $row['setting_value'] === '1';
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array<string, mixed> */
    public function branding(): array
    {
        $logoLight = $this->getString('logo_light', '');
        $logoDark = $this->getString('logo_dark', '');
        $favicon = $this->getString('favicon', '');

        return [
            'brand_name' => $this->getString('brand_name', 'سیستم مدیریت فروش گز'),
            'brand_tagline' => $this->getString('brand_tagline', ''),
            'contact_phone' => $this->getString('contact_phone', ''),
            'contact_email' => $this->getString('contact_email', ''),
            'contact_address' => $this->getString('contact_address', ''),
            'company_tax_id' => $this->getString('company_tax_id', ''),
            'invoice_header' => $this->getString('invoice_header', ''),
            'invoice_footer' => $this->getString('invoice_footer', ''),
            'logo_light' => $logoLight,
            'logo_dark' => $logoDark,
            'favicon' => $favicon,
            'logo_light_url' => $logoLight !== '' ? url('/media/branding/' . $logoLight) : null,
            'logo_dark_url' => $logoDark !== '' ? url('/media/branding/' . $logoDark) : null,
            'favicon_url' => $favicon !== '' ? url('/media/branding/' . $favicon) : null,
        ];
    }

    public function currencyCode(): string
    {
        $code = strtoupper($this->getString('currency_code', 'IRT'));
        return Money::isValidCurrency($code) ? $code : 'IRT';
    }

    public function thermalWidth(): int
    {
        $w = (int) $this->getString('thermal_width_mm', '80');
        return in_array($w, [58, 80], true) ? $w : 80;
    }

    public function invoicePrefix(): string
    {
        $prefix = strtoupper(trim($this->getString('invoice_prefix', 'INV')));
        return preg_match('/^[A-Z0-9-]{1,10}$/', $prefix) === 1 ? $prefix : 'INV';
    }

    public function proformaPrefix(): string
    {
        $prefix = strtoupper(trim($this->getString('proforma_prefix', 'PRF')));
        return preg_match('/^[A-Z0-9-]{1,10}$/', $prefix) === 1 ? $prefix : 'PRF';
    }

    public function defaultPalette(): string
    {
        return Themes::sanitizePalette($this->getString('theme_palette', Themes::DEFAULT_PALETTE));
    }

    public function defaultMode(): string
    {
        return Themes::sanitizeMode($this->getString('theme_mode', Themes::DEFAULT_MODE));
    }

    /** @return array<string, ?string> */
    private function loadAll(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $raw = $this->repo->all();
        $resolved = [];
        foreach ($raw as $key => $entry) {
            $val = $entry['setting_value'];
            if ($entry['is_encrypted'] === 1 && $val !== null && $val !== '') {
                $val = $this->crypto !== null ? $this->crypto->decrypt($val) : null;
            }
            $resolved[$key] = $val;
        }

        $this->cache = $resolved;
        return $this->cache;
    }
}
