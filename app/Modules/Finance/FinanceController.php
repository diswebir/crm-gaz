<?php
declare(strict_types=1);

namespace App\Modules\Finance;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Scope;
use App\Core\Session;
use App\Core\View;
use App\Support\Audit;
use App\Support\Clock;
use App\Support\Jalali;
use App\Support\Money;
use App\Support\PersianText;
use App\Support\Sayadi;

/**
 * FR-14 — Installment plans & Sayadi checks.
 * Read access: any logged-in user but scoped to their own customers (reps).
 * Mutations (create, status changes): `finance.manage` (managers/admin).
 */
final class FinanceController
{
    public const BANKS = [
        'ملی', 'ملت', 'تجارت', 'صادرات', 'سپه', 'کشاورزی', 'مسکن', 'پارسیان',
        'پاسارگاد', 'رفاه کارگران', 'اقتصاد نوین', 'سامان', 'کارآفرین', 'شهر', 'آینده', 'دی', 'غیره',
    ];

    // ---------- helpers ----------------------------------------------------

    /** @return array{0:string,1:array<int,int>} customer scope for checks/plans */
    private function customerScope(string $alias = 'c'): array
    {
        return Scope::customer($alias);
    }

    /** Flip past-due pending installments to overdue (idempotent; called by cron & on demand). */
    public static function markOverdue(): int
    {
        return Database::execute("UPDATE installments SET status = 'overdue' WHERE status = 'pending' AND due_date < CURDATE()");
    }

    private function scopedCustomerOr404(int $id): array
    {
        [$scopeSql, $params] = $this->customerScope('c');
        $customer = Database::row("SELECT c.* FROM customers c WHERE c.id = ? AND c.deleted_at IS NULL AND ({$scopeSql}) LIMIT 1", array_merge([$id], $params));
        if ($customer === null) {
            throw new \App\Core\HttpException(404, 'not_found');
        }
        return $customer;
    }

    private function jalaliToGregorianStr(string $input): ?string
    {
        $input = trim(PersianText::toEn($input));
        if (!preg_match('#^(\d{4})/(\d{1,2})/(\d{1,2})$#', $input, $m) || !Jalali::isValid((int)$m[1], (int)$m[2], (int)$m[3])) {
            return null;
        }
        $g = Jalali::jalaliToGregorian((int)$m[1], (int)$m[2], (int)$m[3]);
        return sprintf('%04d-%02d-%02d', $g['gy'], $g['gm'], $g['gd']);
    }

    private function invoicesOf(int $customerId): array
    {
        return Database::all(
            "SELECT id, number, grand_total FROM invoices WHERE customer_id = ? AND status = 'active' ORDER BY id DESC LIMIT 30",
            [$customerId]
        );
    }

    private function customersForSelect(): array
    {
        [$scopeSql, $params] = Scope::customer();
        return Database::all(
            "SELECT id, full_name, phone, type FROM customers WHERE deleted_at IS NULL AND ({$scopeSql}) ORDER BY full_name LIMIT 500",
            $params
        );
    }

    // ---------- installments ----------------------------------------------

    public function installmentsIndex(): void
    {
        Auth::requirePerm('finance.manage');
        self::markOverdue();
        $status = (string)Request::query('status', '');
        $customerId = (int)Request::query('customer_id', 0);
        $dueRange = (string)Request::query('due', '');
        [$scopeSql, $params] = Scope::customer('c');
        $where = "1=1 AND ({$scopeSql})";
        if (in_array($status, ['pending', 'paid', 'overdue'], true)) {
            $where .= ' AND i.status = ?';
            $params[] = $status;
        }
        if ($customerId > 0) {
            $where .= ' AND c.id = ?';
            $params[] = $customerId;
        }
        if ($dueRange === 'week') {
            $where .= " AND i.status = 'pending' AND i.due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)";
        } elseif ($dueRange === 'overdue') {
            $where .= " AND i.status = 'overdue'";
        }
        $installments = Database::all(
            "SELECT i.*, p.customer_id, p.down_payment, p.installment_count, p.total_amount, p.invoice_id,
                    c.full_name AS customer_name, c.phone AS customer_phone,
                    inv.number AS invoice_number
             FROM installments i
             JOIN installment_plans p ON p.id = i.plan_id
             JOIN customers c ON c.id = p.customer_id
             LEFT JOIN invoices inv ON inv.id = p.invoice_id
             WHERE {$where}
             ORDER BY i.due_date ASC, i.id ASC
             LIMIT 300",
            $params
        );
        $canManage = \App\Core\Rbac::can('finance.manage');
        $customers = $this->customersForSelect();
        View::render('finance/installments/index', [
            'installments' => $installments,
            'status' => $status,
            'customerId' => $customerId,
            'dueRange' => $dueRange,
            'customers' => $customers,
            'canManage' => $canManage,
        ]);
    }

