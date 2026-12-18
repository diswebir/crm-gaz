<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Database;
use App\Core\Exceptions\ValidationException;
use App\Core\Money;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Themes;
use App\Core\Upload;
use App\Core\Validator;
use App\Core\View;
use App\Services\AuditLogger;
use App\Services\AuthService;
use App\Services\InstallService;
use App\Services\SettingService;

final class SettingsController
{
    private const LOGO_MIMES = [
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'webp' => ['image/webp'],
    ];

    private const FAVICON_MIMES = [
        'png' => ['image/png'],
        'ico' => ['image/x-icon', 'image/vnd.microsoft.icon', 'application/octet-stream'],
    ];

    private const SAFE_BRANDING_REGEX = '/^[a-f0-9]{32}\.(png|jpg|jpeg|webp|ico)$/';

    public function __construct(
        private readonly Config $config,
        private readonly Database $db,
        private readonly AuthService $auth,
        private readonly SettingService $settings,
        private readonly InstallService $installer,
        private readonly Upload $upload,
        private readonly AuditLogger $audit,
        private readonly Session $session,
        private readonly View $view
    ) {
    }

    public function index(Request $request): Response
    {
        $tab = trim((string) $request->query('tab', 'branding'));
        if (!in_array($tab, ['branding', 'invoice', 'appearance', 'status'], true)) {
            $tab = 'branding';
        }

        return Response::html($this->view->render('settings/index', [
            'title' => 'تنظیمات سیستم',
            'activeTab' => $tab,
            'brandingSettings' => $this->settings->branding(),
            'invoiceSettings' => [
                'currency_code' => $this->settings->currencyCode(),
                'invoice_prefix' => $this->settings->invoicePrefix(),
                'proforma_prefix' => $this->settings->proformaPrefix(),
                'thermal_width_mm' => $this->settings->thermalWidth(),
                'invoice_header' => $this->settings->getString('invoice_header', ''),
                'invoice_footer' => $this->settings->getString('invoice_footer', ''),
            ],
            'selectedPalette' => $this->settings->defaultPalette(),
            'selectedMode' => $this->settings->defaultMode(),
            'palettes' => Themes::all(),
            'envCheck' => $this->installer->checkEnvironment(),
            'dbInfo' => [
                'driver' => $this->db->driver(),
                'version' => $this->db->serverVersion(),
            ],
            'isLocked' => $this->installer->isLocked(),
            'basePath' => $this->config->basePath(),
            'cronSnippet' => '*/5 * * * * /usr/local/bin/php ' . $this->config->rootPath() . '/cron/worker.php >/dev/null 2>&1',
        ]));
    }

