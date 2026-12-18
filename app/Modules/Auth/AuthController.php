<?php
declare(strict_types=1);

namespace App\Modules\Auth;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Support\Audit;
use App\Support\PersianText;

final class AuthController
{
    public function showLogin(): void
    {
        if (Auth::check()) {
            redirect('/dashboard');
        }
        View::render('auth/login', ['csrf' => Csrf::token()], 'layouts/auth');
    }

    public function login(): void
    {
        if (Auth::check()) {
            redirect('/dashboard');
        }
        Session::setOld(['username' => (string)Request::input('username', '')]);
        $username = (string)Request::input('username', '');
        $password = (string)Request::input('password', '');
        $result = Auth::attempt($username, $password);
        if (!$result['ok']) {
            $error = match ($result['error'] ?? 'invalid') {
                'locked' => 'حساب شما به دلیل تلاش‌های ناموفق ۱۵ دقیقه قفل شد. لطفاً کمی بعد دوباره تلاش کنید.',
                default  => 'نام کاربری یا رمز عبور اشتباه است.',
            };
            Session::flash('error', $error);
            redirect('/login');
        }
        Session::clearOld();
        $user = Auth::user();
        if ((int)($user['must_change_password'] ?? 0) === 1) {
            redirect('/change-password');
        }
        redirect('/dashboard');
    }

    public function logout(): void
    {
        Auth::logout();
        redirect('/login');
    }

    public function showChangePassword(): void
    {
        Auth::requireLogin();
        View::render('auth/change-password', []);
    }

    public function changePassword(): void
    {
        $user = Auth::requireLogin();
        $current = (string)Request::input('current_password', '');
        $new = (string)Request::input('new_password', '');
        $confirm = (string)Request::input('confirm_password', '');

        $row = Database::row('SELECT password_hash FROM users WHERE id = ?', [(int)$user['id']]);
        if ($row === null || !password_verify($current, (string)$row['password_hash'])) {
            Session::flash('error', 'رمز عبور فعلی اشتباه است.');
            redirect('/change-password');
        }
        if (mb_strlen($new) < 8) {
            Session::flash('error', 'رمز عبور جدید باید حداقل ۸ کاراکتر باشد.');
            redirect('/change-password');
        }
        if ($new !== $confirm) {
            Session::flash('error', 'تکرار رمز عبور جدید یکسان نیست.');
            redirect('/change-password');
        }
        Database::execute('UPDATE users SET password_hash = ?, must_change_password = 0, updated_at = ? WHERE id = ?', [
            password_hash($new, PASSWORD_BCRYPT, ['cost' => 12]),
            \App\Support\Clock::nowUtcString(),
            (int)$user['id'],
        ]);
        Audit::log('staff.edit', 'user', (int)$user['id'], ['field' => 'password']);
        Session::flash('success', 'رمز عبور با موفقیت تغییر کرد.');
        redirect('/dashboard');
    }
}
