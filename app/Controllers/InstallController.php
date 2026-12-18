<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\ValidationException;
use App\Core\Money;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Themes;
use App\Core\Upload;
use App\Core\Validator;
use App\Core\View;
use App\Services\InstallService;

final class InstallController
{
    private const SESSION_KEY = '_install_wizard';

    public function __construct(
        private readonly Config $config,
        private readonly Session $session,
        private readonly View $view,
        private readonly InstallService $installer,
        private readonly Upload $upload
    ) {
    }

    public function index(Request $request): Response
    {
        return Response::redirect($request->basePath() . '/install/step/1');
    }

    public function step1(Request $request): Response
    {
        $state = $this->state();
        $envCheck = $this->installer->checkEnvironment();
        $savedDb = (array) ($state['db'] ?? []);

        $dbForm = [
            'host' => (string) ($savedDb['host'] ?? $this->config->get('db.host', 'localhost')),
            'port' => (string) ($savedDb['port'] ?? $this->config->get('db.port', 3306)),
            'database' => (string) ($savedDb['database'] ?? $this->config->get('db.database', '')),
            'username' => (string) ($savedDb['username'] ?? $this->config->get('db.username', '')),
            'has_saved_password' => array_key_exists('password', $savedDb) || ((string) $this->config->get('db.password', '') !== ''),
        ];
        $basePath = (string) ($state['base_path'] ?? $this->config->basePath());

        return Response::html($this->view->render('install/step1', [
            'title' => 'مرحله ۱: بررسی سرور و دیتابیس',
            'wizardStep' => 1,
            'envCheck' => $envCheck,
            'hasEnvFile' => $this->config->hasEnvFile(),
            'dbForm' => $dbForm,
            'basePath' => $basePath,
        ], 'layouts/install'));
    }

    public function postStep1(Request $request): Response
    {
        $envCheck = $this->installer->checkEnvironment();
        if (!$envCheck['passed']) {
            $this->session->flash('error', 'پیش از ادامه، لطفاً تمام پیش‌نیازهای الزامی PHP و دسترسی نوشتن پوشه‌ها را برطرف کنید.');
            return Response::redirect($request->basePath() . '/install/step/1');
        }

        $state = $this->state();
        $password = (string) $request->input('password', '');
        if ($password === '') {
            if (isset($state['db']['password'])) {
                $password = (string) $state['db']['password'];
            } else {
                $password = (string) $this->config->get('db.password', '');
            }
        }

        $dbInput = [
            'driver' => strtolower(trim((string) $request->input('driver', 'mysql'))),
            'host' => trim((string) $request->input('host', '')),
            'port' => trim((string) $request->input('port', '3306')),
            'database' => trim((string) $request->input('database', '')),
            'username' => trim((string) $request->input('username', '')),
            'password' => $password,
        ];

        $result = $this->installer->testDatabaseConnection($dbInput);
        $state['db'] = $result['config'];
        $state['db_version'] = $result['version'];
        $state['base_path'] = trim((string) $request->input('base_path', $this->config->basePath()));
        $state['step1_done'] = true;
        $this->saveState($state);

        $this->session->flash('success', 'اتصال به دیتابیس MySQL با موفقیت برقرار شد.');
        return Response::redirect($request->basePath() . '/install/step/2');
    }

    public function step2(Request $request): Response
    {
        $state = $this->state();
        if (empty($state['step1_done'])) {
            return Response::redirect($request->basePath() . '/install/step/1');
        }

        $admin = (array) ($state['admin'] ?? []);
        return Response::html($this->view->render('install/step2', [
            'title' => 'مرحله ۲: ساخت حساب مدیرکل',
            'wizardStep' => 2,
            'admin' => [
                'full_name' => (string) ($admin['full_name'] ?? ''),
                'username' => (string) ($admin['username'] ?? ''),
                'email' => (string) ($admin['email'] ?? ''),
                'phone' => (string) ($admin['phone'] ?? ''),
                'has_saved_password' => !empty($admin['password']),
            ],
        ], 'layouts/install'));
    }