    public function installmentCreate(): void
    {
        Auth::requirePerm('finance.manage');
        $customers = $this->customersForSelect();
        $preselected = (int)Request::query('customer_id', 0);
        $invoices = $preselected > 0 ? $this->invoicesOf($preselected) : [];
        View::render('finance/installments/create', [
            'customers' => $customers,
            'preselected' => $preselected,
            'invoices' => $invoices,
        ]);
    }

    public function installmentStore(): void
    {
        Auth::requirePerm('finance.manage');
        $customerId = (int)Request::input('customer_id', 0);
        $customer = $this->scopedCustomerOr404($customerId);
        $invoiceId = (int)Request::input('invoice_id', 0) ?: null;
        if ($invoiceId !== null) {
            $inv = Database::row('SELECT id, customer_id, grand_total FROM invoices WHERE id = ? AND customer_id = ?', [$invoiceId, $customerId]);
            if ($inv === null) {
                Session::flash('error', 'فاکتور انتخاب‌شده متعلق به این مشتری نیست.');
                redirect('/finance/installments/create');
            }
        }
        $downPayment = Money::parse(Request::input('down_payment', '0'));
        $count = (int)PersianText::toEn((string)Request::input('installment_count', '0'));
        $total = Money::parse(Request::input('total_amount', '0'));
        $firstDue = $this->jalaliToGregorianStr((string)Request::input('first_due', ''));
        $note = trim((string)Request::input('note', ''));
        if ($count < 1 || $count > 120) {
            Session::flash('error', 'تعداد اقساط باید بین ۱ تا ۱۲۰ باشد.');
            redirect('/finance/installments/create');
        }
        if ($total <= 0 || $downPayment < 0 || $downPayment >= $total) {
            Session::flash('error', 'مبلغ کل و پیش‌پرداخت نامعتبر است (پیش‌پرداخت باید کمتر از مبلغ کل باشد).');
            redirect('/finance/installments/create');
        }
        if ($firstDue === null) {
            Session::flash('error', 'تاریخ سررسید اولین قسط (جلالی) معتبر نیست.');
            redirect('/finance/installments/create');
        }
        [$jy, $jm, $jd] = array_map('intval', preg_split('#/#', trim(PersianText::toEn((string)Request::input('first_due', ''))), 3));
        $remainder = $total - $downPayment;
        $per = intdiv($remainder, $count);
        // Last installment absorbs the rounding remainder
        $amounts = array_fill(0, $count, $per);
        $amounts[$count - 1] = $remainder - $per * ($count - 1);

        Database::tx(static function () use ($customerId, $invoiceId, $downPayment, $count, $total, $firstDue, $note, $amounts, $jy, $jm, $jd) {
            $planId = Database::insert(
                'INSERT INTO installment_plans (customer_id, invoice_id, down_payment, installment_count, total_amount, note, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$customerId, $invoiceId, $downPayment, $count, $total, $note !== '' ? $note : null, Auth::id(), Clock::nowUtcString()]
            );
            foreach ($amounts as $seq => $amount) {
                $step = self::addJalaliMonthsStatic($jy, $jm, $jd, $seq);
                $g = Jalali::jalaliToGregorian($step['jy'], $step['jm'], $step['jd']);
                $due = sprintf('%04d-%02d-%02d', $g['gy'], $g['gm'], $g['gd']);
                Database::execute(
                    'INSERT INTO installments (plan_id, seq, amount, due_date, status, created_at) VALUES (?, ?, ?, ?, \'pending\', ?)',
                    [$planId, $seq + 1, $amount, $due, Clock::nowUtcString()]
                );
            }
        });
        Audit::log('installment_plan.create', 'installment_plan', null, ['customer_id' => $customerId, 'count' => $count, 'total' => $total]);
        Session::flash('success', 'طرح اقساط ثبت شد؛ سررسیدها در جدول اقساط قابل پیگیری است.');
        redirect('/finance/installments');
    }

    /** Static Jalali month stepper (shared by tx closure). */
    private static function addJalaliMonthsStatic(int $jy, int $jm, int $jd, int $months): array
    {
        $total = $jy * 12 + ($jm - 1) + $months;
        $ny = intdiv($total, 12);
        $nm = (($total % 12) + 12) % 12 + 1;
        $nd = min($jd, Jalali::monthLength($ny, $nm));
        return ['jy' => $ny, 'jm' => $nm, 'jd' => $nd];
    }

