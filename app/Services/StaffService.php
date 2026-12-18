<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Digits;
use App\Core\Exceptions\AuthorizationException;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Request;
use App\Core\Validator;
use App\Policies\AuthorizationService;
use App\Policies\StaffPolicy;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;

/**
 * Staff management, single/bulk customer transfer, and atomic safe deletion (FR-08).
 */
final class StaffService
{
    public function __construct(
        private readonly Database $db,
        private readonly UserRepository $users,
        private readonly RoleRepository $roles,
        private readonly AuthorizationService $authz,
        private readonly StaffPolicy $policy,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{items:array<int, array<string, mixed>>, total:int, page:int, per_page:int, last_page:int}
     */
    public function list(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        return $this->users->paginateWithStats($filters, $page, $perPage);
    }

    /** @return array<string, mixed> */
    public function findOrFail(int $id): array
    {
        $user = $this->users->findById($id, false);
        if ($user === null) {
            throw new NotFoundException('کارمند مورد نظر یافت نشد.');
        }
        return $user;
    }

    /**
     * Return roles that the actor is permitted to assign.
     *
     * @param array<string, mixed> $actor
     * @return array<int, array<string, mixed>>
     */
    public function assignableRoles(array $actor): array
    {
        return array_values(array_filter(
            $this->roles->all(),
            fn(array $role): bool => $this->policy->canAssignRole($actor, $role)
        ));
    }

    public function ownedCustomerCount(int $staffId): int
    {
        return (int) $this->db->fetchColumn(
            'SELECT COUNT(*) FROM customers WHERE assigned_to = ? AND deleted_at IS NULL',
            [$staffId]
        );
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(array $actor, array $data, ?Request $request = null): array
    {
        $this->authz->authorize($actor, 'staff.manage');

        $clean = $this->validatePayload($data, isUpdate: false);
        $role = $this->roles->findById((int) $clean['role_id']);
        if ($role === null) {
            throw new ValidationException(['role_id' => ['نقش انتخاب‌شده معتبر نیست.']]);
        }
        if (!$this->policy->canAssignRole($actor, $role)) {
            throw new AuthorizationException('شما مجاز به ایجاد کاربر با این نقش نیستید.');
        }

        $this->assertUniqueCredentials($clean['username'], $clean['email'], null);

        $id = $this->users->create([
            'role_id' => (int) $role['id'],
            'full_name' => $clean['full_name'],
            'username' => $clean['username'],
            'email' => $clean['email'],
            'phone' => $clean['phone'],
            'password_hash' => password_hash((string) $clean['password'], PASSWORD_DEFAULT),
            'is_active' => $clean['is_active'],
        ]);

        $created = $this->findOrFail($id);
        $this->audit->log($actor, 'staff.created', 'user', $id, null, [
            'full_name' => $created['full_name'],
            'username' => $created['username'],
            'role_slug' => $created['role_slug'],
            'is_active' => (int) $created['is_active'],
        ], $request);

        return $created;
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function update(array $actor, int $id, array $data, ?Request $request = null): array
    {
        $this->authz->authorize($actor, 'staff.manage');
        $target = $this->findOrFail($id);

        if (!$this->policy->canManageTarget($actor, $target)) {
            throw new AuthorizationException('شما مجاز به ویرایش این کارمند نیستید.');
        }

        $clean = $this->validatePayload($data, isUpdate: true);
        $newRoleId = (int) $clean['role_id'];
        $roleChanged = $newRoleId !== (int) $target['role_id'];

        $newRole = $roleChanged ? $this->roles->findById($newRoleId) : [
            'id' => (int) $target['role_id'],
            'slug' => $target['role_slug'],
            'hierarchy_level' => (int) $target['hierarchy_level'],
        ];
        if ($newRole === null) {
            throw new ValidationException(['role_id' => ['نقش انتخاب‌شده معتبر نیست.']]);
        }
        if ($roleChanged && !$this->policy->canAssignRole($actor, $newRole)) {
            throw new AuthorizationException('شما مجاز به تخصیص این نقش نیستید.');
        }

        $isSelf = (int) $actor['id'] === $id;
        $wasSuperAdmin = $target['role_slug'] === 'super_admin' && (int) $target['is_active'] === 1;
        $remainsSuperAdmin = $newRole['slug'] === 'super_admin' && $clean['is_active'] === 1;

        if ($isSelf && $clean['is_active'] === 0) {
            throw new ConflictException('امکان غیرفعال‌سازی حساب کاربری خودتان وجود ندارد.');
        }
        if ($isSelf && $roleChanged && $newRole['slug'] !== $target['role_slug']) {
            throw new ConflictException('امکان تغییر نقش حساب کاربری خودتان وجود ندارد.');
        }
        if ($wasSuperAdmin && !$remainsSuperAdmin && $this->users->countActiveByRoleSlug('super_admin') <= 1) {
            throw new ConflictException('حداقل یک مدیرکل فعال باید در سیستم باقی بماند.');
        }

        $deactivating = (int) $target['is_active'] === 1 && $clean['is_active'] === 0;
        if ($deactivating && $this->ownedCustomerCount($id) > 0) {
            throw new ConflictException('این کارمند هنوز مشتری فعال دارد. ابتدا مشتریان او را به کارمند دیگری منتقل کنید.');
        }

        $this->assertUniqueCredentials($clean['username'], $clean['email'], $id);

        $updateData = [
            'role_id' => (int) $newRole['id'],
            'full_name' => $clean['full_name'],
            'username' => $clean['username'],
            'email' => $clean['email'],
            'phone' => $clean['phone'],
            'is_active' => $clean['is_active'],
        ];
        if ($clean['password'] !== '') {
            $updateData['password_hash'] = password_hash((string) $clean['password'], PASSWORD_DEFAULT);
        }

        $this->users->update($id, $updateData);
        $updated = $this->findOrFail($id);

        $this->audit->log($actor, 'staff.updated', 'user', $id, [
            'full_name' => $target['full_name'],
            'username' => $target['username'],
            'role_slug' => $target['role_slug'],
            'is_active' => (int) $target['is_active'],
        ], [
            'full_name' => $updated['full_name'],
            'username' => $updated['username'],
            'role_slug' => $updated['role_slug'],
            'is_active' => (int) $updated['is_active'],
            'password_reset' => $clean['password'] !== '',
        ], $request);

        return $updated;
    }

    /**
     * Toggle active status; deactivating a rep who still owns customers requires a reassignment plan.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $reassignmentPlan
     * @return array<string, mixed>
     */
    public function toggleActive(
        array $actor,
        int $id,
        bool $active,
        array $reassignmentPlan = [],
        ?Request $request = null
    ): array {
        $this->authz->authorize($actor, 'staff.manage');
        $target = $this->findOrFail($id);

        if ((int) $actor['id'] === $id) {
            throw new ConflictException('امکان غیرفعال‌سازی حساب کاربری خودتان وجود ندارد.');
        }
        if (!$this->policy->canManageTarget($actor, $target)) {
            throw new AuthorizationException('شما مجاز به تغییر وضعیت این کارمند نیستید.');
        }

        if (!$active && $target['role_slug'] === 'super_admin' && (int) $target['is_active'] === 1) {
            if ($this->users->countActiveByRoleSlug('super_admin') <= 1) {
                throw new ConflictException('امکان غیرفعال‌سازی آخرین مدیرکل فعال وجود ندارد.');
            }
        }

        $summary = null;
        if (!$active) {
            $this->db->writeTransaction(function () use ($id, $reassignmentPlan, &$summary): void {
                $ownedIds = $this->fetchOwnedCustomerIdsLocked($id);
                if ($ownedIds !== []) {
                    if ($reassignmentPlan === []) {
                        throw new ConflictException('این کارمند دارای مشتری است. برای غیرفعال‌سازی، ابتدا مشتریان او را منتقل کنید.');
                    }
                    $summary = $this->executeReassignmentLocked($id, $ownedIds, $reassignmentPlan);
                }
                $this->users->setActive($id, false);
            });
        } else {
            $this->users->setActive($id, true);
        }

        $updated = $this->findOrFail($id);
        $this->audit->log($actor, $active ? 'staff.activated' : 'staff.deactivated', 'user', $id, [
            'is_active' => (int) $target['is_active'],
        ], [
            'is_active' => (int) $updated['is_active'],
            'reassignment' => $summary,
        ], $request);

        return $updated;
    }

    /**
     * Transfer one or more customers to an active target salesperson.
     * NEVER modifies historical invoices.salesperson_id.
     *
     * @param array<string, mixed> $actor
     * @param array<int, int|string> $customerIds
     * @return array{count:int, to_user_id:int, from_map:array<int, int>}
     */
    public function transferCustomers(
        array $actor,
        array $customerIds,
        int $targetUserId,
        ?string $reason = null,
        ?Request $request = null
    ): array {
        $this->authz->authorize($actor, 'customers.transfer');

        $ids = array_values(array_unique(array_filter(
            array_map(static fn($v): int => (int) $v, $customerIds),
            static fn(int $v): bool => $v > 0
        )));
        sort($ids);

        if ($ids === []) {
            throw new ValidationException(['customer_ids' => ['حداقل یک مشتری را برای انتقال انتخاب کنید.']]);
        }

        $targetUser = $this->users->findById($targetUserId, false);
        if ($targetUser === null || (int) $targetUser['is_active'] !== 1) {
            throw new ValidationException(['target_user_id' => ['کارشناس مقصد باید فعال و معتبر باشد.']]);
        }

        $fromMap = [];
        $now = gmdate('Y-m-d H:i:s');

        $this->db->writeTransaction(function () use ($ids, $targetUserId, $now, &$fromMap): void {
            $placeholders = implode(', ', array_fill(0, count($ids), '?'));
            $lock = $this->db->isMysql() ? ' FOR UPDATE' : '';
            $rows = $this->db->fetchAll(
                "SELECT id, assigned_to FROM customers WHERE id IN ({$placeholders}) AND deleted_at IS NULL ORDER BY id ASC{$lock}",
                $ids
            );

            if (count($rows) !== count($ids)) {
                throw new NotFoundException('یک یا چند مشتری انتخاب‌شده یافت نشد یا حذف شده است.');
            }

            foreach ($rows as $row) {
                $fromMap[(int) $row['id']] = (int) $row['assigned_to'];
            }

            $params = array_merge([$targetUserId, $now], $ids);
            $this->db->execute(
                "UPDATE customers SET assigned_to = ?, updated_at = ? WHERE id IN ({$placeholders}) AND deleted_at IS NULL",
                $params
            );
        });

        $cleanReason = trim((string) $reason);
        $this->audit->log($actor, 'customers.transferred', 'customer', $ids[0], null, [
            'customer_ids' => $ids,
            'from_map' => $fromMap,
            'to_user_id' => $targetUserId,
            'count' => count($ids),
            'reason' => $cleanReason !== '' ? $cleanReason : null,
        ], $request);

        return [
            'count' => count($ids),
            'to_user_id' => $targetUserId,
            'from_map' => $fromMap,
        ];
    }

    /**
     * Atomically reassign all owned customers (single target or split across multiple targets)
     * and soft-delete the staff member. Preserves invoices.salesperson_id completely.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $reassignmentPlan
     * @return array{deleted_id:int, transferred_count:int, by_target:array<int, int>}
     */
    public function deleteWithReassignment(
        array $actor,
        int $staffId,
        array $reassignmentPlan = [],
        ?Request $request = null
    ): array {
        $this->authz->authorize($actor, 'staff.delete');
        $target = $this->findOrFail($staffId);

        if ((int) $actor['id'] === $staffId) {
            throw new ConflictException('امکان حذف حساب کاربری خودتان وجود ندارد.');
        }
        if (!$this->policy->canDelete($actor, $target)) {
            throw new AuthorizationException('تنها مدیرکل مجاز به حذف کارمندان است.');
        }
        if ($target['role_slug'] === 'super_admin' && (int) $target['is_active'] === 1) {
            if ($this->users->countActiveByRoleSlug('super_admin') <= 1) {
                throw new ConflictException('امکان حذف آخرین مدیرکل فعال وجود ندارد.');
            }
        }

        $summary = ['transferred_count' => 0, 'by_target' => []];

        $this->db->writeTransaction(function () use ($staffId, $reassignmentPlan, &$summary): void {
            $ownedIds = $this->fetchOwnedCustomerIdsLocked($staffId);
            if ($ownedIds !== []) {
                if ($reassignmentPlan === []) {
                    throw new ConflictException('امکان حذف کارمند دارای مشتری وجود ندارد؛ ابتدا مشتریان را منتقل کنید.');
                }
                $summary = $this->executeReassignmentLocked($staffId, $ownedIds, $reassignmentPlan);
            }

            $remaining = $this->ownedCustomerCount($staffId);
            if ($remaining !== 0) {
                throw new ConflictException('هنوز مشتریانی به این کارمند منتسب هستند. عملیات حذف متوقف شد.');
            }

            $this->users->softDelete($staffId);
        });

        $this->audit->log($actor, 'staff.deleted', 'user', $staffId, [
            'full_name' => $target['full_name'],
            'username' => $target['username'],
            'role_slug' => $target['role_slug'],
        ], [
            'soft_deleted' => true,
            'reassignment' => $summary,
        ], $request);

        return [
            'deleted_id' => $staffId,
            'transferred_count' => $summary['transferred_count'],
            'by_target' => $summary['by_target'],
        ];
    }

    /**
     * Pure validation + deterministic assignment resolver for split/all plans (unit-testable).
     *
     * @param int[] $ownedCustomerIds Sorted ascending
     * @param array<string, mixed> $plan
     * @param callable(int):bool $isValidTarget Checks active, non-deleted, and != $staffId
     * @return array<int, int[]> Map of target_user_id => customer_ids[]
     */
    public static function resolveReassignmentPlan(
        int $staffId,
        array $ownedCustomerIds,
        array $plan,
        callable $isValidTarget
    ): array {
        sort($ownedCustomerIds);
        $total = count($ownedCustomerIds);
        if ($total === 0) {
            return [];
        }

        $mode = (string) ($plan['mode'] ?? '');
        if ($mode === 'all') {
            $targetId = (int) ($plan['target_user_id'] ?? 0);
            if ($targetId <= 0 || $targetId === $staffId || !$isValidTarget($targetId)) {
                throw new ValidationException(['target_user_id' => ['کارشناس مقصد برای انتقال همه مشتریان معتبر و فعال نیست.']]);
            }
            return [$targetId => $ownedCustomerIds];
        }

        if ($mode !== 'split') {
            throw new ConflictException('امکان حذف کارمند دارای مشتری وجود ندارد؛ روش انتقال مشتریان را مشخص کنید.');
        }

        // Mode 2a: explicit customer_id => target_user_id mapping
        if (isset($plan['map']) && is_array($plan['map'])) {
            $grouped = [];
            $checked = [];
            foreach ($ownedCustomerIds as $cid) {
                $tid = (int) ($plan['map'][$cid] ?? 0);
                if ($tid <= 0 || $tid === $staffId) {
                    throw new ValidationException(['reassignment' => ['برای تمام مشتریان باید کارشناس مقصد معتبر و غیر از کارمند فعلی انتخاب شود.']]);
                }
                if (!isset($checked[$tid])) {
                    if (!$isValidTarget($tid)) {
                        throw new ValidationException(['reassignment' => ['یکی از کارشناسان مقصد انتخاب‌شده فعال یا معتبر نیست.']]);
                    }
                    $checked[$tid] = true;
                }
                $grouped[$tid][] = $cid;
            }
            return $grouped;
        }

        // Mode 2b: deterministic count-based distribution (ordered by customers.id ASC)
        $allocations = $plan['allocations'] ?? null;
        if (!is_array($allocations) || $allocations === []) {
            throw new ValidationException(['allocations' => ['لطفاً سهم هر کارشناس مقصد را مشخص کنید.']]);
        }

        $sum = 0;
        $normalized = [];
        foreach ($allocations as $row) {
            $uid = (int) ($row['user_id'] ?? 0);
            $cnt = (int) ($row['count'] ?? 0);
            if ($cnt < 0) {
                throw new ValidationException(['allocations' => ['تعداد مشتریان تخصیص‌یافته نمی‌تواند منفی باشد.']]);
            }
            if ($cnt === 0) {
                continue;
            }
            if ($uid <= 0 || $uid === $staffId || !$isValidTarget($uid)) {
                throw new ValidationException(['allocations' => ['یکی از کارشناسان مقصد انتخاب‌شده فعال یا معتبر نیست.']]);
            }
            $normalized[$uid] = ($normalized[$uid] ?? 0) + $cnt;
            $sum += $cnt;
        }

        if ($sum !== $total) {
            throw new ValidationException([
                'allocations' => ['مجموع تعداد تقسیم‌شده باید دقیقاً برابر با ' . Digits::toPersian($total) . ' مشتری باشد.'],
            ]);
        }

        $grouped = [];
        $cursor = 0;
        foreach ($normalized as $uid => $cnt) {
            $grouped[$uid] = array_slice($ownedCustomerIds, $cursor, $cnt);
            $cursor += $cnt;
        }

        return $grouped;
    }

    /** @return int[] */
    private function fetchOwnedCustomerIdsLocked(int $staffId): array
    {
        $lock = $this->db->isMysql() ? ' FOR UPDATE' : '';
        $rows = $this->db->fetchAll(
            "SELECT id FROM customers WHERE assigned_to = ? AND deleted_at IS NULL ORDER BY id ASC{$lock}",
            [$staffId]
        );
        return array_map(static fn(array $r): int => (int) $r['id'], $rows);
    }

    /**
     * @param int[] $ownedIds
     * @param array<string, mixed> $plan
     * @return array{transferred_count:int, by_target:array<int, int>}
     */
    private function executeReassignmentLocked(int $staffId, array $ownedIds, array $plan): array
    {
        $grouped = self::resolveReassignmentPlan(
            $staffId,
            $ownedIds,
            $plan,
            function (int $uid) use ($staffId): bool {
                if ($uid === $staffId) {
                    return false;
                }
                $u = $this->users->findById($uid, false);
                return $u !== null && (int) $u['is_active'] === 1;
            }
        );

        $now = gmdate('Y-m-d H:i:s');
        $byTarget = [];
        $total = 0;

        foreach ($grouped as $targetUid => $cids) {
            $placeholders = implode(', ', array_fill(0, count($cids), '?'));
            $params = array_merge([$targetUid, $now, $staffId], $cids);
            $this->db->execute(
                "UPDATE customers SET assigned_to = ?, updated_at = ?
                 WHERE assigned_to = ? AND id IN ({$placeholders}) AND deleted_at IS NULL",
                $params
            );
            $byTarget[$targetUid] = count($cids);
            $total += count($cids);
        }

        return ['transferred_count' => $total, 'by_target' => $byTarget];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function validatePayload(array $data, bool $isUpdate): array
    {
        $input = [
            'full_name' => trim((string) ($data['full_name'] ?? '')),
            'username' => strtolower(trim((string) ($data['username'] ?? ''))),
            'email' => strtolower(trim((string) ($data['email'] ?? ''))),
            'phone' => Digits::toLatin(trim((string) ($data['phone'] ?? ''))),
            'role_id' => (string) ($data['role_id'] ?? ''),
            'password' => (string) ($data['password'] ?? ''),
            'password_confirmation' => (string) ($data['password_confirmation'] ?? ''),
        ];

        $rules = [
            'full_name' => 'required|min:2|max:120',
            'username' => 'required|min:3|max:50|alpha_dash',
            'email' => 'email|max:150',
            'phone' => 'iran_mobile',
            'role_id' => 'required|integer',
        ];
        if (!$isUpdate || $input['password'] !== '') {
            $rules['password'] = 'required|min:8|max:128|confirmed';
        }

        Validator::assert($input, $rules, [
            'full_name' => 'نام و نام خانوادگی',
            'username' => 'نام کاربری',
            'email' => 'ایمیل',
            'phone' => 'شماره موبایل',
            'role_id' => 'نقش',
            'password' => 'رمز عبور',
        ]);

        return [
            'full_name' => $input['full_name'],
            'username' => $input['username'],
            'email' => $input['email'] !== '' ? $input['email'] : null,
            'phone' => $input['phone'] !== '' ? $input['phone'] : null,
            'role_id' => (int) $input['role_id'],
            'password' => $input['password'],
            'is_active' => isset($data['is_active']) ? ((int) ((string) $data['is_active'] !== '0' && $data['is_active'] !== false)) : 1,
        ];
    }

    private function assertUniqueCredentials(string $username, ?string $email, ?int $excludeId): void
    {
        $errors = [];
        if ($this->users->usernameExists($username, $excludeId)) {
            $errors['username'][] = 'این نام کاربری قبلاً ثبت شده است.';
        }
        if ($email !== null && $this->users->emailExists($email, $excludeId)) {
            $errors['email'][] = 'این ایمیل قبلاً ثبت شده است.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }
}
