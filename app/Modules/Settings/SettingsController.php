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
