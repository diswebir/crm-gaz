<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Crypto;
use App\Core\Database;
use App\Core\Digits;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\ValidationException;
use App\Core\Migrator;
use App\Core\Money;
use App\Core\Themes;
use App\Core\Validator;
use App\Repositories\SettingRepository;
use Database\Seeds\DefaultSeeder;
use RuntimeException;
use Throwable;

/**
 * Orchestrates environment checks, DB verification, config writing, migrations,
 * initial Super Admin & branding setup, and permanent installation locking.
 */
final class InstallService
{
    public const REQUIRED_EXTENSIONS = [
        'pdo', 'pdo_mysql', 'mbstring', 'json', 'openssl',
        'ctype', 'session', 'fileinfo', 'gd', 'xml', 'zlib',
    ];

    public const RECOMMENDED_EXTENSIONS = ['zip', 'curl', 'intl'];

    public const WRITABLE_DIRS = [
        'storage/config',
        'storage/logs',
        'storage/cache',
        'storage/cache/mpdf',
        'storage/cache/ratelimit',
        'storage/uploads',
        'storage/uploads/branding',
        'storage/uploads/private',
    ];

    public const LOGO_ALLOWED_MIMES = [
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'webp' => ['image/webp'],
    ];

    public const FAVICON_ALLOWED_MIMES = [
        'png' => ['image/png'],
        'ico' => ['image/x-icon', 'image/vnd.microsoft.icon', 'application/octet-stream'],
    ];

    public function __construct(private readonly Config $config)
    {
    }

    public function isLocked(): bool
    {
        if ($this->config->isInstalled()) {
            return true;
        }
        // Guard even if installed.lock was manually deleted while config + DB flag remain intact
        if (is_file($this->config->configFilePath())) {
            try {
                $db = Database::fromConfig((array) $this->config->get('db', []));
                $row = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'app_installed' LIMIT 1");
                return $row !== null && $row['setting_value'] === '1';
            } catch (Throwable) {
                return false;
            }
        }
        return false;
    }

    /** @return array<string, mixed> */
    public function checkEnvironment(): array
    {
        $phpOk = version_compare(PHP_VERSION, '8.1.0', '>=');
        $required = [];
        $allReqOk = $phpOk;

        foreach (self::REQUIRED_EXTENSIONS as $ext) {
            $loaded = extension_loaded($ext);
            $required[$ext] = $loaded;
            if (!$loaded) {
                $allReqOk = false;
            }
        }

        $recommended = [];
        foreach (self::RECOMMENDED_EXTENSIONS as $ext) {
            $recommended[$ext] = extension_loaded($ext);
        }

        $dirs = [];
        $root = $this->config->rootPath();
        foreach (self::WRITABLE_DIRS as $rel) {
            $full = $root . '/' . $rel;
            if (!is_dir($full)) {
                @mkdir($full, 0755, true);
            }
            $writable = is_dir($full) && is_writable($full);
            $dirs[$rel] = $writable;
            if (!$writable) {
                $allReqOk = false;
            }
        }

        $htaccessFiles = ['.htaccess', 'storage/.htaccess', 'app/.htaccess', 'database/.htaccess'];
        $htaccessOk = true;
        foreach ($htaccessFiles as $rel) {
            if (!is_file($root . '/' . $rel)) {
                $htaccessOk = false;
                break;
            }
        }

        return [
            'php_version' => PHP_VERSION,
            'php_ok' => $phpOk,
            'required_extensions' => $required,
            'recommended_extensions' => $recommended,
            'writable_dirs' => $dirs,
            'htaccess_ok' => $htaccessOk,
            'passed' => $allReqOk,
        ];
    }