    public function postStep2(Request $request): Response
    {
        $state = $this->state();
        if (empty($state['step1_done'])) {
            return Response::redirect($request->basePath() . '/install/step/1');
        }

        $data = [
            'full_name' => trim((string) $request->input('full_name', '')),
            'username' => strtolower(trim((string) $request->input('username', ''))),
            'email' => trim((string) $request->input('email', '')),
            'phone' => trim((string) $request->input('phone', '')),
            'password' => (string) $request->input('password', ''),
            'password_confirmation' => (string) $request->input('password_confirmation', ''),
        ];

        $keepSaved = $data['password'] === '' && !empty($state['admin']['password']);
        if ($keepSaved) {
            $data['password'] = (string) $state['admin']['password'];
            $data['password_confirmation'] = $data['password'];
        }

        Validator::assert($data, [
            'full_name' => 'required|min:2|max:150',
            'username' => 'required|alpha_dash|min:3|max:80',
            'email' => 'nullable|email|max:150',
            'phone' => 'nullable|iran_mobile',
            'password' => 'required|min:8|max:128|confirmed',
        ], [
            'full_name' => 'نام و نام خانوادگی',
            'username' => 'نام کاربری',
            'email' => 'ایمیل',
            'phone' => 'شماره موبایل',
            'password' => 'رمز عبور',
        ]);

        $state['admin'] = $data;
        $state['step2_done'] = true;
        $this->saveState($state);

        return Response::redirect($request->basePath() . '/install/step/3');
    }

    public function step3(Request $request): Response
    {
        $state = $this->state();
        if (empty($state['step2_done'])) {
            return Response::redirect($request->basePath() . '/install/step/2');
        }

        return Response::html($this->view->render('install/step3', [
            'title' => 'مرحله ۳: تنظیمات وایت‌لیبل و برندینگ',
            'wizardStep' => 3,
            'brand' => (array) ($state['branding'] ?? []),
        ], 'layouts/install'));
    }

