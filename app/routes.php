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
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Middleware\AuthMiddleware;
use App\Middleware\GuestMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Policies\AuthorizationService;
use App\Services\AuthService;

return static function (Router $router, App $app): void {
    $perm = static fn(string|array $slugs): \Closure => static function (Request $req, callable $next) use ($app, $slugs): Response {
        $mw = new PermissionMiddleware(
            $app->make(AuthService::class),
            $app->make(AuthorizationService::class),
            $slugs
        );
        return $mw->handle($req, $next);
    };

    $router->get('/', static function (Request $request) use ($app): Response {
        /** @var AuthService $auth */
        $auth = $app->make(AuthService::class);
        $target = $auth->check() ? '/dashboard' : '/login';
        return Response::redirect($request->basePath() . $target, 302);
    });
    $router->get('/health', static function (Request $request) use ($app): Response {
        return Response::apiSuccess([
            'status' => 'ok',
            'installed' => $app->config()->isInstalled(),
            'php_version' => PHP_VERSION,
            'utc' => now_utc(),
        ]);
    });

    // Public branding assets (strictly whitelisted filename regex in MediaController)
    $router->get('/media/branding/{filename}', [MediaController::class, 'branding']);

    // Installation Wizard (guarded by InstallGuardMiddleware — returns 404 after lock)
    $router->group('/install', [], static function (Router $r): void {
        $r->get('/', [InstallController::class, 'index']);
        $r->get('/step/1', [InstallController::class, 'step1']);
        $r->post('/step/1', [InstallController::class, 'postStep1']);
        $r->get('/step/2', [InstallController::class, 'step2']);
        $r->post('/step/2', [InstallController::class, 'postStep2']);
        $r->get('/step/3', [InstallController::class, 'step3']);
        $r->post('/step/3', [InstallController::class, 'postStep3']);
        $r->get('/step/4', [InstallController::class, 'step4']);
        $r->post('/step/4', [InstallController::class, 'postStep4']);
        $r->get('/step/5', [InstallController::class, 'step5']);
        $r->post('/complete', [InstallController::class, 'complete']);
    });

    // Authentication routes
    $router->get('/login', [AuthController::class, 'showLogin'], [GuestMiddleware::class]);
    $router->post('/login', [AuthController::class, 'login'], [GuestMiddleware::class]);
    $router->post('/logout', [AuthController::class, 'logout'], [AuthMiddleware::class]);

    // MVP Dashboards & Quick Search (FR-11)
    $router->get('/dashboard', [DashboardController::class, 'index'], [AuthMiddleware::class]);
    $router->get('/search', [SearchController::class, 'index'], [AuthMiddleware::class]);
    $router->get('/api/v1/search', [SearchController::class, 'api'], [AuthMiddleware::class]);

    // Authenticated user profile & theme preferences
    $router->group('/profile', [AuthMiddleware::class], static function (Router $r): void {
        $r->get('/', [ProfileController::class, 'index']);
        $r->post('/password', [ProfileController::class, 'updatePassword']);
        $r->post('/appearance', [ProfileController::class, 'updateAppearance']);
    });
    $router->post('/api/v1/preferences/theme', [ProfileController::class, 'updateTheme'], [AuthMiddleware::class]);

    // Staff management & safe deletion (FR-08)
    $router->group('/staff', [AuthMiddleware::class], static function (Router $r) use ($perm): void {
        $r->get('/', [StaffController::class, 'index'], [$perm('staff.view')]);
        $r->get('/create', [StaffController::class, 'create'], [$perm('staff.manage')]);
        $r->post('/', [StaffController::class, 'store'], [$perm('staff.manage')]);
        $r->get('/{id}/edit', [StaffController::class, 'edit'], [$perm('staff.manage')]);
        $r->post('/{id}', [StaffController::class, 'update'], [$perm('staff.manage')]);
        $r->post('/{id}/toggle-active', [StaffController::class, 'toggleActive'], [$perm('staff.manage')]);
        $r->get('/{id}/delete', [StaffController::class, 'showDelete'], [$perm('staff.delete')]);
        $r->post('/{id}/delete', [StaffController::class, 'destroy'], [$perm('staff.delete')]);
    });
    $router->post('/customers/transfer', [StaffController::class, 'transferCustomers'], [AuthMiddleware::class, $perm('customers.transfer')]);

    // Products & inventory (FR-01, ENH-01)
    $router->group('/products', [AuthMiddleware::class], static function (Router $r) use ($perm): void {
        $r->get('/', [ProductController::class, 'index'], [$perm('products.view')]);
        $r->get('/create', [ProductController::class, 'create'], [$perm('products.manage')]);
        $r->get('/expiring', [ProductController::class, 'expiring'], [$perm('products.view')]);
        $r->get('/import', [ProductController::class, 'importForm'], [$perm('products.manage')]);
        $r->get('/import/template', [ProductController::class, 'importTemplate'], [$perm('products.manage')]);
        $r->post('/import/preview', [ProductController::class, 'importPreview'], [$perm('products.manage')]);
        $r->post('/import/commit', [ProductController::class, 'importCommit'], [$perm('products.manage')]);
        $r->post('/', [ProductController::class, 'store'], [$perm('products.manage')]);
        $r->get('/{id}/edit', [ProductController::class, 'edit'], [$perm('products.manage')]);
        $r->post('/{id}/adjust-stock', [ProductController::class, 'adjustStock'], [$perm('products.manage')]);
        $r->post('/{id}/batches', [ProductController::class, 'addBatch'], [$perm('products.manage')]);
        $r->post('/{id}/batches/{batchId}/adjust', [ProductController::class, 'updateBatch'], [$perm('products.manage')]);
        $r->post('/{id}/batches/{batchId}/delete', [ProductController::class, 'deleteBatch'], [$perm('products.manage')]);
        $r->post('/{id}/delete', [ProductController::class, 'destroy'], [$perm('products.manage')]);
        $r->post('/{id}', [ProductController::class, 'update'], [$perm('products.manage')]);
        $r->get('/{id}', [ProductController::class, 'show'], [$perm('products.view')]);
    });
    $router->get('/api/v1/products/search', [ProductController::class, 'search'], [AuthMiddleware::class, $perm('products.view')]);

    // Shipping methods (FR-16)
    $router->group('/shipping-methods', [AuthMiddleware::class, $perm('shipping.manage')], static function (Router $r): void {
        $r->get('/', [ShippingMethodController::class, 'index']);
        $r->post('/', [ShippingMethodController::class, 'store']);
        $r->post('/{id}/toggle', [ShippingMethodController::class, 'toggle']);
        $r->post('/{id}/delete', [ShippingMethodController::class, 'destroy']);
        $r->post('/{id}', [ShippingMethodController::class, 'update']);
    });

    // System settings (FR-00, FR-15 — super_admin only)
    $router->group('/settings', [AuthMiddleware::class, $perm('settings.manage')], static function (Router $r): void {
        $r->get('/', [SettingsController::class, 'index']);
        $r->post('/branding', [SettingsController::class, 'updateBranding']);
        $r->post('/invoice', [SettingsController::class, 'updateInvoice']);
        $r->post('/appearance', [SettingsController::class, 'updateAppearance']);
    });

    // Customers CRUD, export, tags, follow-ups & B2B (FR-02, FR-12, FR-15, ENH-03/04/08)
    $router->group('/customers', [AuthMiddleware::class], static function (Router $r) use ($perm): void {
        $r->get('/', [CustomerController::class, 'index'], [$perm('customers.view_all|customers.view_own')]);
        $r->get('/create', [CustomerController::class, 'create'], [$perm('customers.create')]);
        $r->post('/export', [CustomerController::class, 'export'], [$perm('customers.export')]);
        $r->post('/', [CustomerController::class, 'store'], [$perm('customers.create')]);
        $r->get('/{id}/edit', [CustomerController::class, 'edit'], [$perm('customers.edit_all|customers.edit_own')]);
        $r->post('/{id}/delete', [CustomerController::class, 'destroy'], [$perm('customers.delete')]);
        $r->post('/{id}/notes/{noteId}/delete', [CustomerController::class, 'deleteNote'], [$perm('customers.view_all|customers.view_own')]);
        $r->post('/{id}/notes', [CustomerController::class, 'addNote'], [$perm('customers.view_all|customers.view_own')]);
        $r->post('/{id}/tags', [FollowupController::class, 'syncCustomerTags'], [$perm('customers.edit_all|customers.edit_own')]);
        $r->post('/{id}/followups', [FollowupController::class, 'store'], [$perm('customers.view_all|customers.view_own')]);
        $r->post('/{id}/org-profile', [FollowupController::class, 'saveOrgProfile'], [$perm('customers.edit_all|customers.edit_own')]);
        $r->post('/{id}/contacts/{contactId}/delete', [FollowupController::class, 'deleteOrgContact'], [$perm('customers.edit_all|customers.edit_own')]);
        $r->post('/{id}/contacts', [FollowupController::class, 'addOrgContact'], [$perm('customers.edit_all|customers.edit_own')]);
        $r->post('/{id}', [CustomerController::class, 'update'], [$perm('customers.edit_all|customers.edit_own')]);
        $r->get('/{id}', [CustomerController::class, 'show'], [$perm('customers.view_all|customers.view_own')]);
    });
    $router->get('/api/v1/customers/check-duplicate', [CustomerController::class, 'checkDuplicate'], [AuthMiddleware::class, $perm('customers.create|customers.edit_own|customers.edit_all')]);
    $router->get('/api/v1/customers/search', [CustomerController::class, 'search'], [AuthMiddleware::class, $perm('customers.view_all|customers.view_own')]);

    // Follow-ups & seasonal tags
    $router->get('/followups', [FollowupController::class, 'index'], [AuthMiddleware::class, $perm('customers.view_all|customers.view_own')]);
    $router->post('/followups/{id}/complete', [FollowupController::class, 'complete'], [AuthMiddleware::class, $perm('customers.view_all|customers.view_own')]);
    $router->post('/followups/{id}/delete', [FollowupController::class, 'destroy'], [AuthMiddleware::class, $perm('customers.view_all|customers.view_own')]);
    $router->post('/tags', [FollowupController::class, 'storeTag'], [AuthMiddleware::class, $perm('settings.manage')]);
    $router->post('/tags/{id}/delete', [FollowupController::class, 'deleteTag'], [AuthMiddleware::class, $perm('settings.manage')]);

    // Loyalty & gamification leaderboard (FR-06, FR-10)
    $router->group('/loyalty', [AuthMiddleware::class], static function (Router $r) use ($perm): void {
        $r->get('/', [LoyaltyController::class, 'index']);
        $r->post('/tiers', [LoyaltyController::class, 'storeTier'], [$perm('settings.manage')]);
        $r->post('/tiers/{id}/delete', [LoyaltyController::class, 'deleteTier'], [$perm('settings.manage')]);
        $r->post('/tiers/{id}', [LoyaltyController::class, 'updateTier'], [$perm('settings.manage')]);
        $r->post('/recalculate', [LoyaltyController::class, 'recalculate'], [$perm('settings.manage')]);
    });

    // Sales invoices, proformas, installments & checks (FR-07, FR-13, FR-14, FR-16)
    $router->group('/invoices', [AuthMiddleware::class], static function (Router $r) use ($perm): void {
        $r->get('/', [InvoiceController::class, 'index'], [$perm('invoices.view_all|invoices.view_own')]);
        $r->get('/create', [InvoiceController::class, 'create'], [$perm('invoices.create')]);
        $r->post('/', [InvoiceController::class, 'store'], [$perm('invoices.create')]);
        $r->get('/{id}/print', [InvoiceController::class, 'print'], [$perm('invoices.view_all|invoices.view_own')]);
        $r->get('/{id}/pdf', [InvoiceController::class, 'pdf'], [$perm('invoices.view_all|invoices.view_own')]);
        $r->get('/{id}/edit', [InvoiceController::class, 'edit'], [$perm('invoices.edit_all|invoices.edit_own')]);
        $r->post('/{id}/finalize', [InvoiceController::class, 'finalize'], [$perm('invoices.edit_all|invoices.edit_own')]);
        $r->post('/{id}/cancel', [InvoiceController::class, 'cancel'], [$perm('invoices.cancel_all')]);
        $r->post('/{id}/fulfillment', [InvoiceController::class, 'fulfillment'], [$perm('invoices.edit_all|invoices.edit_own')]);
        $r->post('/{id}/installments', [FinanceController::class, 'createPlan'], [$perm('invoices.edit_all|invoices.edit_own')]);
        $r->post('/{id}/checks', [FinanceController::class, 'storeCheck'], [$perm('invoices.edit_all|invoices.edit_own')]);
        $r->post('/{id}', [InvoiceController::class, 'update'], [$perm('invoices.edit_all|invoices.edit_own')]);
        $r->get('/{id}', [InvoiceController::class, 'show'], [$perm('invoices.view_all|invoices.view_own')]);
    });
    $router->get('/finance/receivables', [FinanceController::class, 'receivables'], [AuthMiddleware::class, $perm('invoices.view_all|invoices.view_own')]);
    $router->post('/installments/{id}/pay', [FinanceController::class, 'payInstallment'], [AuthMiddleware::class, $perm('invoices.edit_all|invoices.edit_own')]);
    $router->post('/checks/{id}/status', [FinanceController::class, 'updateCheckStatus'], [AuthMiddleware::class, $perm('invoices.edit_all|invoices.edit_own')]);
    $router->post('/checks/{id}/delete', [FinanceController::class, 'deleteCheck'], [AuthMiddleware::class, $perm('invoices.edit_all|invoices.edit_own')]);
    $router->get('/checks/{id}/image', [FinanceController::class, 'checkImage'], [AuthMiddleware::class, $perm('invoices.view_all|invoices.view_own')]);

    // Reports & analytics (FR-09)
    $router->get('/reports', [AnalyticsController::class, 'index'], [AuthMiddleware::class, $perm('invoices.view_all|invoices.view_own')]);
    $router->get('/reports/export-sales', [AnalyticsController::class, 'exportSales'], [AuthMiddleware::class, $perm('invoices.view_all|invoices.view_own')]);
    $router->get('/api/v1/reports/summary', [AnalyticsController::class, 'apiSummary'], [AuthMiddleware::class, $perm('invoices.view_all|invoices.view_own')]);

    // Bot integrations & background job queue (FR-17, ADR-004)
    $router->get('/integrations/bots', [IntegrationController::class, 'bots'], [AuthMiddleware::class, $perm('bots.manage')]);
    $router->post('/integrations/bots', [IntegrationController::class, 'saveBots'], [AuthMiddleware::class, $perm('bots.manage')]);
    $router->post('/integrations/bots/test', [IntegrationController::class, 'testBot'], [AuthMiddleware::class, $perm('bots.manage')]);
    $router->get('/system/jobs', [IntegrationController::class, 'jobs'], [AuthMiddleware::class, $perm('settings.manage|bots.manage')]);
    $router->post('/system/jobs/run', [IntegrationController::class, 'runQueue'], [AuthMiddleware::class, $perm('settings.manage|bots.manage')]);
    $router->post('/system/jobs/{id}/retry', [IntegrationController::class, 'retryJob'], [AuthMiddleware::class, $perm('settings.manage|bots.manage')]);

    // Internal announcements & audit logs (FR-19, ENH-05)
    $router->get('/announcements', [AnnouncementController::class, 'index'], [AuthMiddleware::class]);
    $router->post('/announcements', [AnnouncementController::class, 'store'], [AuthMiddleware::class, $perm('announcements.manage')]);
    $router->post('/announcements/{id}/read', [AnnouncementController::class, 'markRead'], [AuthMiddleware::class]);
    $router->post('/announcements/{id}/delete', [AnnouncementController::class, 'destroy'], [AuthMiddleware::class, $perm('announcements.manage')]);
    $router->get('/api/v1/announcements/unread-count', [AnnouncementController::class, 'unreadCount'], [AuthMiddleware::class]);
    $router->get('/system/audit-logs', [AuditLogController::class, 'index'], [AuthMiddleware::class, $perm('audit.view')]);

    // Pure-PHP backups & restore (ENH-06)
    $router->get('/system/backups', [BackupController::class, 'index'], [AuthMiddleware::class, $perm('backups.manage')]);
    $router->post('/system/backups', [BackupController::class, 'create'], [AuthMiddleware::class, $perm('backups.manage')]);
    $router->get('/system/backups/{filename}/download', [BackupController::class, 'download'], [AuthMiddleware::class, $perm('backups.manage')]);
    $router->post('/system/backups/{filename}/restore', [BackupController::class, 'restore'], [AuthMiddleware::class, $perm('backups.manage')]);
    $router->post('/system/backups/{filename}/delete', [BackupController::class, 'delete'], [AuthMiddleware::class, $perm('backups.manage')]);
};