    public function installmentPaid(string $id): void
    {
        Auth::requirePerm('finance.manage');
        $row = Database::row(
            'SELECT i.* FROM installments i JOIN installment_plans p ON p.id = i.plan_id WHERE i.id = ?',
            [(int)$id]
        );
        if ($row === null) {
            throw new \App\Core\HttpException(404, 'not_found');
        }
        if ($row['status'] === 'paid') {
            Session::flash('error', 'این قسط قبلاً تسویه شده است.');
            redirect('/finance/installments');
        }
        Database::execute('UPDATE installments SET status = \'paid\', paid_at = ? WHERE id = ?', [Clock::nowUtcString(), (int)$row['id']]);
        Audit::log('installment.status', 'installment', (int)$row['id'], ['from' => $row['status'], 'to' => 'paid']);
        Session::flash('success', 'قسط به‌عنوان «تسویه‌شده» ثبت شد.');
        redirect('/finance/installments');
    }

    // ---------- checks ------------------------------------------------------

    public function checksIndex(): void
    {
        Auth::requirePerm('finance.manage');
        $status = (string)Request::query('status', '');
        $q = trim(PersianText::toEn((string)Request::query('q', '')));
        $dueRange = (string)Request::query('due', '');
        [$scopeSql, $params] = Scope::customer('c');
        $where = "1=1 AND ({$scopeSql})";
        if (in_array($status, ['pending', 'cleared', 'bounced', 'returned'], true)) {
            $where .= ' AND ch.status = ?';
            $params[] = $status;
        }
        if ($q !== '') {
            $where .= ' AND (ch.sayadi_id LIKE ? OR ch.serial LIKE ? OR ch.issuer LIKE ? OR c.full_name LIKE ? OR ch.bank LIKE ?)';
            $like = '%' . $q . '%';
            $params = array_merge($params, [$like, $like, $like, $like, $like]);
        }
        if ($dueRange === 'week') {
            $where .= ' AND ch.status = \'pending\' AND ch.due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)';
        } elseif ($dueRange === 'overdue') {
            $where .= ' AND ch.status = \'pending\' AND ch.due_date < CURDATE()';
        }
        $checks = Database::all(
            "SELECT ch.*, c.full_name AS customer_name, c.phone AS customer_phone, inv.number AS invoice_number
             FROM checks ch
             JOIN customers c ON c.id = ch.customer_id
             LEFT JOIN invoices inv ON inv.id = ch.invoice_id
             WHERE {$where}
             ORDER BY ch.due_date ASC, ch.id ASC
             LIMIT 300",
            $params
        );
        $canManage = \App\Core\Rbac::can('finance.manage');
        View::render('finance/checks/index', [
            'checks' => $checks,
            'status' => $status,
            'q' => $q,
            'dueRange' => $dueRange,
            'customers' => $this->customersForSelect(),
            'canManage' => $canManage,
        ]);
    }

    public function checkCreate(): void
    {
        Auth::requirePerm('finance.manage');
        $preselected = (int)Request::query('customer_id', 0);
        $invoices = $preselected > 0 ? $this->invoicesOf($preselected) : [];
        View::render('finance/checks/create', [
            'customers' => $this->customersForSelect(),
            'preselected' => $preselected,
            'invoices' => $invoices,
            'banks' => self::BANKS,
        ]);
    }

