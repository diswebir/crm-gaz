<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Digits;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Request;
use App\Core\Validator;
use App\Repositories\InventoryMovementRepository;
use App\Repositories\ProductRepository;

final class ProductService
{
    public const GAZ_TYPES = ['لقمه‌ای', 'آردی', 'انگبینی', 'بدون قند', 'کادویی', 'سایر'];
    public const NUT_TYPES = ['پسته', 'بادام', 'فندق', 'ترکیبی', 'ساده (بدون مغز)', 'سایر'];

    public function __construct(
        private readonly Database $db,
        private readonly ProductRepository $products,
        private readonly InventoryMovementRepository $movements,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * Resolve effective unit price for a sales channel.
     * Falls back to price_retail when channel-specific price is 0.
     *
     * @param array<string, mixed> $product
     */
    public static function priceForChannel(array $product, string $channel): int
    {
        $retail = max(0, (int) ($product['price_retail'] ?? 0));
        return match ($channel) {
            'online' => ((int) ($product['price_online'] ?? 0)) > 0 ? (int) $product['price_online'] : $retail,
            'b2b' => ((int) ($product['price_wholesale'] ?? 0)) > 0 ? (int) $product['price_wholesale'] : $retail,
            default => $retail,
        };
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{items:array<int, array<string, mixed>>, total:int, page:int, per_page:int, last_page:int}
     */
    public function list(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        return $this->products->paginate($filters, $page, $perPage);
    }

    /** @return array<string, mixed> */
    public function findOrFail(int $id): array
    {
        $product = $this->products->findById($id, false);
        if ($product === null) {
            throw new NotFoundException('محصول مورد نظر یافت نشد.');
        }
        return $product;
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(array $actor, array $data, ?Request $request = null): array
    {
        $clean = $this->validatePayload($data, isUpdate: false);

        if ($this->products->findBySku((string) $clean['sku']) !== null) {
            throw new ValidationException(['sku' => ['این کد کالا (SKU) قبلاً برای محصول دیگری ثبت شده است.']]);
        }

        $id = $this->db->writeTransaction(function () use ($clean, $actor): int {
            $newId = $this->products->create($clean);
            if ((int) $clean['stock_qty'] > 0) {
                $this->movements->insert([
                    'product_id' => $newId,
                    'change_qty' => (int) $clean['stock_qty'],
                    'qty_before' => 0,
                    'qty_after' => (int) $clean['stock_qty'],
                    'reason' => 'initial',
                    'reference_type' => 'product',
                    'reference_id' => $newId,
                    'note' => 'ثبت موجودی اولیه محصول',
                    'created_by' => isset($actor['id']) ? (int) $actor['id'] : null,
                ]);
            }
            return $newId;
        });

        $created = $this->findOrFail($id);
        $this->audit->log($actor, 'product.created', 'product', $id, null, [
            'sku' => $created['sku'],
            'name' => $created['name'],
            'price_retail' => (int) $created['price_retail'],
            'price_online' => (int) $created['price_online'],
            'price_wholesale' => (int) $created['price_wholesale'],
            'stock_qty' => (int) $created['stock_qty'],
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
        $existing = $this->findOrFail($id);
        $clean = $this->validatePayload($data, isUpdate: true);

        if ($this->products->findBySku((string) $clean['sku'], $id) !== null) {
            throw new ValidationException(['sku' => ['این کد کالا (SKU) قبلاً برای محصول دیگری ثبت شده است.']]);
        }

        unset($clean['stock_qty']);
        $this->products->update($id, $clean);
        $updated = $this->findOrFail($id);

        $this->audit->log($actor, 'product.updated', 'product', $id, [
            'sku' => $existing['sku'],
            'name' => $existing['name'],
            'price_retail' => (int) $existing['price_retail'],
            'price_online' => (int) $existing['price_online'],
            'price_wholesale' => (int) $existing['price_wholesale'],
            'is_active' => (int) $existing['is_active'],
        ], [
            'sku' => $updated['sku'],
            'name' => $updated['name'],
            'price_retail' => (int) $updated['price_retail'],
            'price_online' => (int) $updated['price_online'],
            'price_wholesale' => (int) $updated['price_wholesale'],
            'is_active' => (int) $updated['is_active'],
        ], $request);

        return $updated;
    }

    /** @param array<string, mixed> $actor */
    public function softDelete(array $actor, int $id, ?Request $request = null): void
    {
        $existing = $this->findOrFail($id);
        $this->products->softDelete($id);

        $this->audit->log($actor, 'product.deleted', 'product', $id, [
            'sku' => $existing['sku'],
            'name' => $existing['name'],
            'stock_qty' => (int) $existing['stock_qty'],
        ], ['soft_deleted' => true], $request);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function validatePayload(array $data, bool $isUpdate): array
    {
        $stripSep = static fn(mixed $v): string => str_replace([',', ' '], '', Digits::toLatin(trim((string) ($v ?? ''))));

        $input = [
            'sku' => strtoupper(Digits::toLatin(trim((string) ($data['sku'] ?? '')))),
            'name' => Digits::normalizePersianText(trim((string) ($data['name'] ?? ''))),
            'description' => trim((string) ($data['description'] ?? '')),
            'unit' => Digits::normalizePersianText(trim((string) ($data['unit'] ?? 'بسته'))),
            'price_retail' => $stripSep($data['price_retail'] ?? ''),
            'price_online' => $stripSep($data['price_online'] ?? '0'),
            'price_wholesale' => $stripSep($data['price_wholesale'] ?? '0'),
            'low_stock_threshold' => $stripSep($data['low_stock_threshold'] ?? '10'),
            'gaz_type' => trim((string) ($data['gaz_type'] ?? '')),
            'nut_type' => trim((string) ($data['nut_type'] ?? '')),
            'nut_percentage' => $stripSep($data['nut_percentage'] ?? ''),
            'weight_grams' => $stripSep($data['weight_grams'] ?? ''),
            'packaging_type' => Digits::normalizePersianText(trim((string) ($data['packaging_type'] ?? ''))),
        ];
        if ($input['price_online'] === '') {
            $input['price_online'] = '0';
        }
        if ($input['price_wholesale'] === '') {
            $input['price_wholesale'] = '0';
        }
        if ($input['low_stock_threshold'] === '') {
            $input['low_stock_threshold'] = '10';
        }
        if ($input['unit'] === '') {
            $input['unit'] = 'بسته';
        }

        $rules = [
            'sku' => 'required|min:1|max:64|alpha_dash',
            'name' => 'required|min:2|max:190',
            'unit' => 'required|max:40',
            'price_retail' => 'required|integer|min_val:0',
            'price_online' => 'required|integer|min_val:0',
            'price_wholesale' => 'required|integer|min_val:0',
            'low_stock_threshold' => 'required|integer|min_val:0|max_val:1000000',
            'nut_percentage' => 'integer|min_val:0|max_val:100',
            'weight_grams' => 'integer|min_val:1|max_val:1000000',
            'packaging_type' => 'max:60',
            'gaz_type' => 'max:50',
            'nut_type' => 'max:50',
        ];

        if (!$isUpdate) {
            $input['stock_qty'] = $stripSep($data['stock_qty'] ?? '0');
            if ($input['stock_qty'] === '') {
                $input['stock_qty'] = '0';
            }
            $rules['stock_qty'] = 'required|integer|min_val:0|max_val:10000000';
        }

        Validator::assert($input, $rules, [
            'sku' => 'کد کالا (SKU)',
            'name' => 'نام محصول',
            'unit' => 'واحد',
            'price_retail' => 'قیمت فروش حضوری',
            'price_online' => 'قیمت فروش اینترنتی',
            'price_wholesale' => 'قیمت عمده/سازمانی',
            'stock_qty' => 'موجودی اولیه',
            'low_stock_threshold' => 'حداقل هشدار موجودی',
            'nut_percentage' => 'درصد مغز',
            'weight_grams' => 'وزن (گرم)',
            'packaging_type' => 'نوع بسته‌بندی',
        ]);

        if ($input['gaz_type'] !== '' && !in_array($input['gaz_type'], self::GAZ_TYPES, true)) {
            throw new ValidationException(['gaz_type' => ['نوع گز انتخاب‌شده معتبر نیست.']]);
        }

        return [
            'sku' => $input['sku'],
            'name' => $input['name'],
            'description' => $input['description'] !== '' ? $input['description'] : null,
            'unit' => $input['unit'],
            'price_retail' => (int) $input['price_retail'],
            'price_online' => (int) $input['price_online'],
            'price_wholesale' => (int) $input['price_wholesale'],
            'stock_qty' => !$isUpdate ? (int) $input['stock_qty'] : 0,
            'low_stock_threshold' => (int) $input['low_stock_threshold'],
            'gaz_type' => $input['gaz_type'] !== '' ? $input['gaz_type'] : null,
            'nut_type' => $input['nut_type'] !== '' ? $input['nut_type'] : null,
            'nut_percentage' => $input['nut_percentage'] !== '' ? (int) $input['nut_percentage'] : null,
            'weight_grams' => $input['weight_grams'] !== '' ? (int) $input['weight_grams'] : null,
            'packaging_type' => $input['packaging_type'] !== '' ? $input['packaging_type'] : null,
            'is_active' => isset($data['is_active']) ? (int) ((string) $data['is_active'] !== '0' && $data['is_active'] !== false) : 1,
        ];
    }
}