    public function updateBranding(Request $request): Response
    {
        $input = [
            'brand_name' => trim((string) $request->input('brand_name', '')),
            'brand_tagline' => trim((string) $request->input('brand_tagline', '')),
            'contact_phone' => trim((string) $request->input('contact_phone', '')),
            'contact_email' => trim((string) $request->input('contact_email', '')),
            'contact_address' => trim((string) $request->input('contact_address', '')),
            'company_tax_id' => trim((string) $request->input('company_tax_id', '')),
        ];

        Validator::assert($input, [
            'brand_name' => 'required|min:2|max:120',
            'brand_tagline' => 'max:190',
            'contact_phone' => 'max:50',
            'contact_email' => 'email|max:150',
            'contact_address' => 'max:255',
            'company_tax_id' => 'max:40',
        ], [
            'brand_name' => 'نام برند',
            'brand_tagline' => 'شعار برند',
            'contact_phone' => 'تلفن تماس',
            'contact_email' => 'ایمیل تماس',
            'contact_address' => 'نشانی',
            'company_tax_id' => 'شناسه ملی / کد اقتصادی',
        ]);

        $brandingDir = $this->config->storagePath('uploads/branding');
        $oldFiles = [
            'logo_light' => $this->settings->getString('logo_light', ''),
            'logo_dark' => $this->settings->getString('logo_dark', ''),
            'favicon' => $this->settings->getString('favicon', ''),
        ];
        $newFiles = $oldFiles;
        $filesToRemove = [];

        $specs = [
            'logo_light' => [self::LOGO_MIMES, 2 * 1024 * 1024, true],
            'logo_dark' => [self::LOGO_MIMES, 2 * 1024 * 1024, true],
            'favicon' => [self::FAVICON_MIMES, 512 * 1024, true],
        ];

        foreach ($specs as $field => [$mimes, $maxBytes, $mustBeImage]) {
            $removeRequested = (string) $request->input('remove_' . $field, '0') === '1';
            $uploaded = $request->file($field);

            if ($uploaded !== null && (int) ($uploaded['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $stored = $this->upload->store($uploaded, $brandingDir, $mimes, $maxBytes, $mustBeImage, $field);
                $newFiles[$field] = $stored;
                if ($oldFiles[$field] !== '') {
                    $filesToRemove[] = $oldFiles[$field];
                }
            } elseif ($removeRequested) {
                if ($oldFiles[$field] !== '') {
                    $filesToRemove[] = $oldFiles[$field];
                }
                $newFiles[$field] = '';
            }
        }

        $oldValues = array_merge([
            'brand_name' => $this->settings->getString('brand_name', ''),
            'brand_tagline' => $this->settings->getString('brand_tagline', ''),
        ], $oldFiles);

        $this->settings->setMany(array_merge($input, $newFiles));

        foreach ($filesToRemove as $stale) {
            $this->deleteBrandingFileSafely($brandingDir, $stale);
        }

        $this->audit->log($this->auth->user(), 'settings.updated', 'setting', null, $oldValues, array_merge($input, $newFiles), $request);

        $this->session->flash('success', 'تنظیمات برندینگ و وایت‌لیبل ذخیره شد.');
        return Response::redirect($request->basePath() . '/settings?tab=branding', 302);
    }

    public function updateInvoice(Request $request): Response
    {
        $currency = strtoupper(trim((string) $request->input('currency_code', 'IRT')));
        $invoicePrefix = strtoupper(trim((string) $request->input('invoice_prefix', 'INV')));
        $proformaPrefix = strtoupper(trim((string) $request->input('proforma_prefix', 'PRF')));
        $thermal = (int) $request->input('thermal_width_mm', 80);
        $header = trim((string) $request->input('invoice_header', ''));
        $footer = trim((string) $request->input('invoice_footer', ''));

        $errors = [];
        if (!Money::isValidCurrency($currency)) {
            $errors['currency_code'][] = 'واحد پول باید تومان (IRT) یا ریال (IRR) باشد.';
        }
        if (preg_match('/^[A-Z0-9-]{1,10}$/', $invoicePrefix) !== 1) {
            $errors['invoice_prefix'][] = 'پیشوند فاکتور باید ۱ تا ۱۰ کاراکتر انگلیسی/عدد/خط‌تیره باشد.';
        }
        if (preg_match('/^[A-Z0-9-]{1,10}$/', $proformaPrefix) !== 1) {
            $errors['proforma_prefix'][] = 'پیشوند پیش‌فاکتور باید ۱ تا ۱۰ کاراکتر انگلیسی/عدد/خط‌تیره باشد.';
        }
        if (!in_array($thermal, [58, 80], true)) {
            $errors['thermal_width_mm'][] = 'عرض چاپ حرارتی فقط می‌تواند ۵۸ یا ۸۰ میلی‌متر باشد.';
        }
        if (mb_strlen($header) > 500) {
            $errors['invoice_header'][] = 'متن سربرگ نباید بیشتر از ۵۰۰ کاراکتر باشد.';
        }
        if (mb_strlen($footer) > 500) {
            $errors['invoice_footer'][] = 'متن پاورقی نباید بیشتر از ۵۰۰ کاراکتر باشد.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $old = [
            'currency_code' => $this->settings->currencyCode(),
            'invoice_prefix' => $this->settings->invoicePrefix(),
            'proforma_prefix' => $this->settings->proformaPrefix(),
            'thermal_width_mm' => $this->settings->thermalWidth(),
        ];
        $new = [
            'currency_code' => $currency,
            'invoice_prefix' => $invoicePrefix,
            'proforma_prefix' => $proformaPrefix,
            'thermal_width_mm' => (string) $thermal,
            'invoice_header' => $header,
            'invoice_footer' => $footer,
        ];

        $this->settings->setMany($new);
        $this->audit->log($this->auth->user(), 'settings.updated', 'setting', null, $old, $new, $request);

        $this->session->flash('success', 'تنظیمات مالی و فاکتور ذخیره شد.');
        return Response::redirect($request->basePath() . '/settings?tab=invoice', 302);
    }

    public function updateAppearance(Request $request): Response
    {
        $palette = trim((string) $request->input('theme_palette', ''));
        $mode = trim((string) $request->input('theme_mode', ''));

        $errors = [];
        if (!Themes::isValidPalette($palette)) {
            $errors['theme_palette'][] = 'پالت رنگی انتخاب‌شده معتبر نیست.';
        }
        if (!Themes::isValidMode($mode)) {
            $errors['theme_mode'][] = 'حالت ظاهری انتخاب‌شده معتبر نیست.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $old = [
            'theme_palette' => $this->settings->defaultPalette(),
            'theme_mode' => $this->settings->defaultMode(),
        ];
        $new = [
            'theme_palette' => $palette,
            'theme_mode' => $mode,
        ];

        $this->settings->setMany($new);
        $this->audit->log($this->auth->user(), 'settings.updated', 'setting', null, $old, $new, $request);

        $this->session->flash('success', 'پالت رنگی و تم پیش‌فرض سیستم ذخیره شد.');
        return Response::redirect($request->basePath() . '/settings?tab=appearance', 302);
    }

    private function deleteBrandingFileSafely(string $brandingDir, string $filename): void
    {
        if (preg_match(self::SAFE_BRANDING_REGEX, $filename) !== 1) {
            return;
        }
        $realDir = realpath($brandingDir);
        if ($realDir === false) {
            return;
        }
        $realFile = realpath($realDir . DIRECTORY_SEPARATOR . $filename);
        if ($realFile !== false && str_starts_with($realFile, $realDir . DIRECTORY_SEPARATOR) && is_file($realFile)) {
            @unlink($realFile);
        }
    }
}
