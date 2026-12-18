<?php
declare(strict_types=1);

namespace App\Modules\Sales;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Support\Audit;
use App\Support\Clock;
use App\Support\Money;

final class ShippingController
{
    public function index(): void
    {
        Auth::requirePerm('settings.manage');
        $methods = Database::all('SELECT * FROM shipping_methods ORDER BY sort_order, id');
        View::render('shipping/index', ['methods' => $methods]);
    }

    public function store(): void
    {
        Auth::requirePerm('settings.manage');
        $name = trim((string)Request::input('name', ''));
        $fee = Money::parse(Request::input('fee', '0'));
        $sort = (int)\App\Support\PersianText::toEn((string)Request::input('sort_order', '0'));
        if (mb_strlen($name) < 2) {
            Session::flash('error', 'نام روش ارسال را کامل وارد کنید.');
            redirect('/settings/shipping');
        }
        Database::execute('INSERT INTO shipping_methods (name, fee, sort_order, is_active, created_at, updated_at) VALUES (?, ?, ?, 1, ?, ?)', [
            $name,
            $fee,
            $sort,
            Clock::nowUtcString(),
            Clock::nowUtcString(),
        ]);
        Audit::log('settings.update', 'shipping_method', null, ['name' => $name]);
        Session::flash('success', 'روش ارسال جدید اضافه شد.');
        redirect('/settings/shipping');
    }

    public function update(string $id): void
    {
        Auth::requirePerm('settings.manage');
        $name = trim((string)Request::input('name', ''));
        $fee = Money::parse(Request::input('fee', '0'));
        $sort = (int)\App\Support\PersianText::toEn((string)Request::input('sort_order', '0'));
        if (mb_strlen($name) < 2) {
            Session::flash('error', 'نام روش ارسال معتبر نیست.');
            redirect('/settings/shipping');
        }
        Database::execute('UPDATE shipping_methods SET name = ?, fee = ?, sort_order = ?, updated_at = ? WHERE id = ?', [
            $name,
            $fee,
            $sort,
            Clock::nowUtcString(),
            (int)$id,
        ]);
        Audit::log('settings.update', 'shipping_method', (int)$id, ['name' => $name]);
        Session::flash('success', 'روش ارسال ذخیره شد.');
        redirect('/settings/shipping');
    }

    public function toggle(string $id): void
    {
        Auth::requirePerm('settings.manage');
        Database::execute('UPDATE shipping_methods SET is_active = 1 - is_active, updated_at = ? WHERE id = ?', [
            Clock::nowUtcString(),
            (int)$id,
        ]);
        Audit::log('settings.update', 'shipping_method', (int)$id, ['toggle' => true]);
        redirect('/settings/shipping');
    }
}
