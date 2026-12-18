<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Digits;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Jalali;
use App\Core\Request;
use App\Repositories\ProductBatchRepository;
use App\Repositories\ProductRepository;

/**
 * Product batch/lot tracking & expiry alert service (ENH-01).
 */
final class ProductBatchService
{
    public function __construct(
        private readonly Database $db,
        private readonly ProductRepository $products,
        private readonly ProductBatchRepository $batches,
        private readonly InventoryService $inventory,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(array $actor, int $productId, array $data, ?Request $request = null): array
    {
        $product = $this->products->findById($productId);
        if ($product === null) {
            throw new NotFoundException('محصول مورد نظر یافت نشد.');
        }

        $code = trim((string) ($data['batch_code'] ?? ''));
        if (mb_strlen($code) < 2 || mb_strlen($code) > 80) {
            throw new ValidationException(['batch_code' => ['کد بچ/سری تولید باید بین ۲ تا ۸۰ کاراکتر باشد.']]);
        }

        $producedRaw = trim((string) ($data['produced_date'] ?? ''));
        $produced = $producedRaw !== '' ? $this->parseDate($producedRaw, 'produced_date', 'تاریخ تولید') : null;

        $expiryRaw = trim((string) ($data['expiry_date'] ?? ''));
        if ($expiryRaw === '') {
            throw new ValidationException(['expiry_date' => ['تاریخ انقضا الزامی است.']]);
        }
        $expiry = $this->parseDate($expiryRaw, 'expiry_date', 'تاریخ انقضا');

        if ($produced !== null && $expiry < $produced) {
            throw new ValidationException(['expiry_date' => ['تاریخ انقضا نمی‌تواند قبل از تاریخ تولید باشد.']]);
        }

        $qty = (int) Digits::toLatin(trim((string) ($data['quantity'] ?? '0')));
        if ($qty < 1) {
            throw new ValidationException(['quantity' => ['تعداد بچ باید حداقل ۱ باشد.']]);
        }

        $notes = trim((string) ($data['notes'] ?? ''));
        $syncStock = in_array((string) ($data['sync_stock'] ?? '0'), ['1', 'true', 'on'], true);

        $batchId = $this->db->writeTransaction(function () use ($actor, $productId, $code, $produced, $expiry, $qty, $notes, $syncStock, $request): int {
            $id = $this->batches->create([
                'product_id' => $productId,
                'batch_code' => $code,
                'produced_date' => $produced,
                'expiry_date' => $expiry,
                'initial_qty' => $qty,
                'remaining_qty' => $qty,
                'notes' => $notes !== '' ? mb_substr($notes, 0, 255) : null,
                'created_by' => (int) $actor['id'],
            ]);
            if ($syncStock) {
                $this->inventory->adjustStock($actor, $productId, $qty, 'restock', 'ورود بچ/سری تولید ' . $code, $request);
            }
            return $id;
        });

        $created = $this->batches->findById($batchId) ?? [];
        $this->audit->log($actor, 'product.batch_created', 'product_batch', $batchId, null, [
            'product_id' => $productId,
            'batch_code' => $code,
            'expiry_date' => $expiry,
            'quantity' => $qty,
            'sync_stock' => $syncStock,
        ], $request);

        return $created;
    }

    /** @param array<string, mixed> $actor */
    public function updateRemaining(array $actor, int $productId, int $batchId, int $remainingQty, bool $syncDelta = false, ?Request $request = null): array
    {
        $batch = $this->batches->findById($batchId);
        if ($batch === null || (int) $batch['product_id'] !== $productId) {
            throw new NotFoundException('بچ مورد نظر یافت نشد.');
        }
        if ($remainingQty < 0) {
            throw new ValidationException(['remaining_qty' => ['موجودی باقی‌مانده بچ نمی‌تواند منفی باشد.']]);
        }

        $old = (int) $batch['remaining_qty'];
        $delta = $remainingQty - $old;

        $this->db->writeTransaction(function () use ($actor, $productId, $batchId, $remainingQty, $syncDelta, $delta, $batch, $request): void {
            $this->batches->updateRemaining($batchId, $remainingQty);
            if ($syncDelta && $delta !== 0) {
                $reason = $delta < 0 ? 'damage' : 'adjustment';
                $this->inventory->adjustStock($actor, $productId, $delta, $reason, 'تعدیل بچ ' . $batch['batch_code'], $request);
            }
        });

        $this->audit->log($actor, 'product.batch_updated', 'product_batch', $batchId, ['remaining_qty' => $old], ['remaining_qty' => $remainingQty, 'sync_delta' => $syncDelta], $request);
        return $this->batches->findById($batchId) ?? [];
    }

    /** @param array<string, mixed> $actor */
    public function delete(array $actor, int $productId, int $batchId, ?Request $request = null): void
    {
        $batch = $this->batches->findById($batchId);
        if ($batch === null || (int) $batch['product_id'] !== $productId) {
            throw new NotFoundException('بچ مورد نظر یافت نشد.');
        }
        $this->batches->softDelete($batchId);
        $this->audit->log($actor, 'product.batch_deleted', 'product_batch', $batchId, ['batch_code' => $batch['batch_code']], ['deleted' => true], $request);
    }

    private function parseDate(string $raw, string $field, string $label): string
    {
        $latin = Digits::toLatin(trim($raw));
        // Accept Jalali (1405/10/15) or ISO Gregorian (2027-01-05)
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $latin) === 1 && (int) substr($latin, 0, 4) >= 1900) {
            return $latin;
        }
        $greg = Jalali::fromJalali($latin);
        if ($greg === null) {
            throw new ValidationException([$field => ["فرمت {$label} نامعتبر است (مثال: 1406/02/15)."]]);
        }
        return $greg;
    }
}