    public function checkStore(): void
    {
        Auth::requirePerm('finance.manage');
        $customerId = (int)Request::input('customer_id', 0);
        $customer = $this->scopedCustomerOr404($customerId);
        $invoiceId = (int)Request::input('invoice_id', 0) ?: null;
        if ($invoiceId !== null) {
            $inv = Database::row('SELECT id FROM invoices WHERE id = ? AND customer_id = ?', [$invoiceId, $customerId]);
            if ($inv === null) {
                Session::flash('error', 'فاکتور انتخاب‌شده متعلق به این مشتری نیست.');
                redirect('/finance/checks/create');
            }
        }
        $sayadiRaw = (string)Request::input('sayadi_id', '');
        $sayadiId = null;
        if (trim($sayadiRaw) !== '') {
            [$ok, $normalized, $message] = Sayadi::validate($sayadiRaw);
            if (!$ok) {
                Session::flash('error', $message);
                redirect('/finance/checks/create');
            }
            $sayadiId = $normalized;
        }
        $amount = Money::parse(Request::input('amount', '0'));
        if ($amount <= 0) {
            Session::flash('error', 'مبلغ چک باید بزرگ‌تر از صفر باشد.');
            redirect('/finance/checks/create');
        }
        $dueGregorian = $this->jalaliToGregorianStr((string)Request::input('due_date', ''));
        if ($dueGregorian === null) {
            Session::flash('error', 'تاریخ سررسید (جلالی) معتبر نیست.');
            redirect('/finance/checks/create');
        }
        $serial = trim(PersianText::toEn((string)Request::input('serial', '')));
        $bank = trim((string)Request::input('bank', ''));
        $branch = trim((string)Request::input('branch', ''));
        $issuer = trim((string)Request::input('issuer', ''));
        $note = trim((string)Request::input('note', ''));
        $image = $this->saveCheckImage();
        if ($image['ok'] === false && $image['error'] !== 'no_file') {
            Session::flash('error', $image['error']);
            redirect('/finance/checks/create');
        }
        Database::insert(
            'INSERT INTO checks (customer_id, invoice_id, sayadi_id, serial, bank, branch, amount, issuer, due_date, status, image, note, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, \'pending\', ?, ?, ?, ?, ?)',
            [
                $customerId, $invoiceId, $sayadiId, $serial !== '' ? $serial : null, $bank !== '' ? $bank : null,
                $branch !== '' ? $branch : null, $amount, $issuer !== '' ? $issuer : null, $dueGregorian,
                $image['ok'] === true ? $image['path'] : null, $note !== '' ? $note : null,
                Auth::id(), Clock::nowUtcString(), Clock::nowUtcString(),
            ]
        );
        Audit::log('check.create', 'check', null, ['customer_id' => $customerId, 'amount' => $amount, 'sayadi' => $sayadiId]);
        Session::flash('success', 'چک ثبت شد.');
        redirect('/finance/checks');
    }

    public function checkStatus(string $id): void
    {
        Auth::requirePerm('finance.manage');
        $row = Database::row('SELECT * FROM checks WHERE id = ?', [(int)$id]);
        if ($row === null) {
            throw new \App\Core\HttpException(404, 'not_found');
        }
        $next = (string)Request::input('status', '');
        if (!in_array($next, ['pending', 'cleared', 'bounced', 'returned'], true)) {
            Session::flash('error', 'وضعیت نامعتبر.');
            redirect('/finance/checks');
        }
        if ($row['status'] === $next) {
            redirect('/finance/checks');
        }
        Database::execute('UPDATE checks SET status = ?, updated_at = ? WHERE id = ?', [$next, Clock::nowUtcString(), (int)$row['id']]);
        Audit::log('check.status', 'check', (int)$row['id'], ['from' => $row['status'], 'to' => $next]);
        Session::flash('success', 'وضعیت چک به‌روزرسانی شد.');
        redirect('/finance/checks');
    }

    /** @return array{ok:bool, path?:string, error?:string} */
    private function saveCheckImage(): array
    {
        $file = $_FILES['image'] ?? null;
        if (!is_array($file) || !isset($file['tmp_name']) || $file['tmp_name'] === '') {
            return ['ok' => false, 'error' => 'no_file'];
        }
        if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'حجم تصویر چک بیش از ۲ مگابایت است.'];
        }
        $mime = (string)(new \finfo(FILEINFO_MIME_TYPE))->file((string)$file['tmp_name']);
        $ext = match ($mime) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            default => null,
        };
        if ($ext === null) {
            return ['ok' => false, 'error' => 'فرمت تصویر چک باید PNG/JPEG/WEBP باشد.'];
        }
        $dir = \App\Core\Config::basePath() . '/uploads/checks';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $name = 'check-' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (!@move_uploaded_file((string)$file['tmp_name'], $dir . '/' . $name)) {
            return ['ok' => false, 'error' => 'ذخیرهٔ تصویر چک ممکن نشد.'];
        }
        return ['ok' => true, 'path' => 'uploads/checks/' . $name];
    }

    /** Recent installments & checks for the 360° profile (limit each). */
    public static function profileSnapshot(int $customerId): array
    {
        return [
            'installments' => Database::all(
                'SELECT i.*, p.installment_count FROM installments i JOIN installment_plans p ON p.id = i.plan_id
                 WHERE p.customer_id = ? ORDER BY i.due_date ASC LIMIT 5',
                [$customerId]
            ),
            'checks' => Database::all(
                'SELECT * FROM checks WHERE customer_id = ? ORDER BY due_date ASC LIMIT 5',
                [$customerId]
            ),
        ];
    }
}