    /**
     * Validate and test a live database connection.
     *
     * @param array<string, mixed> $dbInput
     * @return array<string, mixed> Normalized DB config + server version info
     */
    public function testDatabaseConnection(array $dbInput): array
    {
        $driver = strtolower(trim((string) ($dbInput['driver'] ?? 'mysql')));
        $allowSqlite = (bool) $this->config->get('db.allow_sqlite', false)
            || $this->config->envBool('ALLOW_SQLITE_INSTALL', false);

        if ($driver !== 'mysql' && !($driver === 'sqlite' && $allowSqlite)) {
            throw new ValidationException(['driver' => ['درایور دیتابیس انتخاب‌شده مجاز نیست.']]);
        }

        if ($driver === 'sqlite') {
            $dbPath = trim((string) ($dbInput['database'] ?? ''));
            if ($dbPath === '') {
                throw new ValidationException(['database' => ['مسیر فایل دیتابیس الزامی است.']]);
            }
            $normalized = ['driver' => 'sqlite', 'database' => $dbPath];
        } else {
            Validator::assert($dbInput, [
                'host' => 'required|max:190',
                'port' => 'required|integer|min_val:1|max_val:65535',
                'database' => 'required|max:128',
                'username' => 'required|max:128',
            ], [
                'host' => 'آدرس سرور دیتابیس (Host)',
                'port' => 'پورت',
                'database' => 'نام دیتابیس',
                'username' => 'نام کاربری دیتابیس',
            ]);

            $normalized = [
                'driver' => 'mysql',
                'host' => trim((string) $dbInput['host']),
                'port' => (int) Digits::toLatin((string) $dbInput['port']),
                'database' => trim((string) $dbInput['database']),
                'username' => trim((string) $dbInput['username']),
                'password' => (string) ($dbInput['password'] ?? ''),
                'charset' => 'utf8mb4',
            ];
        }

        try {
            $db = Database::fromConfig($normalized);
            $db->fetchColumn('SELECT 1');
            $version = $db->serverVersion();

            if ($db->isMysql()) {
                $engines = $db->fetchAll('SHOW ENGINES');
                $innodbOk = false;
                foreach ($engines as $eng) {
                    if (strcasecmp((string) ($eng['Engine'] ?? ''), 'InnoDB') === 0) {
                        $support = strtoupper((string) ($eng['Support'] ?? ''));
                        $innodbOk = in_array($support, ['YES', 'DEFAULT'], true);
                        break;
                    }
                }
                if (!$innodbOk) {
                    throw new ValidationException(['database' => ['موتور ذخیره‌سازی InnoDB روی سرور MySQL فعال نیست.']]);
                }

                $charset = $db->fetchOne("SHOW CHARACTER SET LIKE 'utf8mb4'");
                if ($charset === null) {
                    throw new ValidationException(['database' => ['کاراکترست utf8mb4 روی سرور MySQL پشتیبانی نمی‌شود.']]);
                }
            }

            return ['config' => $normalized, 'version' => $version];
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new ValidationException([
                'database' => ['اتصال به دیتابیس برقرار نشد. لطفاً نام دیتابیس، نام کاربری، رمز عبور و آدرس سرور را بررسی کنید.'],
            ]);
        }
    }

    /**
     * Render storage/config/app.php content as an executable PHP return array
     * so raw HTTP fetches never leak plaintext credentials even without .htaccess.
     *
     * @param array<string, mixed> $configData
     */
    public function renderConfigPhp(array $configData): string
    {
        return "<?php\n\ndeclare(strict_types=1);\n\n// Generated automatically by crm-gaz Installation Wizard.\n// Do not commit this file or expose it publicly.\n\nreturn " . var_export($configData, true) . ";\n";
    }

