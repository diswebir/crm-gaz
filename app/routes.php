<?php
// Route table — all routes resolve through the front controller (index.php).
declare(strict_types=1);

use App\Core\Router;
use App\Modules\Announcements\AnnouncementsController;
use App\Modules\Audit\AuditController;
use App\Modules\Auth\AuthController;
use App\Modules\Backup\BackupController;
use App\Modules\Reports\ReportsController;
use App\Modules\Catalog\ProductController;
use App\Modules\Catalog\ImportController;
use App\Modules\Customers\CustomerController;
use App\Modules\Dashboard\DashboardController;
use App\Modules\Finance\FinanceController;
use App\Modules\Sales\InvoiceController;
use App\Modules\Sales\ShippingController;
use App\Modules\Search\SearchController;
use App\Modules\Settings\SettingsController;
use App\Modules\Setup\SetupController;
use App\Modules\System\CronController;
use App\Modules\Staff\StaffController;

/** @var Router $router */

$router->get('/', [DashboardController::class, 'index']);

// Auth
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->post('/logout', [AuthController::class, 'logout']);
$router->get('/change-password', [AuthController::class, 'showChangePassword']);
$router->post('/change-password', [AuthController::class, 'changePassword']);

// Setup wizard (FR-00) — locked after install
$router->get('/setup', [SetupController::class, 'welcome']);
$router->post('/setup/database', [SetupController::class, 'database']);
$router->get('/setup/admin', [SetupController::class, 'admin']);
$router->post('/setup/admin', [SetupController::class, 'saveAdmin']);
$router->get('/setup/branding', [SetupController::class, 'branding']);
$router->post('/setup/branding', [SetupController::class, 'saveBranding']);
$router->get('/setup/currency', [SetupController::class, 'currency']);
$router->post('/setup/currency', [SetupController::class, 'saveCurrency']);
$router->get('/setup/theme', [SetupController::class, 'theme']);
$router->post('/setup/theme', [SetupController::class, 'finish']);

// Dashboard
$router->get('/dashboard', [DashboardController::class, 'index']);

// Staff management & RBAC (FR-08)
$router->get('/staff', [StaffController::class, 'index']);
$router->get('/staff/create', [StaffController::class, 'create']);
$router->post('/staff', [StaffController::class, 'store']);
$router->get('/staff/transfer', [StaffController::class, 'transferForm']);
$router->post('/staff/transfer', [StaffController::class, 'transfer']);
$router->get('/staff/{id}/edit', [StaffController::class, 'edit']);
$router->post('/staff/{id}', [StaffController::class, 'update']);
$router->post('/staff/{id}/deactivate', [StaffController::class, 'deactivate']);
$router->post('/staff/{id}/activate', [StaffController::class, 'activate']);
$router->get('/staff/{id}/reassign', [StaffController::class, 'reassignForm']);
$router->post('/staff/{id}/reassign', [StaffController::class, 'reassign']);

// Products & inventory (FR-01, ENH-01)
$router->get('/products', [ProductController::class, 'index']);
$router->get('/products/create', [ProductController::class, 'create']);
$router->post('/products', [ProductController::class, 'store']);
$router->get('/products/{id}/edit', [ProductController::class, 'edit']);
$router->post('/products/{id}', [ProductController::class, 'update']);
$router->post('/products/{id}/delete', [ProductController::class, 'delete']);
$router->post('/products/{id}/stock-in', [ProductController::class, 'stockIn']);

// Products bulk import (FR-01)
$router->get('/products/import', [ImportController::class, 'form']);
$router->get('/products/import/template', [ImportController::class, 'template']);
$router->post('/products/import/preview', [ImportController::class, 'preview']);
$router->post('/products/import/commit', [ImportController::class, 'commit']);
$router->post('/products/import/errors-csv', [ImportController::class, 'errorsCsv']);

