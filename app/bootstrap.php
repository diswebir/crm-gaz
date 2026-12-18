<?php

declare(strict_types=1);

use App\Controllers\AnalyticsController;
use App\Controllers\AnnouncementController;
use App\Controllers\AuditLogController;
use App\Controllers\AuthController;
use App\Controllers\BackupController;
use App\Controllers\CustomerController;
use App\Controllers\DashboardController;
use App\Controllers\FinanceController;
use App\Controllers\FollowupController;
use App\Controllers\InstallController;
use App\Controllers\IntegrationController;
use App\Controllers\InvoiceController;
use App\Controllers\LoyaltyController;
use App\Controllers\MediaController;
use App\Controllers\ProductController;
use App\Controllers\ProfileController;
use App\Controllers\SearchController;
use App\Controllers\SettingsController;
use App\Controllers\ShippingMethodController;
use App\Controllers\StaffController;
use App\Core\App;
use App\Core\Autoloader;
use App\Core\Config;
use App\Core\Crypto;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Digits;
use App\Core\Logger;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Core\Themes;
use App\Core\Upload;
use App\Core\View;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\GuestMiddleware;
use App\Middleware\InstallGuardMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use App\Policies\AuthorizationService;
use App\Policies\CustomerPolicy;
use App\Policies\InvoicePolicy;
use App\Policies\StaffPolicy;
use App\Repositories\AuditLogRepository;
use App\Repositories\AnalyticsRepository;
use App\Repositories\AnnouncementRepository;
use App\Repositories\BotLogRepository;
use App\Repositories\CustomerNoteRepository;
use App\Repositories\CustomerRepository;
use App\Repositories\CustomerTagRepository;
use App\Repositories\DashboardRepository;
use App\Repositories\FinanceRepository;
use App\Repositories\FollowupRepository;
use App\Repositories\InventoryMovementRepository;
use App\Repositories\InvoiceRepository;
use App\Repositories\InvoiceSequenceRepository;
use App\Repositories\JobRepository;
use App\Repositories\LoyaltyTierRepository;
use App\Repositories\OrganizationRepository;
use App\Repositories\ProductBatchRepository;
use App\Repositories\ProductRepository;
use App\Repositories\RoleRepository;
use App\Repositories\SettingRepository;
use App\Repositories\ShippingMethodRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLogger;
use App\Services\AuthService;
use App\Services\BackupService;
use App\Services\BotNotificationService;
use App\Services\CustomerExportService;
use App\Services\CustomerProfileService;
use App\Services\CustomerService;
use App\Services\FinanceService;
use App\Services\FollowupService;
use App\Services\InstallService;
use App\Services\InventoryService;
use App\Services\InvoicePdfService;
use App\Services\InvoiceService;
use App\Services\LoyaltyService;
use App\Services\QueueWorkerService;
use App\Services\ProductBatchService;
use App\Services\ProductImportService;
use App\Services\ProductService;
use App\Services\SearchService;
use App\Services\SettingService;
use App\Services\ShippingMethodService;
use App\Services\StaffService;

require_once __DIR__ . '/Core/Autoloader.php';
Autoloader::register(__DIR__);
Autoloader::addNamespace('Database\\Seeds', dirname(__DIR__) . '/database/seeds');
require_once __DIR__ . '/helpers.php';

/**
 * Build and wire the application kernel.
 */
