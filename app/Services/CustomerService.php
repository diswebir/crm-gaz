<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Digits;
use App\Core\Exceptions\AuthorizationException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Jalali;
use App\Core\Request;
use App\Core\Validator;
use App\Policies\AuthorizationService;
use App\Policies\CustomerPolicy;
use App\Repositories\CustomerRepository;
use App\Repositories\ShippingMethodRepository;
use App\Repositories\UserRepository;

/**
 * Customer CRUD with strict RBAC scoping and privacy-safe deduplication (FR-02, ENH-03).
 */
final class CustomerService
{
    public const CHANNELS = [
        'in_person' => 'حضوری',
        'online' => 'اینترنتی',
        'b2b' => 'سازمانی / عمده',
    ];

    public const TYPES = [
        'individual' => 'حقیقی',
        'organization' => 'سازمانی / حقوقی',
    ];

    private const GENERIC_DUPLICATE_MSG = 'مشتری با این شماره تماس یا کد ملی قبلاً در سیستم ثبت شده است.';

    public function __construct(
        private readonly CustomerRepository $customers,
        private readonly UserRepository $users,
        private readonly ShippingMethodRepository $shipping,
        private readonly AuthorizationService $authz,
        private readonly CustomerPolicy $policy,
        private readonly AuditLogger $audit,
        private readonly ?BotNotificationService $bots = null
    ) {
    }

    public static function channelLabel(string $channel): string
    {
        return self::CHANNELS[$channel] ?? $channel;
    }

