<?php
declare(strict_types=1);

namespace App\Modules\Customers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Core\Scope;
use App\Core\View;
use App\Support\Audit;
use App\Support\Clock;
use App\Support\Jalali;
use App\Support\PersianText;

final class CustomerController
{
    public const CHANNEL_LABELS = ['in_person' => 'فروشگاه حضوری', 'online' => 'فروش اینترنتی', 'b2b' => 'سازمانی / عمده'];
    private const INTERACTION_LABELS = ['call' => 'تماس', 'meeting' => 'ملاقات', 'note' => 'یادداشت', 'follow_up' => 'پیگیری'];

    public function index(): void
    {
        $user = Auth::requireLogin();
        if (!$this->canViewAny()) {
            throw new \App\Core\HttpException(403, 'forbidden');
        }
        $q = trim(PersianText::toEn((string)Request::query('q', '')));
        $channel = (string)Request::query('channel', '');
        $city = trim((string)Request::query('city', ''));
        $dateFrom = trim(PersianText::toEn((string)Request::query('date_from', '')));
        $dateTo = trim(PersianText::toEn((string)Request::query('date_to', '')));
        $page = max(1, (int)Request::query('page', 1));
        $per = 20;

        [$scopeSql, $params] = Scope::customer();
        $where = "deleted_at IS NULL AND ({$scopeSql})";
        if ($q !== '') {
            $where .= ' AND (full_name LIKE ? OR phone LIKE ? OR phone2 LIKE ? OR national_id LIKE ?)';
            $like = '%' . $q . '%';
            $params = array_merge($params, [$like, $like, $like, $like]);
        }
        if ($channel !== '' && isset(self::CHANNEL_LABELS[$channel])) {
            $where .= ' AND channel = ?';
            $params[] = $channel;
        }
        if ($city !== '') {
            $where .= ' AND city = ?';
            $params[] = $city;
        }
        [$fromUtc, $toUtc] = $this->jalaliRangeToUtc($dateFrom, $dateTo);
        if ($fromUtc !== null) {
            $where .= ' AND created_at >= ?';
            $params[] = $fromUtc;
        }
        if ($toUtc !== null) {
            $where .= ' AND created_at < ?';
            $params[] = $toUtc;
        }

        $total = (int)Database::val("SELECT COUNT(*) FROM customers WHERE {$where}", $params);
        $customers = Database::all(
            "SELECT c.*, u.full_name AS assigned_name FROM customers c LEFT JOIN users u ON u.id = c.assigned_to
             WHERE {$where} ORDER BY c.id DESC LIMIT {$per} OFFSET " . (($page - 1) * $per),
            $params
        );
        $cities = array_column(Database::all('SELECT DISTINCT city FROM customers WHERE city IS NOT NULL AND city <> \'\' ORDER BY city'), 'city');
        View::render('customers/index', [
            'customers' => $customers,
            'cities' => $cities,
            'q' => $q,
            'channel' => $channel,
            'city' => $city,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'page' => $page,
            'pages' => (int)max(1, ceil($total / $per)),
            'total' => $total,
            'channelLabels' => self::CHANNEL_LABELS,
        ]);
    }

    public function create(): void
    {
        Auth::requireLogin();
        View::render('customers/form', [
            'customer' => null,
            'channelLabels' => self::CHANNEL_LABELS,
            'assignable' => $this->assignableUsers(),
        ]);
    }

