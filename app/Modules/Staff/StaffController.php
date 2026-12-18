<?php
declare(strict_types=1);

namespace App\Modules\Staff;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Rbac;
use App\Core\Session;
use App\Core\View;
use App\Support\Audit;
use App\Support\Clock;

final class StaffController
{
    private const ROLE_LABELS = ['super_admin' => 'مدیر ارشد', 'sales_manager' => 'مدیر فروش', 'sales_rep' => 'فروشنده / ویزیتور'];

    public function index(): void
    {
        Auth::requirePerm('staff.view');
        $staff = Database::all(
            'SELECT u.id, u.full_name, u.username, u.phone, u.is_active, u.last_login_at, r.name AS role, r.label_fa AS role_label,
                    (SELECT COUNT(*) FROM customers c WHERE c.assigned_to = u.id AND c.deleted_at IS NULL) AS customer_count
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.deleted_at IS NULL
             ORDER BY u.is_active DESC, u.id ASC'
        );
        View::render('staff/index', ['staff' => $staff]);
    }

    public function create(): void
    {
        $actor = Auth::requirePerm('staff.create');
        View::render('staff/form', [
            'staff' => null,
            'roles' => $this->creatableRoles($actor),
            'action' => 'store',
        ]);
    }

    public function store(): void
    {
        $actor = Auth::requirePerm('staff.create');
        Session::setOld(Request::all());
        $fullName = trim((string)Request::input('full_name', ''));
        $username = trim(\App\Support\PersianText::toEn((string)Request::input('username', '')));
        $phone = \App\Support\PersianText::normalizePhone((string)Request::input('phone', ''));
        $role = (string)Request::input('role', 'sales_rep');
        $password = (string)Request::input('password', '');

        if (mb_strlen($fullName) < 3 || !preg_match('/^[a-zA-Z][a-zA-Z0-9_\-]{2,79}$/', $username)) {
            Session::flash('error', 'نام و نام کاربری معتبر وارد کنید (نام کاربری با حرف انگلیسی شروع شود).');
            redirect('/staff/create');
        }
        $allowed = array_keys($this->creatableRoles($actor));
        if (!in_array($role, $allowed, true)) {
            Session::flash('error', 'اجازهٔ ایجاد این نقش را ندارید.');
            redirect('/staff/create');
        }
        if ($password !== '' && mb_strlen($password) < 8) {
            Session::flash('error', 'رمز عبور باید حداقل ۸ کاراکتر باشد.');
            redirect('/staff/create');
        }
        if (Database::val('SELECT id FROM users WHERE username = ?', [$username]) !== null) {
            Session::flash('error', 'این نام کاربری قبلاً ثبت شده است.');
            redirect('/staff/create');
        }
        $roleId = (int)Database::val('SELECT id FROM roles WHERE name = ?', [$role]);
        $mustChange = 0;
        if ($password === '') {
            $password = bin2hex(random_bytes(6)); // shown once to the manager
            $mustChange = 1;
        }
        Database::execute(
            'INSERT INTO users (full_name, username, phone, password_hash, role_id, must_change_password, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)',
            [$fullName, $username, $phone ?: null, password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]), $roleId, $mustChange, Clock::nowUtcString(), Clock::nowUtcString()]
        );
        Audit::log('staff.create', 'user', null, ['username' => $username, 'role' => $role]);
        Session::clearOld();
        Session::flash('success', $mustChange === 1
            ? "کارکن «{$fullName}» ایجاد شد. رمز عبور موقت: {$password} (در اولین ورود باید تغییر کند)"
            : "کارکن «{$fullName}» ایجاد شد.");
        redirect('/staff');
    }

    public function edit(string $id): void
    {
        $actor = Auth::requirePerm('staff.edit');
        $staff = $this->findStaff((int)$id);
        $this->guardEditable($actor, $staff);
        View::render('staff/form', ['staff' => $staff, 'roles' => $this->creatableRoles($actor), 'action' => 'update']);
    }

    public function update(string $id): void
    {
        $actor = Auth::requirePerm('staff.edit');
        $staff = $this->findStaff((int)$id);
        $this->guardEditable($actor, $staff);
        Session::setOld(Request::all());

        $fullName = trim((string)Request::input('full_name', ''));
        $phone = \App\Support\PersianText::normalizePhone((string)Request::input('phone', ''));
        $role = (string)Request::input('role', $staff['role']);
        $isActive = Request::input('is_active') ? 1 : 0;

        if (mb_strlen($fullName) < 3) {
            Session::flash('error', 'نام و نام خانوادگی معتبر وارد کنید.');
            redirect('/staff/' . $staff['id'] . '/edit');
        }
        $allowed = array_keys($this->creatableRoles($actor));
        $isSelf = (int)$staff['id'] === (int)$actor['id'];
        if ($isSelf) {
            $role = $staff['role']; // cannot change own role
            $isActive = 1;          // cannot deactivate self
        } elseif (!in_array($role, $allowed, true)) {
            Session::flash('error', 'اجازهٔ تعیین این نقش را ندارید.');
            redirect('/staff/' . $staff['id'] . '/edit');
        }
        // Deactivating a staff who owns customers requires the reassignment flow.
        if ($isActive === 0 && (int)$staff['is_active'] === 1 && $this->customerCount((int)$staff['id']) > 0) {
            Session::flash('error', 'این کاربر مشتری دارد؛ برای غیرفعال‌سازی از «غیرفعال‌سازی و تخصیص مجدد» استفاده کنید.');
            redirect('/staff/' . $staff['id'] . '/reassign');
        }
        $roleId = (int)Database::val('SELECT id FROM roles WHERE name = ?', [$role]);
        Database::execute(
            'UPDATE users SET full_name = ?, phone = ?, role_id = ?, is_active = ?, updated_at = ? WHERE id = ?',
            [$fullName, $phone ?: null, $roleId, $isActive, Clock::nowUtcString(), (int)$staff['id']]
        );
        Audit::log('staff.edit', 'user', (int)$staff['id'], ['role' => $role, 'is_active' => $isActive]);
        Session::clearOld();
        Session::flash('success', 'اطلاعات کارکن ذخیره شد.');
        redirect('/staff');
    }

    public function deactivate(string $id): void
    {
        $actor = Auth::requirePerm('staff.deactivate');
        $staff = $this->findStaff((int)$id);
        $isSelf = (int)$staff['id'] === (int)$actor['id'];
        if ($isSelf) {
            Session::flash('error', 'نمی‌توانید حساب خود را غیرفعال کنید.');
            redirect('/staff');
        }
        if ($this->customerCount((int)$staff['id']) > 0) {
            redirect('/staff/' . $staff['id'] . '/reassign');
        }
        Database::execute('UPDATE users SET is_active = 0, deleted_at = ?, updated_at = ? WHERE id = ?', [
            Clock::nowUtcString(),
            Clock::nowUtcString(),
            (int)$staff['id'],
        ]);
        Audit::log('staff.deactivate', 'user', (int)$staff['id'], []);
        Session::flash('success', "کارکن «{$staff['full_name']}» غیرفعال شد.");
        redirect('/staff');
    }

    public function activate(string $id): void
    {
        Auth::requirePerm('staff.deactivate');
        $staff = $this->findStaff((int)$id);
        Database::execute('UPDATE users SET is_active = 1, deleted_at = NULL, updated_at = ? WHERE id = ?', [
            Clock::nowUtcString(),
            (int)$staff['id'],
        ]);
        Audit::log('staff.activate', 'user', (int)$staff['id'], []);
        Session::flash('success', "کارکن «{$staff['full_name']}» فعال شد.");
        redirect('/staff');
    }

    public function reassignForm(string $id): void
    {
        $actor = Auth::requirePerm('staff.deactivate');
        $staff = $this->findStaff((int)$id);
        $isSelf = (int)$staff['id'] === (int)$actor['id'];
        if ($isSelf) {
            Session::flash('error', 'حساب خود را نمی‌توانید غیرفعال کنید.');
            redirect('/staff');
        }
        $customers = Database::all('SELECT id, full_name, phone, channel FROM customers WHERE assigned_to = ? AND deleted_at IS NULL ORDER BY full_name', [(int)$staff['id']]);
        $targets = Database::all(
            'SELECT u.id, u.full_name FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.is_active = 1 AND u.deleted_at IS NULL AND u.id <> ? AND r.name IN (\'sales_rep\',\'sales_manager\',\'super_admin\')
             ORDER BY u.full_name',
            [(int)$staff['id']]
        );
        View::render('staff/reassign', ['staff' => $staff, 'customers' => $customers, 'targets' => $targets]);
    }

    public function reassign(string $id): void
    {
        $actor = Auth::requirePerm('staff.deactivate');
        $staff = $this->findStaff((int)$id);
        $isSelf = (int)$staff['id'] === (int)$actor['id'];
        if ($isSelf) {
            Session::flash('error', 'حساب خود را نمی‌توانید غیرفعال کنید.');
            redirect('/staff');
        }
        $targetIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['targets'] ?? [])))));
        if ($targetIds === []) {
            Session::flash('error', 'حداقل یک فروشنده مقصد انتخاب کنید.');
            redirect('/staff/' . $staff['id'] . '/reassign');
        }
        $validTargets = Database::all(
            'SELECT id FROM users WHERE is_active = 1 AND deleted_at IS NULL AND id <> ? AND id IN (' . implode(',', array_fill(0, count($targetIds), '?')) . ')',
            array_merge([(int)$staff['id']], $targetIds)
        );
        if (count($validTargets) !== count($targetIds)) {
            Session::flash('error', 'فروشنده انتخاب‌شده نامعتبر یا غیرفعال است.');
            redirect('/staff/' . $staff['id'] . '/reassign');
        }
        Database::tx(static function () use ($staff, $targetIds): void {
            $customerIds = array_column(
                Database::all('SELECT id FROM customers WHERE assigned_to = ? AND deleted_at IS NULL ORDER BY id', [(int)$staff['id']]),
                'id'
            );
            // Round-robin distribution across the selected targets.
            foreach ($customerIds as $i => $customerId) {
                $target = $targetIds[$i % count($targetIds)];
                Database::execute('UPDATE customers SET assigned_to = ?, updated_at = ? WHERE id = ?', [
                    $target,
                    Clock::nowUtcString(),
                    (int)$customerId,
                ]);
            }
            Database::execute('UPDATE users SET is_active = 0, deleted_at = ?, updated_at = ? WHERE id = ?', [
                Clock::nowUtcString(),
                Clock::nowUtcString(),
                (int)$staff['id'],
            ]);
            // Historical invoice attribution is preserved on purpose (ADR-017).
            Audit::log('staff.reassign', 'user', (int)$staff['id'], [
                'customer_ids' => $customerIds,
                'targets' => $targetIds,
                'strategy' => count($targetIds) > 1 ? 'round_robin' : 'single',
            ]);
            Audit::log('staff.deactivate', 'user', (int)$staff['id'], ['reassigned' => count($customerIds)]);
        });
        Session::flash('success', "کارکن «{$staff['full_name']}» غیرفعال شد و مشتریان او تخصیص مجدد یافتند (فاکتورهای تاریخی دست‌نخورده ماندند).");
        redirect('/staff');
    }

    public function transferForm(): void
    {
        Auth::requirePerm('staff.transfer');
        $sources = Database::all(
            'SELECT u.id, u.full_name FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.deleted_at IS NULL AND r.name IN (\'sales_rep\',\'sales_manager\') ORDER BY u.full_name'
        );
        $sourceId = (int)Request::query('source_id', 0);
        $customers = $sourceId > 0
            ? Database::all('SELECT id, full_name, phone, channel FROM customers WHERE assigned_to = ? AND deleted_at IS NULL ORDER BY full_name', [$sourceId])
            : [];
        $targets = Database::all(
            'SELECT u.id, u.full_name FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.is_active = 1 AND u.deleted_at IS NULL AND r.name IN (\'sales_rep\',\'sales_manager\') ORDER BY u.full_name'
        );
        View::render('staff/transfer', ['sources' => $sources, 'customers' => $customers, 'targets' => $targets, 'sourceId' => $sourceId]);
    }

    public function transfer(): void
    {
        Auth::requirePerm('staff.transfer');
        $targetId = (int)Request::input('target_id', 0);
        $customerIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['customer_ids'] ?? [])))));
        if ($targetId <= 0 || $customerIds === []) {
            Session::flash('error', 'فروشنده مقصد و حداقل یک مشتری را انتخاب کنید.');
            redirect('/staff/transfer');
        }
        $target = Database::row(
            'SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.id = ? AND u.is_active = 1 AND u.deleted_at IS NULL AND r.name IN (\'sales_rep\',\'sales_manager\')',
            [$targetId]
        );
        if ($target === null) {
            Session::flash('error', 'فروشنده مقصد معتبر نیست.');
            redirect('/staff/transfer');
        }
        Database::tx(static function () use ($customerIds, $targetId): void {
            $marks = implode(',', array_fill(0, count($customerIds), '?'));
            Database::execute(
                "UPDATE customers SET assigned_to = ?, updated_at = ? WHERE id IN ({$marks}) AND deleted_at IS NULL",
                array_merge([$targetId, Clock::nowUtcString()], $customerIds)
            );
            Audit::log('staff.transfer', 'customer', null, ['customer_ids' => $customerIds, 'to' => $targetId]);
        });
        Session::flash('success', 'انتقال مشتریان با موفقیت انجام شد.');
        redirect('/staff/transfer');
    }

    /** @return array<string,string> role => label */
    private function creatableRoles(array $actor): array
    {
        $roles = ['sales_rep' => self::ROLE_LABELS['sales_rep'], 'sales_manager' => self::ROLE_LABELS['sales_manager']];
        if (($actor['role'] ?? '') === 'super_admin') {
            $roles['super_admin'] = self::ROLE_LABELS['super_admin'];
        }
        return $roles;
    }

    private function findStaff(int $id): array
    {
        $staff = Database::row(
            'SELECT u.*, r.name AS role, r.label_fa AS role_label FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND u.deleted_at IS NULL LIMIT 1',
            [$id]
        );
        if ($staff === null) {
            throw new \App\Core\HttpException(404, 'not_found');
        }
        return $staff;
    }

    private function guardEditable(array $actor, array $staff): void
    {
        if ($staff['role'] === 'super_admin' && ($actor['role'] ?? '') !== 'super_admin') {
            throw new \App\Core\HttpException(403, 'forbidden');
        }
    }

    private function customerCount(int $userId): int
    {
        return (int)Database::val('SELECT COUNT(*) FROM customers WHERE assigned_to = ? AND deleted_at IS NULL', [$userId]);
    }
}
