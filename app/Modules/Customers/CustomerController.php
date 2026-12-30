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
use App\Support\Money;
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
        $f = $this->readFilters();
        [$q, $channel, $city, $type, $tier, $minSpend, $maxSpend, $minOrders, $birthMonth, $lastFrom, $lastTo, $productId, $dateFrom, $dateTo] =
            [$f['q'], $f['channel'], $f['city'], $f['type'], $f['tier'], $f['minSpend'], $f['maxSpend'], $f['minOrders'], $f['birthMonth'], $f['lastFrom'], $f['lastTo'], $f['productId'], $f['dateFrom'], $f['dateTo']];
        $page = max(1, (int)Request::query('page', 1));
        $per = 20;

        $tiers = \App\Support\Loyalty::tiers();
        $needsPhpFilter = ($tier !== '' && ctype_digit($tier)) || ($birthMonth !== '' && ctype_digit($birthMonth));
        [$aggJoin, $where, $params] = $this->buildCustomerWhere($f);
        $baseSelect = "SELECT c.*, u.full_name AS assigned_name, agg.agg_ltv, agg.agg_orders, agg.agg_last_purchase
            FROM customers c
            LEFT JOIN users u ON u.id = c.assigned_to
            {$aggJoin}
            WHERE {$where}";

        if ($needsPhpFilter) {
            $rows = Database::all($baseSelect . ' ORDER BY c.id DESC', $params);
            $rows = array_values(array_filter($rows, fn(array $row): bool => $this->rowPassesPhpFilters($row, $tier, $birthMonth, $tiers)));
            $total = count($rows);
            $customers = array_slice($rows, ($page - 1) * $per, $per);
        } else {
            $total = (int)Database::val("SELECT COUNT(*) FROM customers c {$aggJoin} WHERE {$where}", $params);
            $customers = Database::all($baseSelect . ' ORDER BY c.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $params);
        }

        // Attach computed tier + totals for display.
        foreach ($customers as &$row) {
            $ltv = (int)($row['agg_ltv'] ?? 0);
            $orders = (int)($row['agg_orders'] ?? 0);
            $row['agg_ltv'] = $ltv;
            $row['tier'] = \App\Support\Loyalty::pick($tiers, $ltv, $orders);
        }
        unset($row);

        $cities = array_column(Database::all('SELECT DISTINCT city FROM customers WHERE city IS NOT NULL AND city <> \'\' ORDER BY city'), 'city');
        $products = Database::all('SELECT id, name FROM products WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name');
        View::render('customers/index', [
            'customers' => $customers,
            'cities' => $cities,
            'products' => $products,
            'tiers' => $tiers,
            'q' => $q,
            'channel' => $channel,
            'city' => $city,
            'type' => $type,
            'tier' => $tier,
            'minSpend' => $minSpend,
            'maxSpend' => $maxSpend,
            'minOrders' => $minOrders,
            'birthMonth' => $birthMonth,
            'lastFrom' => $lastFrom,
            'lastTo' => $lastTo,
            'productId' => $productId,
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
            'INSERT INTO customers (type, full_name, national_id, phone, phone2, city, address, channel, birth_date, assigned_to, created_by, shipping_pref, notes, economic_code, registration_no, org_email, contact_persons, credit_limit, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $data['type'],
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
                $data['economic_code'],
                $data['registration_no'],
                $data['org_email'],
                $data['contact_persons'],
                $data['credit_limit'],
                Clock::nowUtcString(),
                Clock::nowUtcString(),
            ]
        );
        Audit::log('customer.create', 'customer', $id, ['channel' => $data['channel'], 'type' => $data['type']]);
        try {
            \App\Support\BotNotifier::customerCreated(array_merge($data, ['id' => $id]), (string)($user['full_name'] ?? 'سیستم'));
        } catch (\Throwable $e) {
            \App\Support\Audit::log('bot.enqueue_failed', 'customer', $id, ['error' => $e->getMessage()]);
        }
        Session::clearOld();
        Session::flash('success', 'مشتری با موفقیت ثبت شد.');
        redirect('/customers/' . $id);
    }

    /**
     * Merge parallel contact-person arrays from the org fieldset.
     * @return array<int,array{name:string,role:string,phone:string}>
     */
    private function parseContactPersons(array $names, array $roles, array $phones): array
    {
        $out = [];
        foreach ($names as $i => $rawName) {
            $name = trim((string)$rawName);
            if ($name === '') {
                continue;
            }
            $role = trim((string)($roles[$i] ?? ''));
            $phone = trim(PersianText::toEn((string)($phones[$i] ?? '')));
            $out[] = ['name' => mb_substr($name, 0, 120), 'role' => mb_substr($role, 0, 80), 'phone' => mb_substr($phone, 0, 20)];
            if (count($out) >= 10) {
                break;
            }
        }
        return $out;
    }

    /** @return array<int,array{name:string,role:string,phone:string}> */
    public static function decodeContactPersons(?string $json): array
    {
        if ($json === null || $json === '') {
            return [];
        }
        $data = json_decode($json, true);
        return is_array($data) ? array_values(array_filter($data, 'is_array')) : [];
    }

    /** GET /customers/{id}/loyalty → JSON tier + discount (RBAC-scoped). */
    public function loyaltyJson(string $id): void
    {
        Auth::requireLogin();
        $customer = $this->findScoped((int)$id);
        $cid = (int)$customer['id'];
        $ltv = (int)Database::val("SELECT COALESCE(SUM(grand_total),0) FROM invoices WHERE customer_id = ? AND status = 'active'", [$cid]);
        $orders = (int)Database::val("SELECT COUNT(*) FROM invoices WHERE customer_id = ? AND status = 'active'", [$cid]);
        $progress = \App\Support\Loyalty::progress($ltv, $orders);
        $current = $progress['current'];
        $outstanding = (int)Database::val("SELECT COALESCE(SUM(GREATEST(0, grand_total - paid_amount)),0) FROM invoices WHERE customer_id = ? AND status = 'active'", [$cid]);
        \App\Core\Response::json([
            'ok' => true,
            'ltv' => $ltv,
            'orders' => $orders,
            'tier' => $current['name_fa'] ?? null,
            'tier_color' => $current['color'] ?? null,
            'discount_pct' => isset($current['discount_pct']) && $current['discount_pct'] !== null ? (float)$current['discount_pct'] : null,
            'type' => $customer['type'] ?? 'individual',
            'credit_limit' => (int)($customer['credit_limit'] ?? 0),
            'credit_outstanding' => $outstanding,
        ]);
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
        $finance = \App\Modules\Finance\FinanceController::profileSnapshot($customerId);
        $loyalty = \App\Support\Loyalty::progress($ltv, $invoiceCount);
        $creditOutstanding = (int)Database::val("SELECT COALESCE(SUM(GREATEST(0, grand_total - paid_amount)),0) FROM invoices WHERE customer_id = ? AND status = 'active'", [$customerId]);
        View::render('customers/show', [
            'loyalty' => $loyalty,
            'contactPersons' => self::decodeContactPersons($customer['contact_persons'] ?? null),
            'creditOutstanding' => $creditOutstanding,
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
            'finance' => $finance,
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
            'UPDATE customers SET type = ?, full_name = ?, national_id = ?, phone = ?, phone2 = ?, city = ?, address = ?, channel = ?,
                birth_date = ?, assigned_to = ?, shipping_pref = ?, notes = ?,
                economic_code = ?, registration_no = ?, org_email = ?, contact_persons = ?, credit_limit = ?, updated_at = ?
             WHERE id = ?',
            [
                $data['type'],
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
                $data['economic_code'],
                $data['registration_no'],
                $data['org_email'],
                $data['contact_persons'],
                $data['credit_limit'],
                Clock::nowUtcString(),
                (int)$customer['id'],
            ]
        );
        Audit::log('customer.edit', 'customer', (int)$customer['id'], ['type' => $data['type']]);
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
    /** @return array<string,string> normalized filter input from the query string */
    private function readFilters(): array
    {
        return [
            'q' => trim(PersianText::toEn((string)Request::query('q', ''))),
            'channel' => (string)Request::query('channel', ''),
            'city' => trim((string)Request::query('city', '')),
            'type' => (string)Request::query('type', ''),
            'tier' => (string)Request::query('tier', ''),
            'minSpend' => trim(PersianText::toEn((string)Request::query('min_spend', ''))),
            'maxSpend' => trim(PersianText::toEn((string)Request::query('max_spend', ''))),
            'minOrders' => trim((string)Request::query('min_orders', '')),
            'birthMonth' => (string)Request::query('birth_month', ''),
            'lastFrom' => trim(PersianText::toEn((string)Request::query('last_from', ''))),
            'lastTo' => trim(PersianText::toEn((string)Request::query('last_to', ''))),
            'productId' => (string)Request::query('product_id', ''),
            'dateFrom' => trim(PersianText::toEn((string)Request::query('date_from', ''))),
            'dateTo' => trim(PersianText::toEn((string)Request::query('date_to', ''))),
        ];
    }

    /** @return array{0:string,1:string,2:array<int,mixed>} [aggJoinSql, whereSql, params] */
    private function buildCustomerWhere(array $f): array
    {
        $aggJoin = "LEFT JOIN (
            SELECT customer_id, COALESCE(SUM(grand_total), 0) AS agg_ltv, COUNT(*) AS agg_orders, MAX(created_at) AS agg_last_purchase
            FROM invoices WHERE status = 'active' GROUP BY customer_id
        ) agg ON agg.customer_id = c.id";

        [$scopeSql, $params] = Scope::customer();
        $where = "c.deleted_at IS NULL AND ({$scopeSql})";
        if ($f['q'] !== '') {
            $where .= ' AND (c.full_name LIKE ? OR c.phone LIKE ? OR c.phone2 LIKE ? OR c.national_id LIKE ? OR c.economic_code LIKE ?)';
            $like = '%' . $f['q'] . '%';
            $params = array_merge($params, [$like, $like, $like, $like, $like]);
        }
        if ($f['channel'] !== '' && isset(self::CHANNEL_LABELS[$f['channel']])) {
            $where .= ' AND c.channel = ?';
            $params[] = $f['channel'];
        }
        if ($f['city'] !== '') {
            $where .= ' AND c.city = ?';
            $params[] = $f['city'];
        }
        if ($f['type'] === 'individual' || $f['type'] === 'organization') {
            $where .= ' AND c.type = ?';
            $params[] = $f['type'];
        }
        if ($f['minSpend'] !== '' && is_numeric($f['minSpend'])) {
            $where .= ' AND COALESCE(agg.agg_ltv, 0) >= ?';
            $params[] = (int)$f['minSpend'];
        }
        if ($f['maxSpend'] !== '' && is_numeric($f['maxSpend'])) {
            $where .= ' AND COALESCE(agg.agg_ltv, 0) <= ?';
            $params[] = (int)$f['maxSpend'];
        }
        if ($f['minOrders'] !== '' && is_numeric($f['minOrders']) && (int)$f['minOrders'] > 0) {
            $where .= ' AND COALESCE(agg.agg_orders, 0) >= ?';
            $params[] = (int)$f['minOrders'];
        }
        [$lFrom, $lTo] = $this->jalaliRangeToUtc($f['lastFrom'], $f['lastTo']);
        if ($lFrom !== null) {
            $where .= ' AND agg.agg_last_purchase >= ?';
            $params[] = $lFrom;
        }
        if ($lTo !== null) {
            $where .= ' AND agg.agg_last_purchase < ?';
            $params[] = $lTo;
        }
        if ($f['productId'] !== '' && ctype_digit($f['productId'])) {
            $where .= ' AND EXISTS (SELECT 1 FROM invoices i JOIN invoice_items ii ON ii.invoice_id = i.id WHERE i.customer_id = c.id AND i.status = \'active\' AND ii.product_id = ?)';
            $params[] = (int)$f['productId'];
        }
        [$fromUtc, $toUtc] = $this->jalaliRangeToUtc($f['dateFrom'], $f['dateTo']);
        if ($fromUtc !== null) {
            $where .= ' AND c.created_at >= ?';
            $params[] = $fromUtc;
        }
        if ($toUtc !== null) {
            $where .= ' AND c.created_at < ?';
            $params[] = $toUtc;
        }
        return [$aggJoin, $where, $params];
    }

    /** Tier/birth-month filters computed app-side (calendars); everything else in SQL. */
    private function rowPassesPhpFilters(array $row, string $tier, string $birthMonth, array $tiers): bool
    {
        if ($tier !== '' && ctype_digit($tier)) {
            $ltv = (int)($row['agg_ltv'] ?? 0);
            $orders = (int)($row['agg_orders'] ?? 0);
            $rowTier = \App\Support\Loyalty::pick($tiers, $ltv, $orders);
            if ($rowTier === null || (string)$rowTier['id'] !== (string)$tier) {
                return false;
            }
        }
        if ($birthMonth !== '' && ctype_digit($birthMonth)) {
            if (empty($row['birth_date'])) {
                return false;
            }
            $j = \App\Support\Jalali::fromGregorianDate(new \DateTimeImmutable($row['birth_date'], new \DateTimeZone('UTC')));
            if ((int)$j['jm'] !== (int)$birthMonth) {
                return false;
            }
        }
        return true;
    }

    /**
     * Full filtered customer set (cap 2000), with tier/LTV attached — for export.
     * @return array<int,array<string,mixed>>
     */
    private function filteredCustomerRows(int $cap = 2000): array
    {
        $f = $this->readFilters();
        [$aggJoin, $where, $params] = $this->buildCustomerWhere($f);
        $tiers = \App\Support\Loyalty::tiers();
        $baseSelect = "SELECT c.*, u.full_name AS assigned_name, agg.agg_ltv, agg.agg_orders, agg.agg_last_purchase
            FROM customers c
            LEFT JOIN users u ON u.id = c.assigned_to
            {$aggJoin}
            WHERE {$where}";
        $needsPhpFilter = ($f['tier'] !== '' && ctype_digit($f['tier'])) || ($f['birthMonth'] !== '' && ctype_digit($f['birthMonth']));
        if ($needsPhpFilter) {
            $rows = Database::all($baseSelect . ' ORDER BY c.id DESC', $params);
            $rows = array_values(array_filter($rows, fn(array $row): bool => $this->rowPassesPhpFilters($row, $f['tier'], $f['birthMonth'], $tiers)));
            $rows = array_slice($rows, 0, $cap);
        } else {
            $rows = Database::all($baseSelect . ' ORDER BY c.id DESC LIMIT ' . $cap, $params);
        }
        foreach ($rows as &$row) {
            $ltv = (int)($row['agg_ltv'] ?? 0);
            $orders = (int)($row['agg_orders'] ?? 0);
            $row['agg_ltv'] = $ltv;
            $row['agg_orders'] = $orders;
            $row['tier'] = \App\Support\Loyalty::pick($tiers, $ltv, $orders);
        }
        unset($row);
        return $rows;
    }

    /** GET /customers/export.xlsx — Excel (SpreadsheetML/OOXML) of the filtered set (FR-12). */
    public function exportExcel(): void
    {
        $user = Auth::requireLogin();
        if (!$this->canViewAny()) {
            throw new \App\Core\HttpException(403, 'forbidden');
        }
        $rows = $this->filteredCustomerRows();
        [$itemsSheet, $itemCount, $truncated] = $this->purchaseItemsSheet($rows);
        $channelLabels = self::CHANNEL_LABELS;
        $main = ['ردیف', 'نام مشتری', 'موبایل', 'موبایل ۲', 'شهر', 'کانال', 'نوع', 'شناسه ملی', 'کد اقتصادی', 'لول', 'مجموع خرید', 'تعداد فاکتور', 'آخرین خرید', 'فروشنده', 'عضویت از'];
        $sheet1 = [$main];
        $i = 0;
        foreach ($rows as $r) {
            $i++;
            $sheet1[] = [
                (string)$i,
                (string)$r['full_name'],
                (string)$r['phone'],
                (string)($r['phone2'] ?? ''),
                (string)($r['city'] ?? ''),
                $channelLabels[$r['channel']] ?? (string)$r['channel'],
                $r['type'] === 'organization' ? 'حقوقی / سازمانی' : 'حقیقی',
                (string)($r['national_id'] ?? ''),
                (string)($r['economic_code'] ?? ''),
                $r['tier']['name_fa'] ?? '',
                (string)(int)$r['agg_ltv'],
                (string)(int)$r['agg_orders'],
                $r['agg_last_purchase'] ? Jalali::format($r['agg_last_purchase'], 'date') : '',
                (string)($r['assigned_name'] ?? ''),
                Jalali::format($r['created_at'], 'date'),
            ];
        }
        $sheets = [
            ['name' => 'مشتریان', 'rows' => $sheet1, 'rtl' => true],
            ['name' => 'محصولات خریداری‌شده', 'rows' => $itemsSheet, 'rtl' => true],
        ];
        $xlsx = \App\Support\Xlsx::build($sheets);
        Audit::log('customers.export', 'customers', null, ['via' => 'xlsx', 'rows' => count($rows), 'items_rows' => $itemCount, 'items_truncated' => $truncated]);
        \App\Core\Response::download('crm-gaz-customers.xlsx', $xlsx, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    /** GET /customers/export.pdf — printable RTL report (browser «Save as PDF») (FR-12). */
    public function exportPdf(): void
    {
        $user = Auth::requireLogin();
        if (!$this->canViewAny()) {
            throw new \App\Core\HttpException(403, 'forbidden');
        }
        $rows = $this->filteredCustomerRows();
        [$itemsSheet] = $this->purchaseItemsSheet($rows);
        Audit::log('customers.export', 'customers', null, ['via' => 'pdf', 'rows' => count($rows)]);
        View::render('exports/customers-print', [
            'customers' => $rows,
            'itemsSheet' => $itemsSheet,
            'channelLabels' => self::CHANNEL_LABELS,
            'generatedAt' => Clock::nowUtcString(),
        ], 'layouts/print');
    }

    /**
     * Line-item purchase history for the given customer rows — one spreadsheet-ready sheet.
     * @return array{0:array<int,array<int,string>>,1:int,2:bool} [sheet, itemCount, truncated]
     */
    private function purchaseItemsSheet(array $rows): array
    {
        $sheet = [['نام مشتری', 'شماره فاکتور', 'تاریخ (جلالی)', 'نام محصول', 'تعداد', 'مبلغ کل سطر', 'مبلغ فاکتور']];
        if ($rows === []) {
            return [$sheet, 0, false];
        }
        $ids = array_map(static fn(array $r): int => (int)$r['id'], $rows);
        $names = [];
        foreach ($rows as $r) {
            $names[(int)$r['id']] = (string)$r['full_name'];
        }
        $cap = 5000;
        $itemCount = 0;
        $truncated = false;
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $items = Database::all(
            "SELECT i.id AS invoice_id, i.customer_id, i.number, i.grand_total, i.created_at, ii.name_snapshot, ii.qty, ii.line_total
             FROM invoices i JOIN invoice_items ii ON ii.invoice_id = i.id
             WHERE i.status = 'active' AND i.customer_id IN ({$marks})
             ORDER BY i.id DESC, ii.id ASC",
            $ids
        );
        foreach ($items as $item) {
            if ($itemCount >= $cap) {
                $truncated = true;
                break;
            }
            $sheet[] = [
                $names[(int)$item['customer_id']] ?? '',
                (string)$item['number'],
                Jalali::format($item['created_at'], 'date'),
                (string)$item['name_snapshot'],
                (string)(int)$item['qty'],
                (string)(int)$item['line_total'],
                (string)(int)$item['grand_total'],
            ];
            $itemCount++;
        }
        return [$sheet, $itemCount, $truncated];
    }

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
        $orgType = (string)Request::input('type', 'individual');
        if (!in_array($orgType, ['individual', 'organization'], true)) {
            $orgType = 'individual';
        }
        $economicCode = trim(PersianText::toEn((string)Request::input('economic_code', '')));
        $registrationNo = trim(PersianText::toEn((string)Request::input('registration_no', '')));
        $orgEmail = trim((string)Request::input('org_email', ''));
        $creditLimit = max(0, Money::parse(Request::input('credit_limit', '0')));
        $contactPersons = $this->parseContactPersons((array)($_POST['contact_name'] ?? []), (array)($_POST['contact_role'] ?? []), (array)($_POST['contact_phone'] ?? []));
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
        if ($orgType === 'organization') {
            if ($nationalId !== '' && !preg_match('/^\d{11}$/', $nationalId)) {
                return 'شناسهٔ ملی اشخاص حقوقی باید ۱۱ رقم باشد.';
            }
            if ($economicCode !== '' && !preg_match('/^[A-Za-z0-9\-]{1,50}$/', $economicCode)) {
                return 'کد اقتصادی معتبر نیست (فقط حروف انگلیسی/ارقام/خط‌تیره).';
            }
            if ($orgEmail !== '' && !filter_var($orgEmail, FILTER_VALIDATE_EMAIL)) {
                return 'ایمیل سازمانی معتبر نیست.';
            }
        } elseif ($nationalId !== '' && !PersianText::isValidNationalId($nationalId)) {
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
            'type' => $orgType,
            'economic_code' => $orgType === 'organization' ? $economicCode : null,
            'registration_no' => $orgType === 'organization' ? ($registrationNo !== '' ? $registrationNo : null) : null,
            'org_email' => $orgType === 'organization' ? ($orgEmail !== '' ? $orgEmail : null) : null,
            'credit_limit' => $orgType === 'organization' ? $creditLimit : 0,
            'contact_persons' => $orgType === 'organization' && $contactPersons !== [] ? json_encode($contactPersons, JSON_UNESCAPED_UNICODE) : null,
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
