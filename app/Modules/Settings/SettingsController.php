<?php
declare(strict_types=1);

namespace App\Modules\Settings;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Support\Audit;
use App\Support\Clock;
use App\Support\PersianText;
use App\Support\Settings;

final class SettingsController
{
    public function index(): void
    {
        Auth::requirePerm('settings.manage');
        View::render('settings/index', [
            'settings' => Settings::all(),
            'themes' => ['pistachio', 'saffron', 'turquoise', 'slate', 'charcoal'],
            'loyaltyTiers' => \App\Support\Loyalty::tiers(),
        ]);
    }

    public function update(): void
    {
        Auth::requirePerm('settings.manage');
        $section = (string)Request::input('section', 'general');

        if ($section === 'general') {
            $currency = strtoupper((string)Request::input('currency', 'TOMAN'));
            Settings::set('currency', in_array($currency, ['TOMAN', 'RIAL'], true) ? $currency : 'TOMAN');
            $prefix = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', (string)Request::input('invoice_prefix', 'INV'))) ?: 'INV';
            Settings::set('invoice_prefix', $prefix);
            $tax = (float)PersianText::toEn((string)Request::input('tax_rate_default', '10'));
            Settings::set('tax_rate_default', (string)max(0, min(100, $tax)));
        } elseif ($section === 'branding') {
            foreach (['brand_name', 'brand_tagline', 'brand_address', 'brand_site', 'brand_invoice_header', 'brand_invoice_footer', 'brand_receipt_thanks'] as $key) {
                Settings::set($key, trim((string)Request::input($key, '')));
            }
            $phone = PersianText::normalizePhone((string)Request::input('brand_phone', ''));
            Settings::set('brand_phone', $phone);
        } elseif ($section === 'loyalty') {
            $rows = $this->validatedLoyaltyRows();
            if (is_string($rows)) {
                Session::flash('error', $rows);
                redirect('/settings');
            }
            Database::tx(static function () use ($rows) {
                Database::execute('DELETE FROM loyalty_tiers');
                foreach ($rows as $r) {
                    Database::insert(
                        'INSERT INTO loyalty_tiers (name_fa, min_spend, min_orders, discount_pct, color, sort_order, created_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?)',
                        [$r['name_fa'], $r['min_spend'], $r['min_orders'], $r['discount_pct'], $r['color'], $r['sort_order'], Clock::nowUtcString()]
                    );
                }
            });
        } elseif ($section === 'theme') {
            $theme = (string)Request::input('default_theme', 'pistachio');
            if (in_array($theme, ['pistachio', 'saffron', 'turquoise', 'slate', 'charcoal'], true)) {
                Settings::set('default_theme', $theme);
            }
            $mode = (string)Request::input('default_mode', 'light');
            if (in_array($mode, ['light', 'dark', 'system'], true)) {
                Settings::set('default_mode', $mode);
            }
        } else {
            Session::flash('error', 'بخش تنظیمات نامعتبر است.');
            redirect('/settings');
        }

        Audit::log('settings.update', 'settings', $section, []);
        Session::flash('success', 'تنظیمات ذخیره شد.');
        redirect('/settings');
    }

    /** @return array<int,array<string,mixed>>|string */
    private function validatedLoyaltyRows(): array|string
    {
        $names = (array)($_POST['tier_name'] ?? []);
        $spends = (array)($_POST['tier_min_spend'] ?? []);
        $orders = (array)($_POST['tier_min_orders'] ?? []);
        $discounts = (array)($_POST['tier_discount_pct'] ?? []);
        $colors = (array)($_POST['tier_color'] ?? []);
        $rows = [];
        foreach ($names as $i => $rawName) {
            $name = trim((string)$rawName);
            if ($name === '') {
                continue; // blank row = skipped (lets the UI offer an empty "new tier" row)
            }
            if (mb_strlen($name) > 60) {
                return 'نام هر سطح حداکثر ۶۰ کاراکتر است.';
            }
            $minSpend = (int)PersianText::toEn((string)($spends[$i] ?? '0'));
            $minOrders = (int)PersianText::toEn((string)($orders[$i] ?? '0'));
            if ($minSpend < 0 || $minOrders < 0) {
                return 'آستانه‌های سطح نمی‌توانند منفی باشند.';
            }
            $discRaw = trim(PersianText::toEn((string)($discounts[$i] ?? '')));
            $discount = $discRaw === '' ? null : max(0.0, min(100.0, (float)$discRaw));
            $color = preg_replace('/[^a-z_]/', '', strtolower((string)($colors[$i] ?? 'slate'))) ?: 'slate';
            if (!in_array($color, ['amber', 'slate', 'saffron', 'pistachio', 'turquoise'], true)) {
                $color = 'slate';
            }
            $rows[] = ['name_fa' => $name, 'min_spend' => $minSpend, 'min_orders' => $minOrders, 'discount_pct' => $discount, 'color' => $color, 'sort_order' => count($rows) + 1];
        }
        if ($rows === []) {
            return 'حداقل یک سطح وفاداری باید تعریف شود.';
        }
        return $rows;
    }

