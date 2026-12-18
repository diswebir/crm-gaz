<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Digits;
use App\Core\Exceptions\AuthorizationException;
use App\Core\Exceptions\HttpException;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Policies\AuthorizationService;
use App\Policies\CustomerPolicy;
use App\Repositories\CustomerRepository;
use App\Repositories\CustomerTagRepository;
use App\Repositories\FinanceRepository;
use App\Repositories\FollowupRepository;
use App\Repositories\LoyaltyTierRepository;
use App\Repositories\OrganizationRepository;
use App\Repositories\ShippingMethodRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\CustomerExportService;
use App\Services\CustomerProfileService;
use App\Services\CustomerService;
use App\Services\LoyaltyService;

final class CustomerController
{
    private const DEDUP_MAX_ATTEMPTS = 30;
    private const DEDUP_DECAY_SECONDS = 60;

    public function __construct(
        private readonly AuthService $auth,
        private readonly AuthorizationService $authz,
        private readonly CustomerPolicy $policy,
        private readonly CustomerService $customers,
        private readonly CustomerProfileService $profile,
        private readonly CustomerRepository $customerRepo,
        private readonly CustomerTagRepository $tags,
        private readonly LoyaltyTierRepository $tiers,
        private readonly LoyaltyService $loyalty,
        private readonly FollowupRepository $followups,
        private readonly OrganizationRepository $orgs,
        private readonly CustomerExportService $exporter,
        private readonly UserRepository $users,
        private readonly ShippingMethodRepository $shipping,
        private readonly RateLimiter $limiter,
        private readonly Session $session,
        private readonly View $view
    ) {
    }

    public function index(Request $request): Response
    {
        $actor = $this->auth->user();
        $canViewAll = $this->authz->can($actor, 'customers.view_all');
        $canTransfer = $this->authz->can($actor, 'customers.transfer');

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'channel' => trim((string) $request->query('channel', '')),
            'customer_type' => trim((string) $request->query('customer_type', '')),
            'assigned_to' => $canViewAll ? trim((string) $request->query('assigned_to', '')) : '',
            'city' => trim((string) $request->query('city', '')),
            'tag_id' => trim((string) $request->query('tag_id', '')),
            'loyalty_tier_id' => trim((string) $request->query('loyalty_tier_id', '')),
            'from' => trim((string) $request->query('from', '')),
            'to' => trim((string) $request->query('to', '')),
            'inactive_days' => trim((string) $request->query('inactive_days', '')),
        ];
        $page = max(1, (int) $request->query('page', 1));
        $result = $this->customers->list($actor, $filters, $page, 20);
        $ids = array_map(static fn(array $c): int => (int) $c['id'], $result['items']);

