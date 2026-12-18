<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Digits;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Policies\AuthorizationService;
use App\Policies\CustomerPolicy;
use App\Repositories\CustomerRepository;
use App\Repositories\CustomerTagRepository;
use App\Repositories\FollowupRepository;
use App\Repositories\OrganizationRepository;
use App\Services\AuditLogger;
use App\Services\AuthService;
use App\Services\FollowupService;

final class FollowupController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly AuthorizationService $authz,
        private readonly CustomerPolicy $customerPolicy,
        private readonly CustomerRepository $customers,
        private readonly CustomerTagRepository $tags,
        private readonly OrganizationRepository $orgs,
        private readonly FollowupService $followups,
        private readonly AuditLogger $audit,
        private readonly Session $session,
        private readonly View $view
    ) {
    }

    public function index(Request $request): Response
    {
        $actor = $this->auth->user();
        $status = trim((string) $request->query('status', 'pending'));
        if (!in_array($status, ['pending', 'overdue', 'done', 'all'], true)) {
            $status = 'pending';
        }
        return Response::html($this->view->render('followups/index', [
            'title' => 'پیگیری‌ها و برچسب‌های مشتریان',
            'status' => $status,
            'items' => $this->followups->list($actor, ['status' => $status]),
            'types' => FollowupRepository::TYPES,
            'allTags' => $this->tags->listAll(),
            'canManageTags' => $this->authz->can($actor, 'settings.manage'),
        ]));
    }

    public function store(Request $request): Response
    {
        $actor = $this->auth->user();
        $customerId = (int) $request->param('id');
        $this->followups->create($actor, $customerId, $request->post(), $request);
        $this->session->flash('success', 'یادآور پیگیری جدید ثبت شد.');
        return Response::redirect($request->basePath() . '/customers/' . $customerId, 302);
    }

    public function complete(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $outcome = trim((string) $request->input('outcome', ''));
        $customerId = $this->followups->complete($actor, $id, $outcome, $request);
        $this->session->flash('success', 'پیگیری به عنوان انجام‌شده علامت‌گذاری شد.');
        $returnTo = (string) $request->input('return_to', '/customers/' . $customerId);
        if (!str_starts_with($returnTo, '/') || str_starts_with($returnTo, '//')) {
            $returnTo = '/followups';
        }
        return Response::redirect($request->basePath() . $returnTo, 302);
    }

    public function destroy(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $customerId = $this->followups->delete($actor, $id, $request);
        $this->session->flash('success', 'پیگیری حذف شد.');
        $returnTo = (string) $request->input('return_to', '/customers/' . $customerId);
        if (!str_starts_with($returnTo, '/') || str_starts_with($returnTo, '//')) {
            $returnTo = '/followups';
        }
        return Response::redirect($request->basePath() . $returnTo, 302);
    }

    public function syncCustomerTags(Request $request): Response
    {
        $actor = $this->auth->user();
        $customerId = (int) $request->param('id');
        $c = $this->customers->findById($customerId, null);
        if ($c === null || !$this->customerPolicy->canEdit($actor, $c)) {
            throw new NotFoundException('مشتری مورد نظر یافت نشد.');
        }
        $raw = $request->input('tag_ids', []);
        $ids = is_array($raw) ? array_map('intval', $raw) : [];
        $this->tags->syncForCustomer($customerId, $ids);
        $this->audit->log($actor, 'customer.tags_synced', 'customer', $customerId, null, ['tag_ids' => $ids], $request);
        $this->session->flash('success', 'برچسب‌های مشتری به‌روزرسانی شد.');
        return Response::redirect($request->basePath() . '/customers/' . $customerId, 302);
    }

    public function storeTag(Request $request): Response
    {
        $actor = $this->auth->user();
        $nameFa = trim((string) $request->input('name_fa', ''));
        $slug = strtolower(trim((string) $request->input('slug', '')));
        $color = trim((string) $request->input('color_hex', '#059669'));
        if ($slug === '') {
            $slug = 'tag-' . substr(bin2hex(random_bytes(4)), 0, 8);
        }
        if ($nameFa === '' || !preg_match('/^[a-z0-9_-]{2,60}$/', $slug)) {
            throw new ValidationException(['name_fa' => ['نام فارسی برچسب و شناسه معتبر الزامی است.']]);
        }
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            $color = '#059669';
        }
        $id = $this->tags->create($slug, $nameFa, $color);
        $this->audit->log($actor, 'tag.created', 'customer_tag', $id, null, ['slug' => $slug, 'name_fa' => $nameFa], $request);
        $this->session->flash('success', 'برچسب «' . $nameFa . '» ایجاد شد.');
        return Response::redirect($request->basePath() . '/followups', 302);
    }

    public function deleteTag(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $this->tags->delete($id);
        $this->audit->log($actor, 'tag.deleted', 'customer_tag', $id, null, null, $request);
        $this->session->flash('success', 'برچسب حذف شد.');
        return Response::redirect($request->basePath() . '/followups', 302);
    }

    public function saveOrgProfile(Request $request): Response
    {
        $actor = $this->auth->user();
        $customerId = (int) $request->param('id');
        $c = $this->customers->findById($customerId, null);
        if ($c === null || !$this->customerPolicy->canEdit($actor, $c)) {
            throw new NotFoundException('مشتری مورد نظر یافت نشد.');
        }
        $post = $request->post();
        $discount = (float) Digits::toLatin(trim((string) ($post['custom_discount_percent'] ?? '0')));
        if ($discount < 0 || $discount > 100) {
            throw new ValidationException(['custom_discount_percent' => ['درصد تخفیف توافقی باید بین ۰ تا ۱۰۰ باشد.']]);
        }
        $this->orgs->upsertProfile($customerId, [
            'national_org_id' => Digits::onlyDigits((string) ($post['national_org_id'] ?? '')),
            'economic_code' => Digits::onlyDigits((string) ($post['economic_code'] ?? '')),
            'registration_number' => Digits::onlyDigits((string) ($post['registration_number'] ?? '')),
            'credit_limit' => max(0, (int) Digits::toLatin(trim((string) ($post['credit_limit'] ?? '0')))),
            'custom_discount_percent' => $discount,
            'website' => trim((string) ($post['website'] ?? '')),
            'notes' => trim((string) ($post['notes'] ?? '')),
        ]);
        $this->audit->log($actor, 'organization.profile_updated', 'customer', $customerId, null, null, $request);
        $this->session->flash('success', 'مشخصات حقوقی و اعتباری سازمان ذخیره شد.');
        return Response::redirect($request->basePath() . '/customers/' . $customerId, 302);
    }

    public function addOrgContact(Request $request): Response
    {
        $actor = $this->auth->user();
        $customerId = (int) $request->param('id');
        $c = $this->customers->findById($customerId, null);
        if ($c === null || !$this->customerPolicy->canEdit($actor, $c)) {
            throw new NotFoundException('مشتری مورد نظر یافت نشد.');
        }
        $name = trim((string) $request->input('full_name', ''));
        $phone = Digits::toLatin(trim((string) $request->input('phone', '')));
        if ($name === '' || $phone === '') {
            throw new ValidationException(['full_name' => ['نام و شماره تماس رابط سازمانی الزامی است.']]);
        }
        $this->orgs->addContact($customerId, [
            'full_name' => $name,
            'job_title' => trim((string) $request->input('job_title', '')),
            'phone' => $phone,
            'email' => trim((string) $request->input('email', '')),
            'is_primary' => in_array((string) $request->input('is_primary', '0'), ['1', 'true', 'on'], true),
        ]);
        $this->session->flash('success', 'رابط سازمانی جدید اضافه شد.');
        return Response::redirect($request->basePath() . '/customers/' . $customerId, 302);
    }

    public function deleteOrgContact(Request $request): Response
    {
        $actor = $this->auth->user();
        $customerId = (int) $request->param('id');
        $contactId = (int) $request->param('contactId');
        $c = $this->customers->findById($customerId, null);
        if ($c === null || !$this->customerPolicy->canEdit($actor, $c)) {
            throw new NotFoundException('مشتری مورد نظر یافت نشد.');
        }
        $this->orgs->deleteContact($customerId, $contactId);
        $this->session->flash('success', 'رابط سازمانی حذف شد.');
        return Response::redirect($request->basePath() . '/customers/' . $customerId, 302);
    }
}