    // ---------- Bot settings (FR-17, ENH-04) — super_admin only ----------

    private function requireSuperAdmin(): array
    {
        $user = Auth::requireLogin();
        if (($user['role'] ?? '') !== 'super_admin') {
            throw new \App\Core\HttpException(403, 'forbidden');
        }
        return $user;
    }

    private static function maskSecret(?string $value): string
    {
        $v = trim((string)$value);
        if ($v === '') {
            return '';
        }
        return '••••••••' . substr($v, -8);
    }

    public function bots(): void
    {
        $this->requireSuperAdmin();
        $s = Settings::all();
        View::render('settings/bots', [
            'settings' => $s,
            'baleTokenMasked' => self::maskSecret($s['bale_token'] ?? ''),
            'telegramTokenMasked' => self::maskSecret($s['telegram_token'] ?? ''),
            'pendingJobs' => \App\Support\Jobs::pendingCount(),
        ]);
    }

    public function botsUpdate(): void
    {
        $this->requireSuperAdmin();
        Settings::set('bot_enabled', Request::input('bot_enabled') ? '1' : '0');
        $provider = (string)Request::input('bot_provider', 'bale');
        Settings::set('bot_provider', in_array($provider, ['bale', 'telegram'], true) ? $provider : 'bale');
        $baleToken = trim((string)Request::input('bale_token', ''));
        if ($baleToken !== '' && !str_starts_with($baleToken, '••••••••')) {
            Settings::set('bale_token', $baleToken);
        }
        $tgToken = trim((string)Request::input('telegram_token', ''));
        if ($tgToken !== '' && !str_starts_with($tgToken, '••••••••')) {
            Settings::set('telegram_token', $tgToken);
        }
        Settings::set('bale_base_url', rtrim(trim((string)Request::input('bale_base_url', 'https://tapi.bale.ai')), '/'));
        Settings::set('telegram_base_url', rtrim(trim((string)Request::input('telegram_base_url', 'https://api.telegram.org')), '/'));
        $chatIds = trim(PersianText::toEn((string)Request::input('bot_chat_ids', '')));
        $chatIds = preg_replace('/[^0-9,\-\s@]/', '', $chatIds) ?? '';
        Settings::set('bot_chat_ids', trim(preg_replace('/\s*,\s*/', ',', $chatIds) ?? '', ','));
        foreach (['bot_notify_customer', 'bot_notify_invoice', 'bot_notify_check_due', 'cron_backup'] as $flag) {
            Settings::set($flag, Request::input($flag) ? '1' : '0');
        }
        Audit::log('settings.update', 'settings', 'bots', []);
        Session::flash('success', 'تنظیمات ربات ذخیره شد.');
        redirect('/settings/bots');
    }

    public function botsTest(): void
    {
        $this->requireSuperAdmin();
        $s = Settings::all();
        $provider = (string)($s['bot_provider'] ?? 'bale');
        $text = "✅ پیام تست از CRM گز — " . \App\Support\Jalali::format(Clock::nowUtcString(), 'datetime');
        $result = \App\Support\BotClient::send($provider, $s, $text);
        if ($result['ok']) {
            Session::flash('success', 'پیام تست ارسال شد؛ گفتگوهای تنظیم‌شده را بررسی کنید.');
        } else {
            Session::flash('error', 'ارسال ناموفق: ' . ($result['error'] ?? 'خطای نامشخص'));
        }
        redirect('/settings/bots');
    }

    public function botsRegenerateCronKey(): void
    {
        $this->requireSuperAdmin();
        Settings::set('cron_key', bin2hex(random_bytes(24)));
        Audit::log('settings.update', 'settings', 'cron_key', []);
        Session::flash('success', 'کلید کران جدید ساخته شد؛ آدرس قبلی از این لحظه بی‌اعتبار است.');
        redirect('/settings/bots');
    }

    /** Persist the per-user theme preference (called via fetch from the topbar). */
    public function themePreference(): void
    {
        $user = Auth::requireLogin();
        $pref = (string)Request::input('theme_pref', 'default');
        $valid = ['default', 'light', 'dark'];
        foreach (['pistachio', 'saffron', 'turquoise', 'slate', 'charcoal'] as $p) {
            $valid[] = $p . '/light';
            $valid[] = $p . '/dark';
        }
        if (!in_array($pref, $valid, true)) {
            $pref = 'default';
        }
        Database::execute('UPDATE users SET theme_pref = ?, updated_at = ? WHERE id = ?', [
            $pref === 'default' ? null : $pref,
            Clock::nowUtcString(),
            (int)$user['id'],
        ]);
        Response::json(['ok' => true, 'theme_pref' => $pref]);
    }
}
