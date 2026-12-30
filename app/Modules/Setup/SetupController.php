<?php
declare(strict_types=1);

namespace App\Modules\Setup;

use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Support\Audit;
use App\Support\Clock;
use App\Support\Migrator;
use App\Support\PersianText;
use App\Support\Settings;

/**
 * Installation wizard (FR-00): env health → DB + migrations → super admin →
 * white-label → currency → theme → permanent lock.
 * Accessible only while storage/installed.lock and settings.wizard_completed are absent/0,
 * unless CRM_SETUP_RESET=1 is set in the environment (.htaccess SetEnv).
 */
final class SetupController
{
    private function lockWrite(): void
    {
        $dir = Config::basePath() . '/storage';
        $lock = $dir . '/installed.lock';
        @file_put_contents($lock, json_encode(['installed_at' => Clock::nowUtcString()], JSON_UNESCAPED_SLASHES), LOCK_EX);
        chmod($lock, 0644);
    }

    /** @return array<int,array{label:string, ok:bool, detail:string, blocker:bool}> */
    private function healthChecks(): array
    {
        $base = Config::basePath();
        $phpOk = version_compare(PHP_VERSION, '8.1.0', '>=');
        $checks = [
            ['label' => 'نسخه PHP (≥ 8.1)', 'ok' => $phpOk, 'detail' => 'PHP ' . PHP_VERSION, 'blocker' => true],
            ['label' => 'افزونه pdo_mysql', 'ok' => extension_loaded('pdo_mysql'), 'detail' => extension_loaded('pdo_mysql') ? 'فعال است' : 'در MultiPHP Manager هاست آن را فعال کنید', 'blocker' => true],
            ['label' => 'افزونه mbstring', 'ok' => extension_loaded('mbstring'), 'detail' => extension_loaded('mbstring') ? 'فعال است' : 'غیرفعال — برای بهترین سازگاری فعال کنید', 'blocker' => false],
            ['label' => 'افزونه zip (خروجی Excel)', 'ok' => extension_loaded('zip'), 'detail' => extension_loaded('zip') ? 'فعال است' : 'غیرفعال — خروجی‌ها خودکار به CSV با BOM تبدیل می‌شوند', 'blocker' => false],
            ['label' => 'پوشه storage/logs قابل نوشتن', 'ok' => is_writable($base . '/storage/logs'), 'detail' => $base . '/storage/logs', 'blocker' => true],
            ['label' => 'پوشه uploads قابل نوشتن', 'ok' => is_writable($base . '/uploads'), 'detail' => $base . '/uploads', 'blocker' => true],
            ['label' => 'پوشه storage/backups قابل نوشتن', 'ok' => is_writable($base . '/storage/backups'), 'detail' => $base . '/storage/backups', 'blocker' => true],
            ['label' => 'فایل config/config.php قابل ساخت', 'ok' => is_writable($base . '/config'), 'detail' => $base . '/config', 'blocker' => true],
        ];
        return $checks;
    }

    public function welcome(): void
    {
        $checks = $this->healthChecks();
        $blockers = array_filter($checks, static fn($c) => $c['blocker'] && !$c['ok']);
        View::render('setup/welcome', [
            'checks' => $checks,
            'hasBlockers' => count($blockers) > 0,
            'step' => 1,
        ], 'layouts/setup');
    }