    public static function typeLabel(string $type): string
    {
        return self::TYPES[$type] ?? $type;
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $filters
     * @return array{items:array<int, array<string, mixed>>, total:int, page:int, per_page:int, last_page:int}
     */
    public function list(array $actor, array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $scope = $this->authz->customerScope($actor);
        return $this->customers->paginate($filters, $scope, $page, $perPage);
    }

    /**
     * @param array<string, mixed> $actor
     * @return array<string, mixed>
     */
    public function findScopedOrFail(array $actor, int $id): array
    {
        $customer = $this->customers->findById($id, $this->authz->customerScope($actor));
        if ($customer === null) {
            throw new NotFoundException('مشتری مورد نظر یافت نشد.');
        }
        return $customer;
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(array $actor, array $data, ?Request $request = null): array
    {
        $this->authz->authorize($actor, 'customers.create');

        $clean = $this->validatePayload($data);
        $clean['assigned_to'] = $this->resolveAssignee($actor, $data['assigned_to'] ?? null, null);
        $clean['created_by'] = (int) $actor['id'];

        $this->assertNoDuplicate($actor, (string) $clean['phone_normalized'], $clean['national_id'], null);

        $id = $this->customers->create($clean);
        $created = $this->findScopedOrFail($actor, $id);

        $this->audit->log($actor, 'customer.created', 'customer', $id, null, [
            'full_name' => $created['full_name'],
            'company_name' => $created['company_name'],
            'customer_type' => $created['customer_type'],
            'channel' => $created['channel'],
            'assigned_to' => (int) $created['assigned_to'],
        ], $request);

        if ($this->bots !== null) {
            try {
                $chLabel = self::channelLabel((string) $created['channel']);
                $name = (string) $created['full_name'] . (!empty($created['company_name']) ? ' (' . $created['company_name'] . ')' : '');
                $msg = "👤 مشتری جدید ثبت شد:\nنام: {$name}\nکانال: {$chLabel}\nتلفن: {$created['phone']}\nثبت‌کننده: {$actor['full_name']}";
                $this->bots->enqueueForEnabled('customer.created', $msg);
            } catch (\Throwable) {
                // Never block customer creation when async notification enqueue fails
            }
        }

        return $created;
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function update(array $actor, int $id, array $data, ?Request $request = null): array
    {
        $existing = $this->findScopedOrFail($actor, $id);
        if (!$this->policy->canEdit($actor, $existing)) {
            throw new AuthorizationException('شما مجوز ویرایش این مشتری را ندارید.');
        }

        $clean = $this->validatePayload($data);
        // Never let sales_rep reassign ownership via update; transfers use dedicated transfer workflow
        if ($this->authz->can($actor, 'customers.transfer') && isset($data['assigned_to']) && (string) $data['assigned_to'] !== '') {
            $clean['assigned_to'] = $this->resolveAssignee($actor, $data['assigned_to'], (int) $existing['assigned_to']);
        }

        $this->assertNoDuplicate($actor, (string) $clean['phone_normalized'], $clean['national_id'], $id);

        $this->customers->update($id, $clean);
        $updated = $this->findScopedOrFail($actor, $id);

        $this->audit->log($actor, 'customer.updated', 'customer', $id, [
            'full_name' => $existing['full_name'],
            'phone_normalized' => $existing['phone_normalized'],
            'channel' => $existing['channel'],
            'assigned_to' => (int) $existing['assigned_to'],
        ], [
            'full_name' => $updated['full_name'],
            'phone_normalized' => $updated['phone_normalized'],
            'channel' => $updated['channel'],
            'assigned_to' => (int) $updated['assigned_to'],
        ], $request);

        return $updated;
    }

    /** @param array<string, mixed> $actor */
    public function softDelete(array $actor, int $id, ?Request $request = null): void
    {
        if (!$this->policy->canDelete($actor)) {
            throw new AuthorizationException('شما مجوز حذف مشتری را ندارید.');
        }
        $existing = $this->findScopedOrFail($actor, $id);
        $this->customers->softDelete($id);

        $this->audit->log($actor, 'customer.deleted', 'customer', $id, [
            'full_name' => $existing['full_name'],
            'phone_normalized' => $existing['phone_normalized'],
            'assigned_to' => (int) $existing['assigned_to'],
        ], ['soft_deleted' => true], $request);
    }

    /**
     * Privacy-safe duplicate check for live form autocomplete/indicator (ENH-03).
     * Never leaks ANY identifying field of another rep's customer to sales_rep.
     *
     * @param array<string, mixed> $actor
     * @return array<string, mixed>
     */
    public function checkDuplicate(array $actor, ?string $phone, ?string $nationalId, ?int $excludeId = null): array
    {
        $phoneNorm = trim((string) ($phone ?? '')) !== '' ? Digits::normalizePhone((string) $phone) : '';
        if (strlen($phoneNorm) < 7) {
            $phoneNorm = '';
        }
        $nidDigits = trim((string) ($nationalId ?? '')) !== '' ? Digits::onlyDigits((string) $nationalId) : '';
        if (strlen($nidDigits) < 10) {
            $nidDigits = '';
        }

        if ($phoneNorm === '' && $nidDigits === '') {
            return ['exists' => false];
        }

        $dup = $this->customers->findDuplicateByPhoneOrNationalId(
            $phoneNorm !== '' ? $phoneNorm : null,
            $nidDigits !== '' ? $nidDigits : null,
            $excludeId
        );
        if ($dup === null) {
            return ['exists' => false];
        }

        $isOwn = (int) $dup['assigned_to'] === (int) $actor['id'];
        $canViewAll = $this->authz->can($actor, 'customers.view_all');

        if (!$isOwn && !$canViewAll) {
            return ['exists' => true];
        }

        return [
            'exists' => true,
            'is_own' => $isOwn,
            'customer_id' => (int) $dup['id'],
            'full_name' => (string) $dup['full_name'],
            'assignee_name' => (string) ($dup['assignee_name'] ?? ''),
        ];
    }

    /** @param array<string, mixed> $actor */
    private function assertNoDuplicate(array $actor, string $phoneNormalized, ?string $nationalId, ?int $excludeId): void
    {
        $dup = $this->customers->findDuplicateByPhoneOrNationalId($phoneNormalized, $nationalId, $excludeId);
        if ($dup === null) {
            return;
        }

        $isOwn = (int) $dup['assigned_to'] === (int) $actor['id'];
        $canViewAll = $this->authz->can($actor, 'customers.view_all');

        if (!$isOwn && !$canViewAll) {
            // Strict privacy: do not disclose field-specific match details or owner/name/ID
            throw new ValidationException(['phone' => [self::GENERIC_DUPLICATE_MSG]]);
        }

        $field = ($nationalId !== null && $nationalId !== '' && $dup['national_id'] === $nationalId && $dup['phone_normalized'] !== $phoneNormalized)
            ? 'national_id'
            : 'phone';

        if ($isOwn) {
            throw new ValidationException([
                $field => ['این مشتری قبلاً با نام «' . $dup['full_name'] . '» برای شما ثبت شده است.'],
            ]);
        }

        throw new ValidationException([
            $field => ['مشتری تکراری با نام «' . $dup['full_name'] . '» قبلاً به کارشناس «' . ($dup['assignee_name'] ?? 'نامشخص') . '» منتسب است.'],
        ]);
    }

    /** @param array<string, mixed> $actor */
    private function resolveAssignee(array $actor, mixed $requested, ?int $fallback): int
    {
        if (!$this->authz->can($actor, 'customers.view_all')) {
            return $fallback ?? (int) $actor['id'];
        }

        $reqId = (int) $requested;
        if ($reqId <= 0) {
            return $fallback ?? (int) $actor['id'];
        }

        $user = $this->users->findById($reqId, false);
        if ($user === null || (int) $user['is_active'] !== 1) {
            throw new ValidationException(['assigned_to' => ['کارشناس مسئول انتخاب‌شده باید فعال و معتبر باشد.']]);
        }
        return $reqId;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function validatePayload(array $data): array
    {
        $type = trim((string) ($data['customer_type'] ?? 'individual'));
        $phoneRaw = Digits::toLatin(trim((string) ($data['phone'] ?? '')));
        $secPhoneRaw = Digits::toLatin(trim((string) ($data['secondary_phone'] ?? '')));
        $nidDigits = Digits::onlyDigits((string) ($data['national_id'] ?? ''));
        $postalDigits = Digits::onlyDigits((string) ($data['postal_code'] ?? ''));
        $birthJalali = trim((string) ($data['birth_date_jalali'] ?? ''));

        $input = [
            'customer_type' => $type,
            'full_name' => Digits::normalizePersianText(trim((string) ($data['full_name'] ?? ''))),
            'company_name' => Digits::normalizePersianText(trim((string) ($data['company_name'] ?? ''))),
            'channel' => trim((string) ($data['channel'] ?? 'in_person')),
            'phone' => $phoneRaw,
            'secondary_phone' => $secPhoneRaw,
            'national_id' => $nidDigits,
            'email' => strtolower(trim((string) ($data['email'] ?? ''))),
            'province' => Digits::normalizePersianText(trim((string) ($data['province'] ?? ''))),
            'city' => Digits::normalizePersianText(trim((string) ($data['city'] ?? ''))),
            'address' => Digits::normalizePersianText(trim((string) ($data['address'] ?? ''))),
            'postal_code' => $postalDigits,
            'notes_summary' => trim((string) ($data['notes_summary'] ?? '')),
        ];

        $rules = [
            'customer_type' => 'required|in:individual,organization',
            'full_name' => 'required|min:2|max:150',
            'company_name' => ($type === 'organization' ? 'required|min:2|' : '') . 'max:190',
            'channel' => 'required|in:in_person,online,b2b',
            'phone' => 'required|iran_phone|max:20',
            'secondary_phone' => 'iran_phone|max:20',
            'email' => 'email|max:150',
            'province' => 'max:80',
            'city' => 'max:80',
            'postal_code' => 'iran_postal_code',
            'notes_summary' => 'max:1000',
        ];
        if ($type === 'individual' && $nidDigits !== '') {
            $rules['national_id'] = 'iran_national_id';
        } elseif ($type === 'organization' && $nidDigits !== '') {
            $rules['national_id'] = 'min:10|max:11';
        }

        Validator::assert($input, $rules, [
            'customer_type' => 'نوع مشتری',
            'full_name' => 'نام و نام خانوادگی',
            'company_name' => 'نام شرکت / سازمان',
            'channel' => 'کانال فروش',
            'phone' => 'شماره تماس',
            'secondary_phone' => 'شماره تماس دوم',
            'national_id' => $type === 'organization' ? 'شناسه ملی' : 'کد ملی',
            'email' => 'ایمیل',
            'province' => 'استان',
            'city' => 'شهر',
            'postal_code' => 'کد پستی',
            'notes_summary' => 'توضیح کوتاه',
        ]);

        $birthGregorian = null;
        if ($birthJalali !== '') {
            $birthGregorian = Jalali::fromJalali($birthJalali);
            if ($birthGregorian === null) {
                throw new ValidationException(['birth_date_jalali' => ['تاریخ تولد شمسی معتبر نیست (مثال صحیح: ۱۳۷۰/۰۵/۱۲).']]);
            }
        }

        $shippingId = null;
        $rawShip = trim((string) ($data['default_shipping_method_id'] ?? ''));
        if ($rawShip !== '' && ctype_digit($rawShip)) {
            $sid = (int) $rawShip;
            if ($this->shipping->findById($sid, false) === null) {
                throw new ValidationException(['default_shipping_method_id' => ['روش ارسال پیش‌فرض معتبر نیست.']]);
            }
            $shippingId = $sid;
        }

        $phoneNormalized = Digits::normalizePhone($phoneRaw);
        $displayPhone = Digits::normalizeMobile($phoneRaw) ?? $phoneNormalized;

        return [
            'customer_type' => $input['customer_type'],
            'full_name' => $input['full_name'],
            'company_name' => $input['customer_type'] === 'organization' ? $input['company_name'] : ($input['company_name'] !== '' ? $input['company_name'] : null),
            'channel' => $input['channel'],
            'phone' => $displayPhone,
            'phone_normalized' => $phoneNormalized,
            'secondary_phone' => $secPhoneRaw !== '' ? (Digits::normalizeMobile($secPhoneRaw) ?? Digits::normalizePhone($secPhoneRaw)) : null,
            'national_id' => $nidDigits !== '' ? $nidDigits : null,
            'email' => $input['email'] !== '' ? $input['email'] : null,
            'birth_date' => $birthGregorian,
            'province' => $input['province'] !== '' ? $input['province'] : null,
            'city' => $input['city'] !== '' ? $input['city'] : null,
            'address' => $input['address'] !== '' ? $input['address'] : null,
            'postal_code' => $postalDigits !== '' ? $postalDigits : null,
            'default_shipping_method_id' => $shippingId,
            'notes_summary' => $input['notes_summary'] !== '' ? $input['notes_summary'] : null,
        ];
    }
}