function crm_bootstrap(?string $rootPath = null, ?array $configOverride = null, ?Session $sessionOverride = null): App
{
    date_default_timezone_set('UTC');
    mb_internal_encoding('UTF-8');

    $codeRoot = dirname(__DIR__);
    $root = $rootPath ?? (defined('CRM_ROOT') ? CRM_ROOT : $codeRoot);
    $config = new Config($root, $configOverride);
    $router = new Router();
    $app = new App($config, $router);

    $app->singleton(Logger::class, static fn(App $a): Logger => new Logger($a->config()->storagePath('logs')));
    $app->singleton(Session::class, static fn(): Session => $sessionOverride ?? Session::native());
    $app->singleton(Csrf::class, static fn(App $a): Csrf => new Csrf($a->make(Session::class)));
    $app->singleton(RateLimiter::class, static fn(App $a): RateLimiter => new RateLimiter($a->config()->storagePath('cache/ratelimit')));
    $app->singleton(Upload::class, static fn(): Upload => new Upload());
    $app->singleton(Crypto::class, static fn(App $a): Crypto => new Crypto((string) $a->config()->get('app.key', '')));
    $app->singleton(Database::class, static fn(App $a): Database => Database::fromConfig((array) $a->config()->get('db', [])));

    $app->singleton(SettingRepository::class, static fn(App $a): SettingRepository => new SettingRepository($a->make(Database::class)));
    $app->singleton(SettingService::class, static function (App $a): SettingService {
        $key = (string) $a->config()->get('app.key', '');
        $crypto = $key !== '' ? $a->make(Crypto::class) : null;
        return new SettingService($a->make(SettingRepository::class), $crypto);
    });
    $app->singleton(InstallService::class, static fn(App $a): InstallService => new InstallService($a->config()));

    $app->singleton(RoleRepository::class, static fn(App $a): RoleRepository => new RoleRepository($a->make(Database::class)));
    $app->singleton(UserRepository::class, static fn(App $a): UserRepository => new UserRepository($a->make(Database::class)));
    $app->singleton(AuditLogRepository::class, static fn(App $a): AuditLogRepository => new AuditLogRepository($a->make(Database::class)));
    $app->singleton(AuditLogger::class, static fn(App $a): AuditLogger => new AuditLogger($a->make(AuditLogRepository::class)));

    $app->singleton(AuthorizationService::class, static fn(): AuthorizationService => new AuthorizationService());
    $app->singleton(CustomerPolicy::class, static fn(App $a): CustomerPolicy => new CustomerPolicy($a->make(AuthorizationService::class)));
    $app->singleton(InvoicePolicy::class, static fn(App $a): InvoicePolicy => new InvoicePolicy($a->make(AuthorizationService::class)));
    $app->singleton(StaffPolicy::class, static fn(App $a): StaffPolicy => new StaffPolicy($a->make(AuthorizationService::class)));

    $app->singleton(AuthService::class, static fn(App $a): AuthService => new AuthService(
        $a->make(Session::class),
        $a->make(Csrf::class),
        $a->make(UserRepository::class),
        $a->make(RoleRepository::class),
        $a->make(AuditLogger::class)
    ));

    $app->singleton(AuthMiddleware::class, static fn(App $a): AuthMiddleware => new AuthMiddleware(
        $a->make(AuthService::class),
        $a->make(Session::class)
    ));
    $app->singleton(GuestMiddleware::class, static fn(App $a): GuestMiddleware => new GuestMiddleware($a->make(AuthService::class)));

    $app->singleton(AuthController::class, static fn(App $a): AuthController => new AuthController(
        $a->make(AuthService::class),
        $a->make(Session::class),
        $a->make(RateLimiter::class),
        $a->make(View::class)
    ));
    $app->singleton(ProfileController::class, static fn(App $a): ProfileController => new ProfileController(
        $a->make(AuthService::class),
        $a->make(UserRepository::class),
        $a->make(AuditLogger::class),
        $a->make(Session::class),
        $a->make(View::class)
    ));

    $app->singleton(StaffService::class, static fn(App $a): StaffService => new StaffService(
        $a->make(Database::class),
        $a->make(UserRepository::class),
        $a->make(RoleRepository::class),
        $a->make(AuthorizationService::class),
        $a->make(StaffPolicy::class),
        $a->make(AuditLogger::class)
    ));
    $app->singleton(StaffController::class, static fn(App $a): StaffController => new StaffController(
        $a->make(AuthService::class),
        $a->make(StaffService::class),
        $a->make(UserRepository::class),
        $a->make(RoleRepository::class),
        $a->make(Session::class),
        $a->make(View::class)
    ));

    $app->singleton(ProductRepository::class, static fn(App $a): ProductRepository => new ProductRepository($a->make(Database::class)));
    $app->singleton(ProductBatchRepository::class, static fn(App $a): ProductBatchRepository => new ProductBatchRepository($a->make(Database::class)));
    $app->singleton(InventoryMovementRepository::class, static fn(App $a): InventoryMovementRepository => new InventoryMovementRepository($a->make(Database::class)));
    $app->singleton(InventoryService::class, static fn(App $a): InventoryService => new InventoryService(
        $a->make(Database::class),
        $a->make(InventoryMovementRepository::class),
        $a->make(AuditLogger::class)
    ));
    $app->singleton(ProductService::class, static fn(App $a): ProductService => new ProductService(
        $a->make(Database::class),
        $a->make(ProductRepository::class),
        $a->make(InventoryMovementRepository::class),
        $a->make(AuditLogger::class)
    ));
    $app->singleton(ProductImportService::class, static fn(App $a): ProductImportService => new ProductImportService(
        $root,
        $codeRoot,
        $a->make(Database::class),
        $a->make(ProductRepository::class),
        $a->make(ProductService::class),
        $a->make(AuditLogger::class)
    ));
    $app->singleton(ProductBatchService::class, static fn(App $a): ProductBatchService => new ProductBatchService(
        $a->make(Database::class),
        $a->make(ProductRepository::class),
        $a->make(ProductBatchRepository::class),
        $a->make(InventoryService::class),
        $a->make(AuditLogger::class)
    ));
    $app->singleton(ProductController::class, static fn(App $a): ProductController => new ProductController(
        $a->make(AuthService::class),
        $a->make(ProductService::class),
        $a->make(ProductRepository::class),
        $a->make(InventoryService::class),
        $a->make(InventoryMovementRepository::class),
        $a->make(ProductImportService::class),
        $a->make(ProductBatchRepository::class),
        $a->make(ProductBatchService::class),
        $a->make(Session::class),
        $a->make(View::class)
    ));

    $app->singleton(ShippingMethodRepository::class, static fn(App $a): ShippingMethodRepository => new ShippingMethodRepository($a->make(Database::class)));
    $app->singleton(ShippingMethodService::class, static fn(App $a): ShippingMethodService => new ShippingMethodService(
        $a->make(ShippingMethodRepository::class),
        $a->make(AuditLogger::class)
    ));
    $app->singleton(ShippingMethodController::class, static fn(App $a): ShippingMethodController => new ShippingMethodController(
        $a->make(AuthService::class),
        $a->make(ShippingMethodService::class),
        $a->make(Session::class),
        $a->make(View::class)
    ));
    $app->singleton(SettingsController::class, static fn(App $a): SettingsController => new SettingsController(
        $a->config(),
        $a->make(Database::class),
        $a->make(AuthService::class),
        $a->make(SettingService::class),
        $a->make(InstallService::class),
        $a->make(Upload::class),
        $a->make(AuditLogger::class),
        $a->make(Session::class),
        $a->make(View::class)
    ));

    $app->singleton(CustomerRepository::class, static fn(App $a): CustomerRepository => new CustomerRepository($a->make(Database::class)));
    $app->singleton(CustomerNoteRepository::class, static fn(App $a): CustomerNoteRepository => new CustomerNoteRepository($a->make(Database::class)));
    $app->singleton(CustomerService::class, static fn(App $a): CustomerService => new CustomerService(
        $a->make(CustomerRepository::class),
        $a->make(UserRepository::class),
        $a->make(ShippingMethodRepository::class),
        $a->make(AuthorizationService::class),
        $a->make(CustomerPolicy::class),
        $a->make(AuditLogger::class),
        $a->make(BotNotificationService::class)
    ));
    $app->singleton(CustomerProfileService::class, static fn(App $a): CustomerProfileService => new CustomerProfileService(
        $a->make(Database::class),
        $a->make(CustomerRepository::class),
        $a->make(CustomerNoteRepository::class),
        $a->make(AuthorizationService::class),
        $a->make(CustomerPolicy::class),
        $a->make(AuditLogger::class)
    ));
    $app->singleton(CustomerTagRepository::class, static fn(App $a): CustomerTagRepository => new CustomerTagRepository($a->make(Database::class)));
    $app->singleton(LoyaltyTierRepository::class, static fn(App $a): LoyaltyTierRepository => new LoyaltyTierRepository($a->make(Database::class)));
    $app->singleton(LoyaltyService::class, static fn(App $a): LoyaltyService => new LoyaltyService(
        $a->make(Database::class),
        $a->make(LoyaltyTierRepository::class),
        $a->make(AuditLogger::class)
    ));
    $app->singleton(LoyaltyController::class, static fn(App $a): LoyaltyController => new LoyaltyController(
        $a->make(AuthService::class),
        $a->make(AuthorizationService::class),
        $a->make(LoyaltyService::class),
        $a->make(LoyaltyTierRepository::class),
        $a->make(Session::class),
        $a->make(View::class)
    ));
    $app->singleton(FollowupRepository::class, static fn(App $a): FollowupRepository => new FollowupRepository($a->make(Database::class)));
    $app->singleton(OrganizationRepository::class, static fn(App $a): OrganizationRepository => new OrganizationRepository($a->make(Database::class)));
    $app->singleton(FollowupService::class, static fn(App $a): FollowupService => new FollowupService(
        $a->make(FollowupRepository::class),
        $a->make(CustomerRepository::class),
        $a->make(AuthorizationService::class),
        $a->make(CustomerPolicy::class),
        $a->make(AuditLogger::class)
    ));
    $app->singleton(FollowupController::class, static fn(App $a): FollowupController => new FollowupController(
        $a->make(AuthService::class),
        $a->make(AuthorizationService::class),
        $a->make(CustomerPolicy::class),
        $a->make(CustomerRepository::class),
        $a->make(CustomerTagRepository::class),
        $a->make(OrganizationRepository::class),
        $a->make(FollowupService::class),
        $a->make(AuditLogger::class),
        $a->make(Session::class),
        $a->make(View::class)
    ));
    $app->singleton(CustomerExportService::class, static fn(App $a): CustomerExportService => new CustomerExportService(
        $root,
        $codeRoot,
        $a->make(Database::class),
        $a->make(CustomerRepository::class),
        $a->make(CustomerTagRepository::class),
        $a->make(SettingService::class),
        $a->make(AuthorizationService::class),
        $a->make(AuditLogger::class)
    ));
    $app->singleton(CustomerController::class, static fn(App $a): CustomerController => new CustomerController(
        $a->make(AuthService::class),
        $a->make(AuthorizationService::class),
        $a->make(CustomerPolicy::class),
        $a->make(CustomerService::class),
        $a->make(CustomerProfileService::class),
        $a->make(CustomerRepository::class),
        $a->make(CustomerTagRepository::class),
        $a->make(LoyaltyTierRepository::class),
        $a->make(LoyaltyService::class),
        $a->make(FollowupRepository::class),
        $a->make(OrganizationRepository::class),
        $a->make(CustomerExportService::class),
        $a->make(UserRepository::class),
        $a->make(ShippingMethodRepository::class),
        $a->make(RateLimiter::class),
        $a->make(Session::class),
        $a->make(View::class)
    ));

    $app->singleton(InvoiceSequenceRepository::class, static fn(App $a): InvoiceSequenceRepository => new InvoiceSequenceRepository($a->make(Database::class)));
    $app->singleton(InvoiceRepository::class, static fn(App $a): InvoiceRepository => new InvoiceRepository($a->make(Database::class)));
    $app->singleton(FinanceRepository::class, static fn(App $a): FinanceRepository => new FinanceRepository($a->make(Database::class)));
    $app->singleton(InvoiceService::class, static fn(App $a): InvoiceService => new InvoiceService(
        $a->make(Database::class),
        $a->make(InvoiceRepository::class),
        $a->make(InvoiceSequenceRepository::class),
        $a->make(CustomerRepository::class),
        $a->make(ProductRepository::class),
        $a->make(ShippingMethodRepository::class),
        $a->make(UserRepository::class),
        $a->make(InventoryService::class),
        $a->make(SettingService::class),
        $a->make(AuthorizationService::class),
        $a->make(CustomerPolicy::class),
        $a->make(InvoicePolicy::class),
        $a->make(AuditLogger::class),
        $a->make(LoyaltyService::class)
    ));
    $app->singleton(FinanceService::class, static fn(App $a): FinanceService => new FinanceService(
        $root,
        $a->make(Database::class),
        $a->make(FinanceRepository::class),
        $a->make(InvoiceRepository::class),
        $a->make(AuthorizationService::class),
        $a->make(InvoicePolicy::class),
        $a->make(AuditLogger::class)
    ));
    $app->singleton(FinanceController::class, static fn(App $a): FinanceController => new FinanceController(
        $a->make(AuthService::class),
        $a->make(AuthorizationService::class),
        $a->make(FinanceRepository::class),
        $a->make(FinanceService::class),
        $a->make(Session::class),
        $a->make(View::class)
    ));
    $app->singleton(InvoicePdfService::class, static fn(App $a): InvoicePdfService => new InvoicePdfService(
        $root,
        $codeRoot,
        $a->make(SettingService::class),
        $a->make(View::class)
    ));
    $app->singleton(InvoiceController::class, static fn(App $a): InvoiceController => new InvoiceController(
        $a->make(AuthService::class),
        $a->make(AuthorizationService::class),
        $a->make(InvoicePolicy::class),
        $a->make(InvoiceService::class),
        $a->make(InvoicePdfService::class),
        $a->make(SettingService::class),
        $a->make(CustomerRepository::class),
        $a->make(ProductRepository::class),
        $a->make(ShippingMethodRepository::class),
        $a->make(UserRepository::class),
        $a->make(FinanceRepository::class),
        $a->make(Session::class),
        $a->make(View::class)
    ));

    $app->singleton(DashboardRepository::class, static fn(App $a): DashboardRepository => new DashboardRepository($a->make(Database::class)));
    $app->singleton(DashboardController::class, static fn(App $a): DashboardController => new DashboardController(
        $a->make(AuthService::class),
        $a->make(AuthorizationService::class),
        $a->make(DashboardRepository::class),
        $a->make(View::class)
    ));

    $app->singleton(SearchService::class, static fn(App $a): SearchService => new SearchService(
        $a->make(Database::class),
        $a->make(CustomerRepository::class),
        $a->make(InvoiceRepository::class),
        $a->make(ProductRepository::class),
        $a->make(AuthorizationService::class)
    ));
    $app->singleton(SearchController::class, static fn(App $a): SearchController => new SearchController(
        $a->make(AuthService::class),
        $a->make(SearchService::class),
        $a->make(Session::class),
        $a->make(View::class)
    ));

    // Phase 2 Batch 3: Analytics, Queue/Bots, Announcements, Audit Viewer, Backups
    $app->singleton(AnalyticsRepository::class, static fn(App $a): AnalyticsRepository => new AnalyticsRepository($a->make(Database::class)));
    $app->singleton(AnalyticsController::class, static fn(App $a): AnalyticsController => new AnalyticsController(
        $codeRoot,
        $a->make(AuthService::class),
        $a->make(AuthorizationService::class),
        $a->make(AnalyticsRepository::class),
        $a->make(UserRepository::class),
        $a->make(Session::class),
        $a->make(View::class)
    ));

    $app->singleton(JobRepository::class, static fn(App $a): JobRepository => new JobRepository($a->make(Database::class)));
    $app->singleton(BotLogRepository::class, static fn(App $a): BotLogRepository => new BotLogRepository($a->make(Database::class)));
    $app->singleton(BotNotificationService::class, static fn(App $a): BotNotificationService => new BotNotificationService(
        $a->make(SettingService::class),
        $a->make(Crypto::class),
        $a->make(JobRepository::class),
        $a->make(BotLogRepository::class),
        $a->make(AuditLogger::class)
    ));
    $app->singleton(QueueWorkerService::class, static fn(App $a): QueueWorkerService => new QueueWorkerService(
        $a->make(JobRepository::class),
        $a->make(BotNotificationService::class)
    ));
    $app->singleton(IntegrationController::class, static fn(App $a): IntegrationController => new IntegrationController(
        $root,
        $a->make(AuthService::class),
        $a->make(BotNotificationService::class),
        $a->make(BotLogRepository::class),
        $a->make(JobRepository::class),
        $a->make(QueueWorkerService::class),
        $a->make(Session::class),
        $a->make(View::class)
    ));

    $app->singleton(AnnouncementRepository::class, static fn(App $a): AnnouncementRepository => new AnnouncementRepository($a->make(Database::class)));
    $app->singleton(AnnouncementController::class, static fn(App $a): AnnouncementController => new AnnouncementController(
        $a->make(AuthService::class),
        $a->make(AuthorizationService::class),
        $a->make(AnnouncementRepository::class),
        $a->make(RoleRepository::class),
        $a->make(UserRepository::class),
        $a->make(AuditLogger::class),
        $a->make(Session::class),
        $a->make(View::class)
    ));

    $app->singleton(AuditLogController::class, static fn(App $a): AuditLogController => new AuditLogController(
        $a->make(AuditLogRepository::class),
        $a->make(UserRepository::class),
        $a->make(View::class)
    ));

    $app->singleton(BackupService::class, static fn(App $a): BackupService => new BackupService(
        $root,
        $a->make(Database::class),
        $a->make(AuditLogger::class)
    ));
    $app->singleton(BackupController::class, static fn(App $a): BackupController => new BackupController(
        $a->make(AuthService::class),
        $a->make(BackupService::class),
        $a->make(Session::class),
        $a->make(View::class)
    ));

    $app->singleton(InstallController::class, static fn(App $a): InstallController => new InstallController(
        $a->config(),
        $a->make(Session::class),
        $a->make(View::class),
        $a->make(InstallService::class),
        $a->make(Upload::class)
    ));
    $app->singleton(MediaController::class, static fn(App $a): MediaController => new MediaController(
        $a->config(),
        $a->make(Session::class)
    ));

    $app->singleton(View::class, static function (App $a) use ($codeRoot): View {
        $viewsDir = $a->config()->rootPath() . '/app/Views';
        if (!is_dir($viewsDir)) {
            $viewsDir = $codeRoot . '/app/Views';
        }
        $view = new View($viewsDir);
        $view->setContextProvider(static function () use ($a): array {
            /** @var Session $session */
            $session = $a->make(Session::class);
            $path = $a->has(Request::class) ? $a->make(Request::class)->path() : '/';

            $branding = [
                'brand_name' => 'سیستم مدیریت فروش گز',
                'brand_tagline' => '',
                'logo_light_url' => null,
                'logo_dark_url' => null,
                'favicon_url' => null,
            ];
            $currencyCode = 'IRT';
            $themePalette = Themes::DEFAULT_PALETTE;
            $themeMode = Themes::DEFAULT_MODE;

            $currentUser = null;
            $currentPermissions = [];

            if ($a->config()->isInstalled()) {
                try {
                    /** @var SettingService $settings */
                    $settings = $a->make(SettingService::class);
                    $branding = $settings->branding();
                    $currencyCode = $settings->currencyCode();
                    $themePalette = $settings->defaultPalette();
                    $themeMode = $settings->defaultMode();

                    /** @var AuthService $auth */
                    $auth = $a->make(AuthService::class);
                    $currentUser = $auth->user();
                    if ($currentUser !== null) {
                        $currentPermissions = (array) ($currentUser['permissions'] ?? []);
                        if (!empty($currentUser['theme_mode'])) {
                            $themeMode = Themes::sanitizeMode((string) $currentUser['theme_mode'], $themeMode);
                        }
                        if (!empty($currentUser['theme_palette'])) {
                            $themePalette = Themes::sanitizePalette((string) $currentUser['theme_palette'], $themePalette);
                        }
                    }
                } catch (\Throwable) {
                    // Fall back safely to defaults when rendering error pages without DB
                }
            }

            return [
                'currentPath' => $path,
                'flash' => $session->allFlash(),
                'errors' => $session->errors(),
                'branding' => $branding,
                'currencyCode' => $currencyCode,
                'themePalette' => $themePalette,
                'themeMode' => $themeMode,
                'currentUser' => $currentUser,
                'currentPermissions' => $currentPermissions,
            ];
        });
        return $view;
    });

    $app->singleton(SecurityHeadersMiddleware::class, static fn(App $a): SecurityHeadersMiddleware => new SecurityHeadersMiddleware($a->config()));
    $app->singleton(InstallGuardMiddleware::class, static fn(App $a): InstallGuardMiddleware => new InstallGuardMiddleware($a->make(InstallService::class)));
    $app->singleton(CsrfMiddleware::class, static fn(App $a): CsrfMiddleware => new CsrfMiddleware($a->make(Csrf::class)));

    $app->addMiddleware(SecurityHeadersMiddleware::class);
    $app->addMiddleware(InstallGuardMiddleware::class);
    $app->addMiddleware(CsrfMiddleware::class);

    $app->setErrorRenderer(static function (int $status, string $message, Request $request) use ($app): Response {
        /** @var View $view */
        $view = $app->make(View::class);
        $template = match ($status) {
            403 => 'errors/403',
            404 => 'errors/404',
            default => 'errors/500',
        };
        $html = $view->render($template, [
            'title' => 'خطای ' . Digits::toPersian($status),
            'status' => $status,
            'message' => $message,
        ], 'layouts/auth');
        return Response::html($html, $status);
    });

    $routesFile = __DIR__ . '/routes.php';
    if (is_file($routesFile)) {
        $registerRoutes = require $routesFile;
        if (is_callable($registerRoutes)) {
            $registerRoutes($router, $app);
        }
    }

    return $app;
}