// Customers & 360° profile (FR-02, FR-03, ENH-03, ENH-08)
$router->get('/customers', [CustomerController::class, 'index']);
$router->get('/customers/create', [CustomerController::class, 'create']);
$router->post('/customers', [CustomerController::class, 'store']);
$router->post('/customers/quick-add', [CustomerController::class, 'quickAdd']);
$router->get('/customers/{id}/loyalty', [CustomerController::class, 'loyaltyJson']);
$router->get('/customers/export.xlsx', [CustomerController::class, 'exportExcel']);
$router->get('/customers/export.pdf', [CustomerController::class, 'exportPdf']);
$router->get('/customers/{id}', [CustomerController::class, 'show']);
$router->get('/customers/{id}/edit', [CustomerController::class, 'edit']);
$router->post('/customers/{id}', [CustomerController::class, 'update']);
$router->post('/customers/{id}/delete', [CustomerController::class, 'delete']);
$router->post('/customers/{id}/interactions', [CustomerController::class, 'addInteraction']);
$router->post('/interactions/{id}/done', [CustomerController::class, 'completeInteraction']);

// Invoices & sales (FR-07)
$router->get('/sales/invoices', [InvoiceController::class, 'index']);
$router->get('/sales/invoices/new', [InvoiceController::class, 'create']);
$router->post('/sales/invoices', [InvoiceController::class, 'store']);
$router->get('/sales/invoices/{id}', [InvoiceController::class, 'show']);
$router->get('/sales/invoices/{id}/print', [InvoiceController::class, 'print']);
$router->post('/sales/invoices/{id}/cancel', [InvoiceController::class, 'cancel']);
$router->post('/sales/invoices/{id}/payment', [InvoiceController::class, 'updatePayment']);
$router->post('/sales/invoices/{id}/delivery', [InvoiceController::class, 'updateDelivery']);

// Installments & Sayadi checks (FR-14)
$router->get('/finance/installments', [FinanceController::class, 'installmentsIndex']);
$router->get('/finance/installments/create', [FinanceController::class, 'installmentCreate']);
$router->post('/finance/installments', [FinanceController::class, 'installmentStore']);
$router->post('/finance/installments/{id}/paid', [FinanceController::class, 'installmentPaid']);
$router->get('/finance/checks', [FinanceController::class, 'checksIndex']);
$router->get('/finance/checks/create', [FinanceController::class, 'checkCreate']);
$router->post('/finance/checks', [FinanceController::class, 'checkStore']);
$router->post('/finance/checks/{id}/status', [FinanceController::class, 'checkStatus']);

// Shipping methods (FR-16)
$router->get('/settings/shipping', [ShippingController::class, 'index']);
$router->post('/settings/shipping', [ShippingController::class, 'store']);
$router->post('/settings/shipping/{id}', [ShippingController::class, 'update']);
$router->post('/settings/shipping/{id}/toggle', [ShippingController::class, 'toggle']);

// Internal announcements (FR-19)
$router->get('/announcements', [AnnouncementsController::class, 'index']);
$router->get('/announcements/create', [AnnouncementsController::class, 'create']);
$router->post('/announcements', [AnnouncementsController::class, 'store']);
$router->post('/announcements/{id}/delete', [AnnouncementsController::class, 'delete']);

// Global search (FR-04-lite)
$router->get('/search', [SearchController::class, 'page']);
$router->get('/search/suggest', [SearchController::class, 'suggest']);

// Reports (FR-09 basic; CSV export)
$router->get('/reports', [ReportsController::class, 'index']);
$router->get('/reports/export', [ReportsController::class, 'export']);

// Audit viewer (ENH-05)
$router->get('/audit', [AuditController::class, 'index']);
$router->get('/audit/export', [AuditController::class, 'export']);

// Backup (ENH-06)
$router->get('/backup', [BackupController::class, 'index']);
$router->get('/backup/download', [BackupController::class, 'download']);

// Settings (FR-00 post-install edits) + theme preference
$router->get('/settings', [SettingsController::class, 'index']);
$router->post('/settings', [SettingsController::class, 'update']);
$router->post('/preferences/theme', [SettingsController::class, 'themePreference']);

// Bot settings (FR-17) — super_admin only (enforced in controller)
$router->get('/settings/bots', [SettingsController::class, 'bots']);
$router->post('/settings/bots', [SettingsController::class, 'botsUpdate']);
$router->post('/settings/bots/test', [SettingsController::class, 'botsTest']);
$router->post('/settings/bots/cron-key', [SettingsController::class, 'botsRegenerateCronKey']);

// Secret cron endpoint (ENH-04 / FR-17): drain queue, sweep overdue, optional backup
$router->get('/cron/drain', [CronController::class, 'drain']);