    public function quickAdd(): void
    {
        $user = Auth::requireLogin();
        $name = trim((string)Request::input('full_name', ''));
        $phone = PersianText::normalizePhone((string)Request::input('phone', ''));
        $channel = (string)Request::input('channel', 'in_person');
        if (!PersianText::isValidIrPhone($phone)) {
            Session::flash('error', 'شماره موبایل معتبر وارد کنید.');
            redirect('/sales/invoices/new');
        }
        $dup = $this->findDuplicate($phone, null);
        if ($dup !== null && !$this->canOverrideDuplicate()) {
            Session::flash('error', 'این موبایل قبلاً در سیستم ثبت شده است.');
            redirect('/sales/invoices/new');
        }
        if (!isset(self::CHANNEL_LABELS[$channel])) {
            $channel = 'in_person';
        }
        $id = Database::insert(
            'INSERT INTO customers (type, full_name, phone, channel, assigned_to, created_by, created_at, updated_at)
             VALUES (\'individual\', ?, ?, ?, ?, ?, ?, ?)',
            [$name !== '' ? $name : 'مشتری ' . $phone, $phone, $channel, (int)$user['id'], (int)$user['id'], Clock::nowUtcString(), Clock::nowUtcString()]
        );
        Audit::log('customer.create', 'customer', $id, ['via' => 'invoice_quick_add']);
        Session::flash('success', 'مشتری جدید ثبت و برای فاکتور انتخاب شد.');
        redirect('/sales/invoices/new?customer_id=' . $id);
    }

    public function store(): void
    {
        $user = Auth::requireLogin();
        Session::setOld(Request::all());
        $data = $this->validatedInput($user);
        if (is_string($data)) {
            Session::flash('error', $data);
            redirect('/customers/create');
        }
        // ENH-03 — privacy-safe duplicate detection (no cross-owner details leaked)
        $duplicate = $this->findDuplicate($data['phone'], $data['national_id']);
        if ($duplicate !== null) {
            $override = Request::input('duplicate_override') ? true : false;
            if (!$override || !$this->canOverrideDuplicate()) {
                Session::flash('error', 'این موبایل یا کد ملی قبلاً توسط شخص دیگری در سیستم ثبت شده است. برای ثبت به هر حال، «ثبت با آگاهی از تشابه» را تأیید کنید (فقط مدیر فروش و مدیر ارشد).');
                redirect('/customers/create');
            }
            Audit::log('customer.duplicate_override', 'customer', null, ['match_id_hash' => hash('sha256', (string)$duplicate['id'])]);
        }
        $id = Database::insert(
            'INSERT INTO customers (type, full_name, national_id, phone, phone2, city, address, channel, birth_date, assigned_to, created_by, shipping_pref, notes, created_at, updated_at)
             VALUES (\'individual\', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $data['full_name'],
                $data['national_id'] ?: null,
                $data['phone'],
                $data['phone2'] ?: null,
                $data['city'] ?: null,
                $data['address'] ?: null,
                $data['channel'],
                $data['birth_date'] ?: null,
                $data['assigned_to'],
                (int)$user['id'],
                $data['shipping_pref'] ?: null,
                $data['notes'] ?: null,
                Clock::nowUtcString(),
                Clock::nowUtcString(),
            ]
        );
        Audit::log('customer.create', 'customer', $id, ['channel' => $data['channel']]);
        Session::clearOld();
        Session::flash('success', 'مشتری با موفقیت ثبت شد.');
        redirect('/customers/' . $id);
    }

    public function show(string $id): void
    {
        Auth::requireLogin();
        $customer = $this->findScoped((int)$id);
        $customerId = (int)$customer['id'];
        $invoiceCount = (int)Database::val("SELECT COUNT(*) FROM invoices WHERE customer_id = ? AND status = 'active'", [$customerId]);
        $ltv = (int)Database::val("SELECT COALESCE(SUM(grand_total),0) FROM invoices WHERE customer_id = ? AND status = 'active'", [$customerId]);
        $lastPurchase = Database::val("SELECT MAX(created_at) FROM invoices WHERE customer_id = ? AND status = 'active'", [$customerId]);
        $invoices = Database::all(
            "SELECT id, number, grand_total, payment_status, created_at, status FROM invoices
             WHERE customer_id = ? ORDER BY id DESC LIMIT 20",
            [$customerId]
        );
        $interactions = Database::all(
            'SELECT ci.*, u.full_name AS user_name FROM customer_interactions ci LEFT JOIN users u ON u.id = ci.user_id
             WHERE ci.customer_id = ? ORDER BY ci.id DESC LIMIT 30',
            [$customerId]
        );
        $assigned = $customer['assigned_to'] ? Database::row('SELECT id, full_name FROM users WHERE id = ?', [(int)$customer['assigned_to']]) : null;
        View::render('customers/show', [
            'customer' => $customer,
            'invoiceCount' => $invoiceCount,
            'ltv' => $ltv,
            'lastPurchase' => $lastPurchase,
            'invoices' => $invoices,
            'interactions' => $interactions,
            'assigned' => $assigned,
            'birthInfo' => Jalali::birthInfo($customer['birth_date']),
            'membership' => Jalali::membershipDuration($customer['created_at']),
            'channelLabels' => self::CHANNEL_LABELS,
            'interactionLabels' => self::INTERACTION_LABELS,
        ]);
    }

    public function edit(string $id): void
    {
        $user = Auth::requireLogin();
        $customer = $this->findScoped((int)$id);
        $this->guardEditable($user, $customer);
        View::render('customers/form', [
            'customer' => $customer,
            'channelLabels' => self::CHANNEL_LABELS,
            'assignable' => $this->assignableUsers(),
        ]);
    }

    public function update(string $id): void
    {
        $user = Auth::requireLogin();
        $customer = $this->findScoped((int)$id);
        $this->guardEditable($user, $customer);
        Session::setOld(Request::all());
        $data = $this->validatedInput($user, (int)$customer['id']);
        if (is_string($data)) {
            Session::flash('error', $data);
            redirect('/customers/' . $customer['id'] . '/edit');
        }
        Database::execute(
            'UPDATE customers SET full_name = ?, national_id = ?, phone = ?, phone2 = ?, city = ?, address = ?, channel = ?,
                birth_date = ?, assigned_to = ?, shipping_pref = ?, notes = ?, updated_at = ?
             WHERE id = ?',
            [
                $data['full_name'],
                $data['national_id'] ?: null,
                $data['phone'],
                $data['phone2'] ?: null,
                $data['city'] ?: null,
                $data['address'] ?: null,
                $data['channel'],
                $data['birth_date'] ?: null,
                $data['assigned_to'],
                $data['shipping_pref'] ?: null,
                $data['notes'] ?: null,
                Clock::nowUtcString(),
                (int)$customer['id'],
            ]
        );
        Audit::log('customer.edit', 'customer', (int)$customer['id'], []);
        Session::clearOld();
        Session::flash('success', 'اطلاعات مشتری ذخیره شد.');
        redirect('/customers/' . $customer['id']);
    }

    public function delete(string $id): void
    {
        Auth::requirePerm('customers.delete');
        $customer = $this->findScoped((int)$id);
        Database::execute('UPDATE customers SET deleted_at = ?, updated_at = ? WHERE id = ?', [
            Clock::nowUtcString(),
            Clock::nowUtcString(),
            (int)$customer['id'],
        ]);
        Audit::log('customer.delete', 'customer', (int)$customer['id'], []);
        Session::flash('success', 'مشتری حذف شد (soft delete).');
        redirect('/customers');
    }

    public function addInteraction(string $id): void
    {
        $user = Auth::requireLogin();
        $customer = $this->findScoped((int)$id);
        $type = (string)Request::input('type', 'note');
        $body = trim((string)Request::input('body', ''));
        $dueAt = trim(PersianText::toEn((string)Request::input('due_at', '')));
        if (!isset(self::INTERACTION_LABELS[$type])) {
            $type = 'note';
        }
        if ($body === '') {
            Session::flash('error', 'متن تعامل را بنویسید.');
            redirect('/customers/' . $customer['id']);
        }
        $dueUtc = null;
        if ($dueAt !== '') {
            try {
                $dt = new \DateTimeImmutable(str_replace('T', ' ', $dueAt), new \DateTimeZone('Asia/Tehran'));
                $dueUtc = $dt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            } catch (\Throwable) {
                $dueUtc = null;
            }
        }
        Database::execute(
            'INSERT INTO customer_interactions (customer_id, user_id, type, body, due_at, created_at) VALUES (?, ?, ?, ?, ?, ?)',
            [(int)$customer['id'], (int)$user['id'], $type, $body, $dueUtc, Clock::nowUtcString()]
        );
        Session::flash('success', 'تعامل ثبت شد.');
        redirect('/customers/' . $customer['id']);
    }

    public function completeInteraction(string $id): void
    {
        Auth::requireLogin();
        $interaction = Database::row(
            'SELECT ci.* FROM customer_interactions ci
             JOIN customers c ON c.id = ci.customer_id
             WHERE ci.id = ? AND c.deleted_at IS NULL',
            [(int)$id]
        );
        if ($interaction === null) {
            throw new \App\Core\HttpException(404, 'not_found');
        }
        // Scope check: rep can only touch interactions of their own customers.
        if (Scope::isRestricted()) {
            $own = (int)Database::val('SELECT assigned_to FROM customers WHERE id = ?', [(int)$interaction['customer_id']]);
            if ($own !== (int)Auth::id()) {
                throw new \App\Core\HttpException(404, 'not_found');
            }
        }
        Database::execute('UPDATE customer_interactions SET done_at = ? WHERE id = ?', [Clock::nowUtcString(), (int)$id]);
        Session::flash('success', 'پیگیری انجام شد.');
        redirect('/customers/' . $interaction['customer_id']);
    }

    // ---- helpers ----------------------------------------------------------

    private function canViewAny(): bool
    {
        return \App\Core\Rbac::can('customers.view_own') || \App\Core\Rbac::can('customers.view_team') || \App\Core\Rbac::can('customers.view_all');
    }

    private function canOverrideDuplicate(): bool
    {
        $role = Auth::user()['role'] ?? '';
        return in_array($role, ['super_admin', 'sales_manager'], true);
    }

    private function guardEditable(array $user, array $customer): void
    {
        $role = $user['role'] ?? '';
        if ($role === 'super_admin' || $role === 'sales_manager') {
            return;
        }
        if (\App\Core\Rbac::can('customers.edit_all')) {
            return;
        }
        if ((int)$customer['assigned_to'] !== (int)$user['id']) {
            throw new \App\Core\HttpException(404, 'not_found');
        }
    }

    /** @return array<int,array{id:int, full_name:string}> */
    private function assignableUsers(): array
    {
        $user = Auth::user();
        $role = $user['role'] ?? '';
        if ($role === 'sales_rep') {
            return [];
        }
        return Database::all(
            'SELECT u.id, u.full_name FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.is_active = 1 AND u.deleted_at IS NULL AND r.name IN (\'sales_rep\',\'sales_manager\')
             ORDER BY u.full_name'
        );
    }

    private function findScoped(int $id): array
    {
        [$scopeSql, $params] = Scope::customer();
        $customer = Database::row("SELECT * FROM customers c WHERE c.id = ? AND c.deleted_at IS NULL AND ({$scopeSql})", array_merge([$id], $params));
        if ($customer === null) {
            throw new \App\Core\HttpException(404, 'not_found');
        }
        return $customer;
    }

    private function findDuplicate(string $phone, ?string $nationalId): ?array
    {
        $phone = PersianText::normalizePhone($phone);
        if ($nationalId) {
            $found = Database::row('SELECT id FROM customers WHERE phone = ? OR national_id = ? LIMIT 1', [$phone, $nationalId]);
        } else {
            $found = Database::row('SELECT id FROM customers WHERE phone = ? LIMIT 1', [$phone]);
        }
        return $found;
    }

    /** @return array{0:?string,1:?string} [fromUtc, toUtc-exclusive) */
    private function jalaliRangeToUtc(string $fromJalali, string $toJalali): array
    {
        $parse = static function (string $s): ?string {
            if (!preg_match('#^(\d{4})/(\d{1,2})/(\d{1,2})$#', $s, $m)) {
                return null;
            }
            $g = Jalali::jalaliToGregorian((int)$m[1], (int)$m[2], (int)$m[3]);
            return sprintf('%04d-%02d-%02d 00:00:00', $g['gy'], $g['gm'], $g['gd']);
        };
        $from = $parse($fromJalali);
        $to = $parse($toJalali);
        $fromUtc = $from !== null ? (new \DateTimeImmutable($from, new \DateTimeZone('Asia/Tehran')))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s') : null;
        $toUtc = $to !== null ? (new \DateTimeImmutable($to, new \DateTimeZone('Asia/Tehran')))->setTimezone(new \DateTimeZone('UTC'))->modify('+1 day')->format('Y-m-d H:i:s') : null;
        return [$fromUtc, $toUtc];
    }

    /** @return array<string,mixed>|string */
    private function validatedInput(array $user, ?int $excludeId = null): array|string
    {
        $fullName = trim((string)Request::input('full_name', ''));
        $phone = PersianText::normalizePhone((string)Request::input('phone', ''));
        $phone2 = PersianText::normalizePhone((string)Request::input('phone2', ''));
        $nationalId = preg_replace('/\D/', '', PersianText::toEn((string)Request::input('national_id', ''))) ?? '';
        $city = trim((string)Request::input('city', ''));
        $address = trim((string)Request::input('address', ''));
        $channel = (string)Request::input('channel', 'in_person');
        $birth = trim(PersianText::toEn((string)Request::input('birth_date', '')));
        $shipping = trim((string)Request::input('shipping_pref', ''));
        $notes = trim((string)Request::input('notes', ''));
        $assignedRaw = Request::input('assigned_to');

        if (mb_strlen($fullName) < 3) {
            return 'نام مشتری را کامل وارد کنید.';
        }
        if (!PersianText::isValidIrPhone($phone)) {
            return 'شماره موبایل معتبر وارد کنید (مثال: 09121234567).';
        }
        if ($phone2 !== '' && !PersianText::isValidIrPhone($phone2)) {
            return 'شماره موبایل دوم معتبر نیست.';
        }
        if ($nationalId !== '' && !PersianText::isValidNationalId($nationalId)) {
            return 'کد ملی نامعتبر است (۱۰ رقم — کنترل رقم صحیح).';
        }
        if (!isset(self::CHANNEL_LABELS[$channel])) {
            return 'کانال فروش نامعتبر است.';
        }
        if ($birth !== '') {
            if (!preg_match('#^(\d{4})/(\d{1,2})/(\d{1,2})$#', $birth, $m) || !Jalali::isValid((int)$m[1], (int)$m[2], (int)$m[3])) {
                return 'تاریخ تولد جلالی معتبر نیست (مثال: 1375/05/12).';
            }
            $g = Jalali::jalaliToGregorian((int)$m[1], (int)$m[2], (int)$m[3]);
            $birth = sprintf('%04d-%02d-%02d', $g['gy'], $g['gm'], $g['gd']);
        }
        // Assignment: rep always self; manager/admin may choose.
        $role = $user['role'] ?? '';
        if ($role === 'sales_rep') {
            $assignedTo = (int)$user['id'];
        } else {
            $assignedTo = ($assignedRaw !== null && (int)$assignedRaw > 0) ? (int)$assignedRaw : (int)$user['id'];
        }
        return [
            'full_name' => $fullName,
            'national_id' => $nationalId,
            'phone' => $phone,
            'phone2' => $phone2,
            'city' => $city,
            'address' => $address,
            'channel' => $channel,
            'birth_date' => $birth,
            'assigned_to' => $assignedTo,
            'shipping_pref' => $shipping,
            'notes' => $notes,
        ];
    }
}