    public function database(): void
    {
        $checks = $this->healthChecks();
        foreach ($checks as $c) {
            if ($c['blocker'] && !$c['ok']) {
                Session::flash('error', 'ابتدا پیش‌نیازهای سیستمی (' . $c['label'] . ') را برطرف کنید.');
                redirect('/setup');
            }
        }

        $host = trim((string)Request::input('db_host', 'localhost'));
        $port = (int)Request::enDigits('db_port', '3306');
        $name = trim((string)Request::input('db_name', ''));
        $user = trim((string)Request::input('db_user', ''));
        $pass = (string)Request::input('db_pass', '');
        if ($name === '' || $user === '') {
            Session::flash('error', 'نام دیتابیس و نام کاربری الزامی است.');
            redirect('/setup');
        }

        // Write config/config.php first so Migrator can connect.
        $configPath = Config::basePath() . '/config/config.php';
        $secret = bin2hex(random_bytes(32));
        $export = "<?php\nreturn " . var_export([
            'app' => ['env' => 'production', 'debug' => false, 'secret' => $secret, 'name' => 'CRM گز'],
            'db'  => ['host' => $host, 'port' => $port, 'name' => $name, 'user' => $user, 'pass' => $pass, 'charset' => 'utf8mb4'],
        ], true) . ";\n";
        if (@file_put_contents($configPath, $export, LOCK_EX) === false) {
            Session::flash('error', 'ساخت فایل config/config.php ممکن نشد؛ دسترسی نوشتن پوشه config را بررسی کنید.');
            redirect('/setup');
        }
        chmod($configPath, 0640);

        try {
            Database::pdo()->query('SELECT 1');
            Migrator::applyAll();
        } catch (\Throwable $e) {
            @unlink($configPath);
            $hint = 'اتصال به دیتابیس برقرار نشد. نام دیتابیس/کاربر/رمز و ساخت دیتابیس در phpMyAdmin را بررسی کنید.';
            Session::flash('error', $hint);
            redirect('/setup');
        }

        Session::set('setup_done_db', true);
        redirect('/setup/admin');
    }

    public function admin(): void
    {
        $this->requireDbStep();
        View::render('setup/admin', ['step' => 2], 'layouts/setup');
    }