        return Response::html($this->view->render('customers/index', [
            'title' => 'مدیریت مشتریان',
            'result' => $result,
            'customerTagsMap' => $this->tags->forCustomers($ids),
            'allTags' => $this->tags->listAll(),
            'allTiers' => $this->tiers->listAll(),
            'filters' => $filters,
            'channels' => CustomerService::CHANNELS,
            'types' => CustomerService::TYPES,
            'canViewAll' => $canViewAll,
            'canTransfer' => $canTransfer,
            'canExport' => $this->authz->can($actor, 'customers.export'),
            'staffList' => ($canViewAll || $canTransfer) ? $this->users->listActive() : [],
        ]));
    }

    public function create(Request $request): Response
    {
        $actor = $this->auth->user();
        $canViewAll = $this->authz->can($actor, 'customers.view_all');

        return Response::html($this->view->render('customers/form', [
            'title' => 'ثبت مشتری جدید',
            'customer' => null,
            'channels' => CustomerService::CHANNELS,
            'types' => CustomerService::TYPES,
            'shippingMethods' => $this->shipping->listActive(),
            'canAssign' => $canViewAll,
            'staffList' => $canViewAll ? $this->users->listActive() : [],
        ]));
    }

    public function store(Request $request): Response
    {
        $actor = $this->auth->user();
        $created = $this->customers->create($actor, $request->post(), $request);
        $this->session->flash('success', 'مشتری «' . $created['full_name'] . '» با موفقیت ثبت شد.');

        if ($request->wantsJson()) {
            return Response::apiSuccess($created, 'مشتری با موفقیت ثبت شد.', 201);
        }

        return Response::redirect($request->basePath() . '/customers/' . (int) $created['id'], 302);
    }

    public function edit(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $customer = $this->customers->findScopedOrFail($actor, $id);
        if (!$this->policy->canEdit($actor, $customer)) {
            throw new AuthorizationException('شما مجوز ویرایش این مشتری را ندارید.');
        }

        $canAssign = $this->authz->can($actor, 'customers.transfer');
        return Response::html($this->view->render('customers/form', [
            'title' => 'ویرایش مشتری: ' . $customer['full_name'],
            'customer' => $customer,
            'channels' => CustomerService::CHANNELS,
            'types' => CustomerService::TYPES,
            'shippingMethods' => $this->shipping->listActive(),
            'canAssign' => $canAssign,
            'staffList' => $canAssign ? $this->users->listActive() : [],
        ]));
    }

    public function update(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $updated = $this->customers->update($actor, $id, $request->post(), $request);
        $this->session->flash('success', 'اطلاعات مشتری «' . $updated['full_name'] . '» ذخیره شد.');

        if ($request->wantsJson()) {
            return Response::apiSuccess($updated);
        }

        return Response::redirect($request->basePath() . '/customers/' . $id, 302);
    }

    public function destroy(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $this->customers->softDelete($actor, $id, $request);
        $this->session->flash('success', 'مشتری با موفقیت حذف شد.');
        return Response::redirect($request->basePath() . '/customers', 302);
    }

    public function show(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $invPage = max(1, (int) $request->query('inv_page', 1));
        $data = $this->profile->getProfile($actor, $id, $invPage, 15);
        $canTransfer = $this->authz->can($actor, 'customers.transfer');

        return Response::html($this->view->render('customers/show', [
            'title' => $data['customer']['full_name'],
            'customer' => $data['customer'],
            'stats' => $data['stats'],
            'invoices' => $data['invoices'],
            'notes' => $data['notes'],
            'canEdit' => $this->policy->canEdit($actor, $data['customer']),
            'canTransfer' => $canTransfer,
            'canCreateInvoice' => $this->policy->canCreateInvoiceFor($actor, $data['customer']),
            'isAdminOrManager' => $this->authz->isAdminOrManager($actor),
            'customerTags' => $this->tags->forCustomer($id),
            'allTags' => $this->tags->listAll(),
            'loyaltyProgress' => $this->loyalty->progressForCustomer($id),
            'followups' => $this->followups->forCustomer($id),
            'orgProfile' => $data['customer']['customer_type'] === 'organization' ? $this->orgs->findProfile($id) : null,
            'orgContacts' => $data['customer']['customer_type'] === 'organization' ? $this->orgs->listContacts($id) : [],
            'staffList' => $canTransfer ? $this->users->listActive((int) $data['customer']['assigned_to']) : [],
        ]));
    }

    public function addNote(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $note = $this->profile->addNote($actor, $id, (string) $request->input('body', ''), $request);

        if ($request->wantsJson()) {
            return Response::apiSuccess($note, 'یادداشت ثبت شد.', 201);
        }

        $this->session->flash('success', 'یادداشت با موفقیت ثبت شد.');
        return Response::redirect($request->basePath() . '/customers/' . $id . '#notes', 302);
    }

    public function deleteNote(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $noteId = (int) $request->param('noteId');
        $this->profile->deleteNote($actor, $id, $noteId, $request);

        if ($request->wantsJson()) {
            return Response::apiSuccess(['deleted' => true]);
        }

        $this->session->flash('success', 'یادداشت حذف شد.');
        return Response::redirect($request->basePath() . '/customers/' . $id . '#notes', 302);
    }

    public function checkDuplicate(Request $request): Response
    {
        $actor = $this->auth->user();
        $bucket = 'dedup:' . (int) $actor['id'] . ':' . $request->ip();

        if ($this->limiter->tooManyAttempts($bucket, self::DEDUP_MAX_ATTEMPTS)) {
            $retry = max(1, $this->limiter->availableIn($bucket));
            throw new HttpException(
                429,
                'تعداد درخواست‌های بررسی تکراری بیش از حد مجاز است. لطفاً ' . Digits::toPersian($retry) . ' ثانیه دیگر تلاش کنید.',
                'RATE_LIMITED',
                ['Retry-After' => (string) $retry]
            );
        }
        $this->limiter->hit($bucket, self::DEDUP_DECAY_SECONDS);
        $this->session->release();

        $phone = (string) $request->query('phone', '');
        $nationalId = (string) $request->query('national_id', '');
        $excludeId = (int) $request->query('exclude_id', 0);

        $result = $this->customers->checkDuplicate($actor, $phone, $nationalId, $excludeId > 0 ? $excludeId : null);
        return Response::apiSuccess($result);
    }

    public function search(Request $request): Response
    {
        $actor = $this->auth->user();
        $this->session->release();

        $q = trim((string) $request->query('q', ''));
        $rows = $this->customerRepo->search($q, $this->authz->customerScope($actor), 15);

        $items = array_map(static fn(array $c): array => [
            'id' => (int) $c['id'],
            'customer_type' => $c['customer_type'],
            'full_name' => $c['full_name'],
            'company_name' => $c['company_name'],
            'channel' => $c['channel'],
            'phone' => $c['phone'],
            'default_shipping_method_id' => $c['default_shipping_method_id'] !== null ? (int) $c['default_shipping_method_id'] : null,
        ], $rows);

        return Response::apiSuccess(['items' => $items]);
    }

    public function export(Request $request): Response
    {
        $actor = $this->auth->user();
        $canViewAll = $this->authz->can($actor, 'customers.view_all');
        $post = $request->post();
        $format = trim((string) ($post['format'] ?? 'xlsx'));
        $scopeMode = trim((string) ($post['scope'] ?? 'filtered'));
        $selectedRaw = $post['customer_ids'] ?? [];
        $selectedIds = ($scopeMode === 'selected' && is_array($selectedRaw))
            ? array_values(array_filter(array_map('intval', $selectedRaw), static fn(int $i): bool => $i > 0))
            : [];
        $colsRaw = $post['columns'] ?? CustomerExportService::DEFAULT_COLUMNS;
        $columns = is_array($colsRaw) ? array_map('strval', $colsRaw) : CustomerExportService::DEFAULT_COLUMNS;

        $filters = [
            'q' => trim((string) ($post['q'] ?? '')),
            'channel' => trim((string) ($post['channel'] ?? '')),
            'customer_type' => trim((string) ($post['customer_type'] ?? '')),
            'assigned_to' => $canViewAll ? trim((string) ($post['assigned_to'] ?? '')) : '',
            'city' => trim((string) ($post['city'] ?? '')),
            'tag_id' => trim((string) ($post['tag_id'] ?? '')),
            'loyalty_tier_id' => trim((string) ($post['loyalty_tier_id'] ?? '')),
            'from' => trim((string) ($post['from'] ?? '')),
            'to' => trim((string) ($post['to'] ?? '')),
            'inactive_days' => trim((string) ($post['inactive_days'] ?? '')),
        ];

        $this->session->release();
        $out = $this->exporter->export($actor, $format, $filters, $selectedIds, $columns, $request);
        return Response::binary($out['bytes'], $out['content_type'], 'attachment', $out['filename']);
    }
}