    /**
     * Execute full installation and permanently lock the wizard.
     *
     * @param array<string, mixed> $payload
     * @param (callable(string): string)|null $ddlPreprocessor Optional DDL adapter (test harness only)
     * @return array{admin_id:int, installed_at:string, app_key_hash:string}
     */
    public function install(array $payload, ?callable $ddlPreprocessor = null): array
    {
        if ($this->isLocked()) {
            throw new ConflictException('سیستم قبلاً نصب و قفل شده است.');
        }

        $dbConfig = (array) ($payload['db'] ?? []);
        $admin = (array) ($payload['admin'] ?? []);
        $branding = (array) ($payload['branding'] ?? []);
        $finance = (array) ($payload['finance'] ?? []);
        $theme = (array) ($payload['theme'] ?? []);
        $basePath = trim(str_replace('\\', '/', (string) ($payload['base_path'] ?? '')), " \t\n\r\0\x0B/");
        $normalizedBasePath = $basePath === '' ? '' : '/' . $basePath;

        // Validate all sections before mutating DB or disk
        Validator::assert($admin, [
            'full_name' => 'required|min:2|max:150',
            'username' => 'required|alpha_dash|min:3|max:80',
            'email' => 'nullable|email|max:150',
            'phone' => 'nullable|iran_mobile',
            'password' => 'required|min:8|max:128|confirmed',
        ], [
            'full_name' => 'نام و نام خانوادگی مدیرکل',
            'username' => 'نام کاربری',
            'email' => 'ایمیل',
            'phone' => 'شماره موبایل',
            'password' => 'رمز عبور',
        ]);

        Validator::assert($branding, [
            'brand_name' => 'required|min:2|max:150',
            'brand_tagline' => 'nullable|max:200',
            'contact_phone' => 'nullable|max:50',
            'contact_email' => 'nullable|email|max:150',
            'contact_address' => 'nullable|max:500',
            'invoice_header' => 'nullable|max:500',
            'invoice_footer' => 'nullable|max:500',
        ], [
            'brand_name' => 'نام برند / کارخانه',
            'contact_email' => 'ایمیل تماس',
        ]);

        $currency = strtoupper(trim((string) ($finance['currency_code'] ?? 'IRT')));
        if (!Money::isValidCurrency($currency)) {
            throw new ValidationException(['currency_code' => ['واحد پول انتخاب‌شده معتبر نیست.']]);
        }
        $thermalWidth = (int) ($finance['thermal_width_mm'] ?? 80);
        if (!in_array($thermalWidth, [58, 80], true)) {
            throw new ValidationException(['thermal_width_mm' => ['عرض کاغذ حرارتی باید ۵۸ یا ۸۰ میلی‌متر باشد.']]);
        }

        $palette = trim((string) ($theme['theme_palette'] ?? Themes::DEFAULT_PALETTE));
        if (!Themes::isValidPalette($palette)) {
            throw new ValidationException(['theme_palette' => ['پالت رنگی انتخاب‌شده معتبر نیست.']]);
        }
        $mode = trim((string) ($theme['theme_mode'] ?? Themes::DEFAULT_MODE));
        if (!Themes::isValidMode($mode)) {
            throw new ValidationException(['theme_mode' => ['حالت ظاهری انتخاب‌شده معتبر نیست.']]);
        }

        $dbCheck = $this->testDatabaseConnection($dbConfig);
        $cleanDb = $dbCheck['config'];
        $db = Database::fromConfig($cleanDb);

        // Ensure target DB is not already marked installed
        $settingRepo = new SettingRepository($db);
        $tempSettingService = new SettingService($settingRepo);
        if ($tempSettingService->isAppInstalledInDb()) {
            throw new ConflictException('این دیتابیس قبلاً راه‌اندازی و قفل شده است.');
        }

        // Run canonical migrations + idempotent default seed
        $migrationsDir = $this->config->rootPath() . '/database/migrations';
        if (!is_dir($migrationsDir)) {
            $migrationsDir = dirname(__DIR__, 2) . '/database/migrations';
        }
        $migrator = new Migrator($db, $migrationsDir, $ddlPreprocessor);
        $migrator->migrate();
        (new DefaultSeeder($db))->seed();

        $appKey = Crypto::generateKey();
        $cronToken = bin2hex(random_bytes(24));
        $installedAt = gmdate('Y-m-d H:i:s');

        $adminId = $db->transaction(static function (Database $d) use (
            $admin,
            $branding,
            $currency,
            $thermalWidth,
            $palette,
            $mode,
            $installedAt,
            $settingRepo,
            $appKey
        ): int {
            $roleId = (int) $d->fetchColumn("SELECT id FROM roles WHERE slug = 'super_admin' LIMIT 1");
            if ($roleId <= 0) {
                throw new RuntimeException('super_admin role missing after seed.');
            }

            $username = strtolower(trim((string) $admin['username']));
            $email = trim((string) ($admin['email'] ?? ''));
            $phoneRaw = trim((string) ($admin['phone'] ?? ''));
            $phone = $phoneRaw !== '' ? (Digits::normalizeMobile($phoneRaw) ?? $phoneRaw) : null;
            $hash = password_hash((string) $admin['password'], PASSWORD_DEFAULT);

            $d->execute(
                'INSERT INTO users (role_id, full_name, username, email, phone, password_hash, is_active, theme_mode, theme_palette, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, 1, ?, NULL, ?, ?)',
                [
                    $roleId,
                    trim((string) $admin['full_name']),
                    $username,
                    $email !== '' ? $email : null,
                    $phone,
                    $hash,
                    $mode,
                    $installedAt,
                    $installedAt,
                ]
            );
            $newAdminId = $d->lastInsertId();

            $settings = new SettingService($settingRepo, new Crypto($appKey));
            $settings->setMany([
                'app_installed' => '1',
                'installed_at' => $installedAt,
                'brand_name' => trim((string) $branding['brand_name']),
                'brand_tagline' => trim((string) ($branding['brand_tagline'] ?? '')),
                'contact_phone' => trim((string) ($branding['contact_phone'] ?? '')),
                'contact_email' => trim((string) ($branding['contact_email'] ?? '')),
                'contact_address' => trim((string) ($branding['contact_address'] ?? '')),
                'invoice_header' => trim((string) ($branding['invoice_header'] ?? '')),
                'invoice_footer' => trim((string) ($branding['invoice_footer'] ?? '')),
                'logo_light' => self::sanitizeBrandingFilename($branding['logo_light'] ?? null),
                'logo_dark' => self::sanitizeBrandingFilename($branding['logo_dark'] ?? null),
                'favicon' => self::sanitizeBrandingFilename($branding['favicon'] ?? null),
                'currency_code' => $currency,
                'thermal_width_mm' => (string) $thermalWidth,
                'invoice_prefix' => 'INV',
                'proforma_prefix' => 'PRF',
                'theme_palette' => $palette,
                'theme_mode' => $mode,
            ]);

            return $newAdminId;
        });

        // Persist config file & lock file atomically
        $configData = [
            'app' => [
                'debug' => false,
                'base_path' => $normalizedBasePath,
                'key' => $appKey,
                'cron_token' => $cronToken,
                'timezone' => 'UTC',
                'display_timezone' => 'Asia/Tehran',
            ],
            'db' => $cleanDb,
        ];

        $configDir = dirname($this->config->configFilePath());
        if (!is_dir($configDir) && !@mkdir($configDir, 0755, true)) {
            throw new RuntimeException('Unable to create storage/config directory.');
        }

        $this->writeAtomically($this->config->configFilePath(), $this->renderConfigPhp($configData), 0640);

        $fingerprint = hash('sha256', $appKey . '|' . $installedAt . '|' . $adminId);
        $lockPayload = "installed_at={$installedAt}Z\nfingerprint={$fingerprint}\n";
        $this->writeAtomically($this->config->lockFilePath(), $lockPayload, 0644);

        // Reflect new settings in current Config instance
        $this->config->set('app.key', $appKey);
        $this->config->set('app.cron_token', $cronToken);
        $this->config->set('app.base_path', $normalizedBasePath);
        $this->config->set('db', $cleanDb);

        return [
            'admin_id' => $adminId,
            'installed_at' => $installedAt,
            'app_key_hash' => hash('sha256', $appKey),
        ];
    }

    private function writeAtomically(string $path, string $content, int $mode): void
    {
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(6));
        if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
            throw new RuntimeException("Failed writing temporary file: {$tmp}");
        }
        @chmod($tmp, $mode);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException("Failed moving file into place: {$path}");
        }
    }

    public static function sanitizeBrandingFilename(mixed $value): string
    {
        if (!is_string($value)) {
            return '';
        }
        return preg_match('/^[a-f0-9]{32}\.(png|jpg|jpeg|webp|ico)$/', $value) === 1 ? $value : '';
    }
}