    public function saveAdmin(): void
    {
        $this->requireDbStep();
        Session::setOld(Request::all());
        $fullName = trim((string)Request::input('full_name', ''));
        $username = trim(PersianText::toEn((string)Request::input('username', '')));
        $phone = PersianText::normalizePhone((string)Request::input('phone', ''));
        $password = (string)Request::input('password', '');
        $confirm = (string)Request::input('password_confirm', '');

        if (mb_strlen($fullName) < 3) {
            Session::flash('error', 'نام و نام خانوادگی را کامل وارد کنید.');
            redirect('/setup/admin');
        }
        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_\-]{2,79}$/', $username)) {
            Session::flash('error', 'نام کاربری باید با حرف انگلیسی شروع شود و فقط شامل حروف/عدد/خط تیره باشد (۳ تا ۸۰ کاراکتر).');
            redirect('/setup/admin');
        }
        if (mb_strlen($password) < 8) {
            Session::flash('error', 'رمز عبور باید حداقل ۸ کاراکتر باشد.');
            redirect('/setup/admin');
        }
        if ($password !== $confirm) {
            Session::flash('error', 'تکرار رمز عبور یکسان نیست.');
            redirect('/setup/admin');
        }
        $exists = Database::val('SELECT id FROM users WHERE username = ?', [$username]);
        if ($exists !== null) {
            Session::flash('error', 'این نام کاربری قبلاً ثبت شده است.');
            redirect('/setup/admin');
        }
        $roleId = (int)Database::val("SELECT id FROM roles WHERE name = 'super_admin'");
        Database::execute(
            'INSERT INTO users (full_name, username, phone, password_hash, role_id, must_change_password, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 0, 1, ?, ?)',
            [$fullName, $username, $phone !== '' ? $phone : null, password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]), $roleId, Clock::nowUtcString(), Clock::nowUtcString()]
        );
        Session::clearOld();
        Session::set('setup_done_admin', true);
        redirect('/setup/branding');
    }

    public function branding(): void
    {
        $this->requireDbStep();
        View::render('setup/branding', ['step' => 3], 'layouts/setup');
    }

    public function saveBranding(): void
    {
        $this->requireDbStep();
        Session::setOld(Request::all());

        $map = [
            'brand_name' => trim((string)Request::input('brand_name', '')),
            'brand_tagline' => trim((string)Request::input('brand_tagline', '')),
            'brand_phone' => PersianText::normalizePhone((string)Request::input('brand_phone', '')),
            'brand_address' => trim((string)Request::input('brand_address', '')),
            'brand_site' => trim((string)Request::input('brand_site', '')),
            'brand_invoice_header' => trim((string)Request::input('brand_invoice_header', '')),
            'brand_invoice_footer' => trim((string)Request::input('brand_invoice_footer', '')),
            'brand_receipt_thanks' => trim((string)Request::input('brand_receipt_thanks', '')),
        ];
        if (mb_strlen($map['brand_name']) < 2) {
            Session::flash('error', 'نام کارخانه/برند الزامی است.');
            redirect('/setup/branding');
        }

        // Logo uploads (raster images only, max 512KB each)
        foreach (['logo_light', 'logo_dark', 'favicon'] as $field) {
            $file = Request::file($field);
            if ($file === null) {
                continue;
            }
            $saved = $this->saveImageUpload($file, 'brand');
            if (!$saved['ok']) {
                Session::flash('error', $saved['error']);
                redirect('/setup/branding');
            }
            $map['brand_' . $field] = $saved['path'];
        }

        foreach ($map as $k => $v) {
            Settings::set($k, $v);
        }
        Session::clearOld();
        Session::set('setup_done_branding', true);
        redirect('/setup/currency');
    }

    public function currency(): void
    {
        $this->requireDbStep();
        View::render('setup/currency', ['currency' => Settings::get('currency', 'TOMAN'), 'step' => 4], 'layouts/setup');
    }

    public function saveCurrency(): void
    {
        $this->requireDbStep();
        $currency = strtoupper((string)Request::input('currency', 'TOMAN'));
        if (!in_array($currency, ['TOMAN', 'RIAL'], true)) {
            $currency = 'TOMAN';
        }
        Settings::set('currency', $currency);
        Session::set('setup_done_currency', true);
        redirect('/setup/theme');
    }

    public function theme(): void
    {
        $this->requireDbStep();
        View::render('setup/theme', [
            'step' => 5,
            'themes' => ['pistachio', 'saffron', 'turquoise', 'slate', 'charcoal'],
            'selected' => Settings::get('default_theme', 'pistachio'),
            'mode' => Settings::get('default_mode', 'light'),
        ], 'layouts/setup');
    }

    public function finish(): void
    {
        $this->requireDbStep();
        $theme = (string)Request::input('theme', 'pistachio');
        $mode = (string)Request::input('mode', 'light');
        if (!in_array($theme, ['pistachio', 'saffron', 'turquoise', 'slate', 'charcoal'], true)) {
            $theme = 'pistachio';
        }
        if (!in_array($mode, ['light', 'dark', 'system'], true)) {
            $mode = 'light';
        }
        Settings::set('default_theme', $theme);
        Settings::set('default_mode', $mode);
        Settings::set('wizard_completed', '1');
        $this->lockWrite();
        Audit::log('setup.completed', 'system', null, ['theme' => $theme, 'mode' => $mode]);
        Session::flash('success', 'نصب با موفقیت انجام شد! با نام کاربری مدیر ارشد وارد شوید.');
        redirect('/login');
    }

    // ---- helpers ----------------------------------------------------------

    private function requireDbStep(): void
    {
        if (!Session::get('setup_done_db')) {
            if (Config::installed()) {
                // Resume mid-setup is fine once DB config exists.
                return;
            }
            redirect('/setup');
        }
    }

    /** @param array{tmp_name:string,name:string,size:int,error:int} $file */
    private function saveImageUpload(array $file, string $subdir): array
    {
        if ($file['size'] > 512 * 1024) {
            return ['ok' => false, 'error' => 'حجم فایل بیش از ۵۱۲ کیلوبایت است.'];
        }
        $tmp = $file['tmp_name'];
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file($tmp);
        $ext = match ($mime) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            default => null,
        };
        if ($ext === null) {
            return ['ok' => false, 'error' => 'فرمت فایل باید PNG/JPEG/WEBP/GIF باشد (SVG به دلایل امنیتی پذیرفته نمی‌شود).'];
        }
        $dir = Config::basePath() . '/uploads/' . $subdir;
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $name = $subdir . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (!@move_uploaded_file($tmp, $dir . '/' . $name)) {
            return ['ok' => false, 'error' => 'ذخیره فایل ممکن نشد.'];
        }
        return ['ok' => true, 'path' => 'uploads/' . $subdir . '/' . $name];
    }
}