    public function postStep3(Request $request): Response
    {
        $state = $this->state();
        if (empty($state['step2_done'])) {
            return Response::redirect($request->basePath() . '/install/step/2');
        }

        $prev = (array) ($state['branding'] ?? []);
        $data = [
            'brand_name' => trim((string) $request->input('brand_name', '')),
            'brand_tagline' => trim((string) $request->input('brand_tagline', '')),
            'contact_phone' => trim((string) $request->input('contact_phone', '')),
            'contact_email' => trim((string) $request->input('contact_email', '')),
            'contact_address' => trim((string) $request->input('contact_address', '')),
            'invoice_header' => trim((string) $request->input('invoice_header', '')),
            'invoice_footer' => trim((string) $request->input('invoice_footer', '')),
            'logo_light' => (string) ($prev['logo_light'] ?? ''),
            'logo_dark' => (string) ($prev['logo_dark'] ?? ''),
            'favicon' => (string) ($prev['favicon'] ?? ''),
        ];

        Validator::assert($data, [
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

        $targetDir = $this->config->storagePath('uploads/branding');
        foreach ([
            'logo_light' => [InstallService::LOGO_ALLOWED_MIMES, 2 * 1024 * 1024, true],
            'logo_dark' => [InstallService::LOGO_ALLOWED_MIMES, 2 * 1024 * 1024, true],
            'favicon' => [InstallService::FAVICON_ALLOWED_MIMES, 512 * 1024, false],
        ] as $field => [$mimes, $maxBytes, $mustBeImage]) {
            $file = $request->file($field);
            if ($file !== null && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $stored = $this->upload->store($file, $targetDir, $mimes, $maxBytes, $mustBeImage, $field);
                Upload::safeRemove($targetDir, $data[$field]);
                $data[$field] = $stored;
            }
        }

        $state['branding'] = $data;
        $state['step3_done'] = true;
        $this->saveState($state);

        return Response::redirect($request->basePath() . '/install/step/4');
    }

    public function step4(Request $request): Response
    {
        $state = $this->state();
        if (empty($state['step3_done'])) {
            return Response::redirect($request->basePath() . '/install/step/3');
        }

        $finance = (array) ($state['finance'] ?? []);
        return Response::html($this->view->render('install/step4', [
            'title' => 'مرحله ۴: واحد پول و فاکتور',
            'wizardStep' => 4,
            'currencyCode' => (string) ($finance['currency_code'] ?? 'IRT'),
            'thermalWidth' => (int) ($finance['thermal_width_mm'] ?? 80),
        ], 'layouts/install'));
    }

    public function postStep4(Request $request): Response
    {
        $state = $this->state();
        if (empty($state['step3_done'])) {
            return Response::redirect($request->basePath() . '/install/step/3');
        }

        $currency = strtoupper(trim((string) $request->input('currency_code', 'IRT')));
        $thermal = (int) $request->input('thermal_width_mm', 80);

        $errors = [];
        if (!Money::isValidCurrency($currency)) {
            $errors['currency_code'][] = 'واحد پول معتبر نیست.';
        }
        if (!in_array($thermal, [58, 80], true)) {
            $errors['thermal_width_mm'][] = 'عرض کاغذ باید ۵۸ یا ۸۰ میلی‌متر باشد.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $state['finance'] = [
            'currency_code' => $currency,
            'thermal_width_mm' => $thermal,
        ];
        $state['step4_done'] = true;
        $this->saveState($state);

        return Response::redirect($request->basePath() . '/install/step/5');
    }

    public function step5(Request $request): Response
    {
        $state = $this->state();
        if (empty($state['step4_done'])) {
            return Response::redirect($request->basePath() . '/install/step/4');
        }

        $theme = (array) ($state['theme'] ?? []);
        $palette = Themes::sanitizePalette($theme['theme_palette'] ?? Themes::DEFAULT_PALETTE);
        $mode = Themes::sanitizeMode($theme['theme_mode'] ?? Themes::DEFAULT_MODE);

        return Response::html($this->view->render('install/step5', [
            'title' => 'مرحله ۵: انتخاب تم و تکمیل نصب',
            'wizardStep' => 5,
            'palettes' => Themes::all(),
            'selectedPalette' => $palette,
            'selectedMode' => $mode,
            'themePalette' => $palette,
            'themeMode' => $mode,
            'summary' => [
                'database' => (string) ($state['db']['database'] ?? ''),
                'admin_username' => (string) ($state['admin']['username'] ?? ''),
                'brand_name' => (string) ($state['branding']['brand_name'] ?? ''),
                'currency' => Money::unitLabel((string) ($state['finance']['currency_code'] ?? 'IRT')),
                'thermal' => (int) ($state['finance']['thermal_width_mm'] ?? 80),
            ],
        ], 'layouts/install'));
    }

    public function complete(Request $request): Response
    {
        $state = $this->state();
        if (empty($state['step1_done']) || empty($state['step2_done']) || empty($state['step3_done']) || empty($state['step4_done'])) {
            $this->session->flash('error', 'لطفاً ابتدا مراحل قبلی ویزارد نصب را تکمیل کنید.');
            return Response::redirect($request->basePath() . '/install/step/1');
        }

        $state['theme'] = [
            'theme_palette' => trim((string) $request->input('theme_palette', Themes::DEFAULT_PALETTE)),
            'theme_mode' => trim((string) $request->input('theme_mode', Themes::DEFAULT_MODE)),
        ];

        try {
            $this->installer->install($state);
        } catch (ConflictException $e) {
            $this->session->forget(self::SESSION_KEY);
            $this->session->flash('warning', $e->getMessage());
            return Response::redirect($request->basePath() . '/login');
        }

        $this->session->forget(self::SESSION_KEY);
        $this->session->flash('success', 'نصب سیستم با موفقیت انجام شد و ویزارد نصب قفل گردید. اکنون وارد حساب مدیرکل شوید.');
        return Response::redirect($request->basePath() . '/login');
    }

    /** @return array<string, mixed> */
    private function state(): array
    {
        $s = $this->session->get(self::SESSION_KEY, []);
        return is_array($s) ? $s : [];
    }

    /** @param array<string, mixed> $state */
    private function saveState(array $state): void
    {
        $this->session->set(self::SESSION_KEY, $state);
    }
}
