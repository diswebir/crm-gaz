<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Exceptions\AuthorizationException;
use App\Core\Exceptions\ConflictException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Policies\AuthorizationService;
use App\Policies\InvoicePolicy;
use App\Repositories\CustomerRepository;
use App\Repositories\FinanceRepository;
use App\Repositories\ProductRepository;
use App\Repositories\ShippingMethodRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\CustomerService;
use App\Services\InvoicePdfService;
use App\Services\InvoiceService;
use App\Services\SettingService;

final class InvoiceController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly AuthorizationService $authz,
        private readonly InvoicePolicy $policy,
        private readonly InvoiceService $invoices,
        private readonly InvoicePdfService $pdf,
        private readonly SettingService $settings,
        private readonly CustomerRepository $customers,
        private readonly ProductRepository $products,
        private readonly ShippingMethodRepository $shipping,
        private readonly UserRepository $users,
        private readonly FinanceRepository $finance,
        private readonly Session $session,
        private readonly View $view
    ) {
    }

    public function index(Request $request): Response
    {
        $actor = $this->auth->user();
        $canViewAll = $this->authz->can($actor, 'invoices.view_all');

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'doc_type' => trim((string) $request->query('doc_type', '')),
            'status' => trim((string) $request->query('status', '')),
            'payment_status' => trim((string) $request->query('payment_status', '')),
            'channel' => trim((string) $request->query('channel', '')),
            'from' => trim((string) $request->query('from', '')),
            'to' => trim((string) $request->query('to', '')),
            'salesperson_id' => $canViewAll ? trim((string) $request->query('salesperson_id', '')) : '',
        ];
        $page = max(1, (int) $request->query('page', 1));
        $result = $this->invoices->list($actor, $filters, $page, 20);

        return Response::html($this->view->render('invoices/index', [
            'title' => 'فاکتورها و پیش‌فاکتورها',
            'result' => $result,
            'filters' => $filters,
            'channels' => CustomerService::CHANNELS,
            'paymentStatuses' => InvoiceService::PAYMENT_STATUSES,
            'canViewAll' => $canViewAll,
            'staffList' => $canViewAll ? $this->users->listActive() : [],
        ]));
    }

    public function create(Request $request): Response
    {
        $actor = $this->auth->user();
        $preCustomerId = (int) $request->query('customer_id', 0);
        $preCustomer = $preCustomerId > 0
            ? $this->customers->findById($preCustomerId, $this->authz->customerScope($actor))
            : null;

        return Response::html($this->view->render('invoices/form', [
            'title' => 'صدور فاکتور / پیش‌فاکتور جدید',
            'invoice' => null,
            'items' => [],
            'preCustomer' => $preCustomer,
            'channels' => CustomerService::CHANNELS,
            'shippingMethods' => $this->shipping->listActive(),
            'initialProducts' => $this->products->searchActiveForPicker('', 50),
        ]));
    }

    public function store(Request $request): Response
    {
        $actor = $this->auth->user();
        try {
            $created = $this->invoices->create($actor, $request->post(), $request);
        } catch (ConflictException $e) {
            if ($request->wantsJson()) {
                throw $e;
            }
            $this->session->flash('error', $e->getMessage());
            $this->session->flashInput($request->post());
            return Response::redirect($request->basePath() . '/invoices/create', 302);
        }

        if ($request->wantsJson()) {
            return Response::apiSuccess($created, 'سند با موفقیت ثبت شد.', 201);
        }

        $label = $created['doc_type'] === 'proforma' ? 'پیش‌فاکتور' : 'فاکتور قطعی';
        $this->session->flash('success', $label . ' به شماره ' . $created['invoice_number'] . ' ثبت شد.');
        return Response::redirect($request->basePath() . '/invoices/' . (int) $created['id'], 302);
    }

    public function show(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $data = $this->invoices->findForView($actor, $id);
        $inv = $data['invoice'];

        return Response::html($this->view->render('invoices/show', [
            'title' => ($inv['doc_type'] === 'proforma' ? 'پیش‌فاکتور ' : 'فاکتور ') . $inv['invoice_number'],
            'invoice' => $inv,
            'items' => $data['items'],
            'customer' => $data['customer'],
            'installmentPlan' => $this->finance->findPlanForInvoice($id),
            'installments' => $this->finance->listInstallmentsForInvoice($id),
            'checks' => $this->finance->listChecksForInvoice($id),
            'checkStatuses' => FinanceRepository::CHECK_STATUSES,
            'canEdit' => $this->policy->canEdit($actor, $inv),
            'canCancel' => $this->authz->can($actor, 'invoices.cancel_all'),
            'deliveryStatuses' => InvoiceService::DELIVERY_STATUSES,
            'paymentStatuses' => InvoiceService::PAYMENT_STATUSES,
        ]));
    }

    public function edit(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $data = $this->invoices->findForView($actor, $id);
        $inv = $data['invoice'];

        if (!$this->policy->canEdit($actor, $inv)) {
            throw new AuthorizationException('شما مجوز ویرایش این پیش‌فاکتور را ندارید.');
        }
        if ($inv['doc_type'] !== 'proforma' || $inv['status'] !== 'draft') {
            $this->session->flash('warning', 'تنها پیش‌فاکتورهای پیش‌نویس قابل ویرایش هستند.');
            return Response::redirect($request->basePath() . '/invoices/' . $id, 302);
        }

        return Response::html($this->view->render('invoices/form', [
            'title' => 'ویرایش پیش‌فاکتور ' . $inv['invoice_number'],
            'invoice' => $inv,
            'items' => $data['items'],
            'preCustomer' => $data['customer'] ?? [
                'id' => (int) $inv['customer_id'],
                'full_name' => $inv['customer_name_snapshot'],
                'company_name' => '',
                'customer_type' => $inv['customer_type_snapshot'],
                'channel' => $inv['channel'],
                'phone' => $inv['customer_phone_snapshot'],
            ],
            'channels' => CustomerService::CHANNELS,
            'shippingMethods' => $this->shipping->listActive(),
            'initialProducts' => $this->products->searchActiveForPicker('', 50),
        ]));
    }

    public function update(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $updated = $this->invoices->updateProforma($actor, $id, $request->post(), $request);

        if ($request->wantsJson()) {
            return Response::apiSuccess($updated);
        }

        $this->session->flash('success', 'تغییرات پیش‌فاکتور ' . $updated['invoice_number'] . ' ذخیره شد.');
        return Response::redirect($request->basePath() . '/invoices/' . $id, 302);
    }

    public function finalize(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        try {
            $updated = $this->invoices->finalizeProforma($actor, $id, $request->post(), $request);
        } catch (ConflictException $e) {
            if ($request->wantsJson()) {
                throw $e;
            }
            $this->session->flash('error', $e->getMessage());
            return Response::redirect($request->basePath() . '/invoices/' . $id, 302);
        }

        if ($request->wantsJson()) {
            return Response::apiSuccess($updated, 'فاکتور قطعی شد.');
        }

        $this->session->flash('success', 'پیش‌فاکتور به فاکتور قطعی ' . $updated['invoice_number'] . ' تبدیل و موجودی کسر شد.');
        return Response::redirect($request->basePath() . '/invoices/' . $id, 302);
    }

    public function cancel(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        try {
            $updated = $this->invoices->cancel($actor, $id, (string) $request->input('cancel_reason', ''), $request);
        } catch (ConflictException $e) {
            if ($request->wantsJson()) {
                throw $e;
            }
            $this->session->flash('error', $e->getMessage());
            return Response::redirect($request->basePath() . '/invoices/' . $id, 302);
        }

        if ($request->wantsJson()) {
            return Response::apiSuccess($updated, 'فاکتور ابطال شد.');
        }

        $this->session->flash('success', 'سند ' . $updated['invoice_number'] . ' ابطال شد.');
        return Response::redirect($request->basePath() . '/invoices/' . $id, 302);
    }

    public function fulfillment(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $updated = $this->invoices->updatePaymentAndDelivery($actor, $id, $request->post(), $request);

        if ($request->wantsJson()) {
            return Response::apiSuccess($updated);
        }

        $this->session->flash('success', 'وضعیت پرداخت و ارسال به‌روزرسانی شد.');
        return Response::redirect($request->basePath() . '/invoices/' . $id, 302);
    }

    public function print(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $data = $this->invoices->findForView($actor, $id);
        $inv = $data['invoice'];

        $format = $request->query('format', 'a4') === 'thermal' ? 'thermal' : 'a4';
        $reqWidth = (int) $request->query('width', 0);
        $thermalWidth = in_array($reqWidth, [58, 80], true) ? $reqWidth : $this->settings->thermalWidth();
        $autoPrint = (string) $request->query('autoprint', '0') === '1';

        $branding = $this->settings->branding();
        $logo = (string) ($branding['logo_light'] ?? '');
        $logoUrl = $logo !== '' ? $request->basePath() . '/media/branding/' . $logo : null;

        $template = $format === 'thermal' ? 'invoices/print_thermal' : 'invoices/print_a4';
        return Response::html($this->view->render($template, [
            'title' => ($inv['doc_type'] === 'proforma' ? 'چاپ پیش‌فاکتور ' : 'چاپ فاکتور ') . $inv['invoice_number'],
            'invoice' => $inv,
            'items' => $data['items'],
            'customer' => $data['customer'],
            'branding' => $branding,
            'logoUrl' => $logoUrl,
            'invoiceFooter' => (string) ($branding['invoice_footer'] ?? ''),
            'format' => $format,
            'thermalWidth' => $thermalWidth,
            'autoPrint' => $autoPrint,
        ], 'layouts/print'));
    }

    public function pdf(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $data = $this->invoices->findForView($actor, $id);
        $inv = $data['invoice'];

        // Release PHP session lock before CPU-intensive PDF generation
        $this->session->release();

        $format = $request->query('format', 'a4') === 'thermal' ? 'thermal' : 'a4';
        $reqWidth = (int) $request->query('width', 0);
        $thermalWidth = in_array($reqWidth, [58, 80], true) ? $reqWidth : $this->settings->thermalWidth();
        $download = (string) $request->query('download', '0') === '1';

        $bytes = $this->pdf->render($inv, $data['items'], $data['customer'], $format, $thermalWidth);
        $safeNum = preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $inv['invoice_number']) ?: ('invoice-' . $id);
        $filename = $safeNum . ($format === 'thermal' ? "-{$thermalWidth}mm" : '') . '.pdf';

        return Response::binary($bytes, 'application/pdf', $download ? 'attachment' : 'inline', $filename);
    }
}
