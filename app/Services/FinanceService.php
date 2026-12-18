<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Digits;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Jalali;
use App\Core\Request;
use App\Policies\AuthorizationService;
use App\Policies\InvoicePolicy;
use App\Repositories\FinanceRepository;
use App\Repositories\InvoiceRepository;

/**
 * Installment plans and Iranian 16-digit Sayadi check lifecycle service (FR-13, FR-14).
 */
final class FinanceService
{
    private const MAX_CHECK_IMAGE_BYTES = 5 * 1024 * 1024;
    private const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public function __construct(
        private readonly string $rootPath,
        private readonly Database $db,
        private readonly FinanceRepository $finance,
        private readonly InvoiceRepository $invoices,
        private readonly AuthorizationService $authz,
        private readonly InvoicePolicy $invoicePolicy,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $data
     */
    public function createInstallmentPlan(array $actor, int $invoiceId, array $data, ?Request $request = null): int
    {
        $inv = $this->invoices->findById($invoiceId, null);
        if ($inv === null || !$this->invoicePolicy->canEdit($actor, $inv)) {
            throw new NotFoundException('فاکتور مورد نظر یافت نشد.');
        }
        if ($inv['doc_type'] !== 'invoice' || $inv['status'] !== 'finalized') {
            throw new ValidationException(['plan' => ['تقسیط تنها برای فاکتورهای قطعی مجاز است.']]);
        }
        if ($this->finance->findPlanForInvoice($invoiceId) !== null) {
            throw new ConflictException('برای این فاکتور قبلاً برنامه اقساط ثبت شده است.');
        }

        $grandTotal = (int) $inv['grand_total'];
        $downPayment = max(0, (int) Digits::toLatin(trim((string) ($data['down_payment'] ?? '0'))));
        $count = (int) Digits::toLatin(trim((string) ($data['installment_count'] ?? '0')));
        $firstDue = $this->parseDate((string) ($data['first_due_date'] ?? ''));
        $intervalDays = max(1, min(365, (int) Digits::toLatin(trim((string) ($data['interval_days'] ?? '30')))));

        $errors = [];
        if ($downPayment >= $grandTotal) {
            $errors['down_payment'][] = 'پیش‌پرداخت باید کمتر از مبلغ کل فاکتور باشد.';
        }
        if ($count < 1 || $count > 60) {
            $errors['installment_count'][] = 'تعداد اقساط باید بین ۱ تا ۶۰ باشد.';
        }
        if ($firstDue === null) {
            $errors['first_due_date'][] = 'تاریخ سررسید اولین قسط معتبر نیست (مثال: 1405/10/15).';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $remaining = $grandTotal - $downPayment;
        $baseAmt = intdiv($remaining, $count);
        $remainder = $remaining - ($baseAmt * $count);

        $rows = [];
        $startTs = strtotime($firstDue . ' 12:00:00');
        for ($i = 1; $i <= $count; $i++) {
            $amt = $baseAmt + ($i === $count ? $remainder : 0);
            $dueIso = gmdate('Y-m-d', $startTs + (($i - 1) * $intervalDays * 86400));
            $rows[] = ['sequence_no' => $i, 'amount' => $amt, 'due_date' => $dueIso];
        }

        $planId = $this->db->writeTransaction(function () use ($actor, $invoiceId, $downPayment, $data, $rows, $grandTotal): int {
            $pid = $this->finance->createPlanWithInstallments($invoiceId, $downPayment, trim((string) ($data['notes'] ?? '')), (int) $actor['id'], $rows);
            if ($downPayment > 0) {
                $this->syncInvoicePaid($invoiceId, $downPayment, $grandTotal);
            }
            return $pid;
        });

        $this->audit->log($actor, 'installment.plan_created', 'invoice', $invoiceId, null, ['plan_id' => $planId, 'count' => $count, 'down_payment' => $downPayment], $request);
        return $planId;
    }

    /** @param array<string, mixed> $actor */
    public function markInstallmentPaid(array $actor, int $installmentId, ?string $notes = null, ?Request $request = null): int
    {
        $ins = $this->finance->findInstallment($installmentId);
        if ($ins === null) {
            throw new NotFoundException('قسط مورد نظر یافت نشد.');
        }
        $inv = $this->invoices->findById((int) $ins['invoice_id'], null);
        if ($inv === null || !$this->invoicePolicy->canEdit($actor, $inv)) {
            throw new NotFoundException('قسط مورد نظر یافت نشد.');
        }
        if ($ins['status'] === 'paid') {
            throw new ConflictException('این قسط قبلاً پرداخت شده است.');
        }

        $this->db->writeTransaction(function () use ($installmentId, $notes, $inv): void {
            $this->finance->markInstallmentPaid($installmentId, $notes);
            $this->reconcileInvoicePaid((int) $inv['id'], (int) $inv['grand_total']);
        });

        $this->audit->log($actor, 'installment.paid', 'installment', $installmentId, null, ['invoice_id' => (int) $inv['id'], 'amount' => (int) $ins['amount']], $request);
        return (int) $inv['id'];
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $data
     * @param array<string, mixed>|null $file
     */
    public function createCheck(array $actor, int $invoiceId, array $data, ?array $file = null, ?Request $request = null): int
    {
        $inv = $this->invoices->findById($invoiceId, null);
        if ($inv === null || !$this->invoicePolicy->canEdit($actor, $inv)) {
            throw new NotFoundException('فاکتور مورد نظر یافت نشد.');
        }
        if ($inv['doc_type'] !== 'invoice' || $inv['status'] !== 'finalized') {
            throw new ValidationException(['check' => ['ثبت چک تنها برای فاکتورهای قطعی مجاز است.']]);
        }

        $checkNumber = Digits::toLatin(trim((string) ($data['check_number'] ?? '')));
        $sayadi = Digits::onlyDigits((string) ($data['sayadi_id'] ?? ''));
        $bank = trim((string) ($data['bank_name'] ?? ''));
        $drawer = trim((string) ($data['drawer_name'] ?? $inv['customer_name_snapshot']));
        $amount = (int) Digits::toLatin(trim((string) ($data['amount'] ?? '0')));
        $due = $this->parseDate((string) ($data['due_date'] ?? ''));

        $errors = [];
        if ($checkNumber === '') {
            $errors['check_number'][] = 'شماره چک الزامی است.';
        }
        if (strlen($sayadi) !== 16 || !ctype_digit($sayadi)) {
            $errors['sayadi_id'][] = 'شناسه صیادی باید دقیقاً ۱۶ رقم عددی باشد.';
        }
        if ($bank === '') {
            $errors['bank_name'][] = 'نام بانک الزامی است.';
        }
        if ($amount <= 0) {
            $errors['amount'][] = 'مبلغ چک باید بیشتر از صفر باشد.';
        }
        if ($due === null) {
            $errors['due_date'][] = 'تاریخ سررسید چک معتبر نیست.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $filename = null;
        if ($file !== null && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && !empty($file['tmp_name'])) {
            $filename = $this->storePrivateCheckImage($file);
        }

        $checkId = $this->finance->createCheck([
            'invoice_id' => $invoiceId,
            'customer_id' => (int) $inv['customer_id'],
            'check_number' => $checkNumber,
            'sayadi_id' => $sayadi,
            'bank_name' => $bank,
            'branch_name' => trim((string) ($data['branch_name'] ?? '')),
            'drawer_name' => $drawer,
            'amount' => $amount,
            'due_date' => $due,
            'image_filename' => $filename,
            'notes' => trim((string) ($data['notes'] ?? '')),
            'created_by' => (int) $actor['id'],
        ]);

        $this->audit->log($actor, 'check.created', 'check', $checkId, null, ['invoice_id' => $invoiceId, 'sayadi_id' => $sayadi, 'amount' => $amount], $request);
        return $checkId;
    }

    /** @param array<string, mixed> $actor */
    public function updateCheckStatus(array $actor, int $checkId, string $status, ?Request $request = null): int
    {
        if (!array_key_exists($status, FinanceRepository::CHECK_STATUSES)) {
            throw new ValidationException(['status' => ['وضعیت چک نامعتبر است.']]);
        }
        $ch = $this->finance->findCheck($checkId);
        if ($ch === null) {
            throw new NotFoundException('چک مورد نظر یافت نشد.');
        }
        $inv = $this->invoices->findById((int) $ch['invoice_id'], null);
        if ($inv === null || !$this->invoicePolicy->canEdit($actor, $inv)) {
            throw new NotFoundException('چک مورد نظر یافت نشد.');
        }

        $this->db->writeTransaction(function () use ($checkId, $status, $inv): void {
            $this->finance->updateCheckStatus($checkId, $status);
            $this->reconcileInvoicePaid((int) $inv['id'], (int) $inv['grand_total']);
        });

        $this->audit->log($actor, 'check.status_changed', 'check', $checkId, ['status' => $ch['status']], ['status' => $status], $request);
        return (int) $inv['id'];
    }

    /** @param array<string, mixed> $actor */
    public function deleteCheck(array $actor, int $checkId, ?Request $request = null): int
    {
        $ch = $this->finance->findCheck($checkId);
        if ($ch === null) {
            throw new NotFoundException('چک مورد نظر یافت نشد.');
        }
        $inv = $this->invoices->findById((int) $ch['invoice_id'], null);
        if ($inv === null || !$this->invoicePolicy->canEdit($actor, $inv)) {
            throw new NotFoundException('چک مورد نظر یافت نشد.');
        }
        $this->db->writeTransaction(function () use ($checkId, $inv): void {
            $this->finance->softDeleteCheck($checkId);
            $this->reconcileInvoicePaid((int) $inv['id'], (int) $inv['grand_total']);
        });
        $this->audit->log($actor, 'check.deleted', 'check', $checkId, ['sayadi_id' => $ch['sayadi_id']], null, $request);
        return (int) $inv['id'];
    }

    /**
     * Resolve RBAC-protected private check image path.
     *
     * @param array<string, mixed> $actor
     * @return array{path:string, mime:string}
     */
    public function resolveCheckImage(array $actor, int $checkId): array
    {
        $ch = $this->finance->findCheck($checkId);
        if ($ch === null || empty($ch['image_filename'])) {
            throw new NotFoundException('تصویر چک یافت نشد.');
        }
        $inv = $this->invoices->findById((int) $ch['invoice_id'], null);
        if ($inv === null || !$this->invoicePolicy->canView($actor, $inv, null)) {
            throw new NotFoundException('تصویر چک یافت نشد.');
        }
        $fname = (string) $ch['image_filename'];
        if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|pdf)$/', $fname)) {
            throw new NotFoundException('تصویر چک یافت نشد.');
        }
        $path = $this->rootPath . '/storage/uploads/private/checks/' . $fname;
        if (!is_file($path)) {
            throw new NotFoundException('فایل تصویر چک یافت نشد.');
        }
        $ext = pathinfo($fname, PATHINFO_EXTENSION);
        $mime = match ($ext) {
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'application/pdf',
        };
        return ['path' => $path, 'mime' => $mime];
    }

    private function reconcileInvoicePaid(int $invoiceId, int $grandTotal): void
    {
        $plan = $this->finance->findPlanForInvoice($invoiceId);
        $down = (int) ($plan['down_payment'] ?? 0);
        $paidInst = (int) $this->db->fetchColumn(
            "SELECT COALESCE(SUM(amount), 0) FROM installments WHERE invoice_id = ? AND deleted_at IS NULL AND status = 'paid'",
            [$invoiceId]
        );
        $clearedChecks = (int) $this->db->fetchColumn(
            "SELECT COALESCE(SUM(amount), 0) FROM checks WHERE invoice_id = ? AND deleted_at IS NULL AND status = 'cleared'",
            [$invoiceId]
        );
        $total = min($grandTotal, $down + $paidInst + $clearedChecks);
        $this->syncInvoicePaid($invoiceId, $total, $grandTotal);
    }

    private function syncInvoicePaid(int $invoiceId, int $paidAmount, int $grandTotal): void
    {
        $paid = max(0, min($grandTotal, $paidAmount));
        $status = $paid === 0 ? 'unpaid' : ($paid < $grandTotal ? 'partial' : 'paid');
        $this->db->execute(
            'UPDATE invoices SET paid_amount = ?, payment_status = ?, updated_at = ? WHERE id = ?',
            [$paid, $status, gmdate('Y-m-d H:i:s'), $invoiceId]
        );
    }

    /** @param array<string, mixed> $file */
    private function storePrivateCheckImage(array $file): string
    {
        $tmp = (string) $file['tmp_name'];
        $size = is_file($tmp) ? (int) filesize($tmp) : 0;
        if ($size <= 0 || $size > self::MAX_CHECK_IMAGE_BYTES) {
            throw new ValidationException(['image' => ['حجم تصویر چک باید حداکثر ۵ مگابایت باشد.']]);
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmp);
        if (!isset(self::ALLOWED_MIMES[$mime])) {
            throw new ValidationException(['image' => ['فرمت فایل مجاز نیست. تنها JPG، PNG، WebP یا PDF قابل قبول است.']]);
        }
        $dir = $this->rootPath . '/storage/uploads/private/checks';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $name = bin2hex(random_bytes(16)) . '.' . self::ALLOWED_MIMES[$mime];
        $dest = $dir . '/' . $name;
        if (!@move_uploaded_file($tmp, $dest)) {
            $bytes = file_get_contents($tmp);
            if ($bytes === false || file_put_contents($dest, $bytes) === false) {
                throw new ValidationException(['image' => ['ذخیره تصویر چک ممکن نشد.']]);
            }
        }
        @chmod($dest, 0640);
        return $name;
    }

    private function parseDate(string $raw): ?string
    {
        $v = Digits::toLatin(trim($raw));
        if ($v === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return $v;
        }
        $v = str_replace('-', '/', $v);
        if (preg_match('/^(13|14)\d{2}\/\d{1,2}\/\d{1,2}$/', $v)) {
            return Jalali::fromJalali($v);
        }
        return null;
    }
}
