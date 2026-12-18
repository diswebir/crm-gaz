<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Digits;
use App\Core\Exceptions\NotFoundException;
use App\Core\Request;
use App\Core\Validator;
use App\Repositories\ShippingMethodRepository;

final class ShippingMethodService
{
    public function __construct(
        private readonly ShippingMethodRepository $repo,
        private readonly AuditLogger $audit
    ) {
    }

    /** @return array<int, array<string, mixed>> */
    public function all(): array
    {
        return $this->repo->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function listActive(): array
    {
        return $this->repo->listActive();
    }

    /** @return array<string, mixed> */
    public function findOrFail(int $id): array
    {
        $row = $this->repo->findById($id, false);
        if ($row === null) {
            throw new NotFoundException('روش ارسال مورد نظر یافت نشد.');
        }
        return $row;
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(array $actor, array $data, ?Request $request = null): array
    {
        $clean = $this->validate($data);
        $id = $this->repo->create($clean);
        $created = $this->findOrFail($id);

        $this->audit->log($actor, 'shipping_method.created', 'shipping_method', $id, null, $clean, $request);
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
        $clean = $this->validate($data);
        $this->repo->update($id, $clean);
        $updated = $this->findOrFail($id);

        $this->audit->log($actor, 'shipping_method.updated', 'shipping_method', $id, [
            'name' => $existing['name'],
            'default_fee' => (int) $existing['default_fee'],
            'is_active' => (int) $existing['is_active'],
            'sort_order' => (int) $existing['sort_order'],
        ], $clean, $request);

        return $updated;
    }

    /** @param array<string, mixed> $actor */
    public function toggle(array $actor, int $id, ?Request $request = null): array
    {
        $existing = $this->findOrFail($id);
        $next = (int) $existing['is_active'] === 1 ? 0 : 1;
        $this->repo->update($id, ['is_active' => $next]);
        $updated = $this->findOrFail($id);

        $this->audit->log($actor, 'shipping_method.toggled', 'shipping_method', $id, [
            'is_active' => (int) $existing['is_active'],
        ], ['is_active' => $next], $request);

        return $updated;
    }

    /** @param array<string, mixed> $actor */
    public function softDelete(array $actor, int $id, ?Request $request = null): void
    {
        $existing = $this->findOrFail($id);
        $this->repo->softDelete($id);

        $this->audit->log($actor, 'shipping_method.deleted', 'shipping_method', $id, [
            'name' => $existing['name'],
            'code' => $existing['code'],
        ], ['soft_deleted' => true], $request);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function validate(array $data): array
    {
        $fee = str_replace([',', ' '], '', Digits::toLatin(trim((string) ($data['default_fee'] ?? '0'))));
        if ($fee === '') {
            $fee = '0';
        }
        $sort = Digits::toLatin(trim((string) ($data['sort_order'] ?? '0')));
        if ($sort === '') {
            $sort = '0';
        }

        $input = [
            'name' => Digits::normalizePersianText(trim((string) ($data['name'] ?? ''))),
            'code' => strtolower(Digits::toLatin(trim((string) ($data['code'] ?? '')))),
            'default_fee' => $fee,
            'sort_order' => $sort,
        ];

        Validator::assert($input, [
            'name' => 'required|min:2|max:120',
            'code' => 'max:50|alpha_dash',
            'default_fee' => 'required|integer|min_val:0',
            'sort_order' => 'required|integer|min_val:-9999|max_val:9999',
        ], [
            'name' => 'نام روش ارسال',
            'code' => 'کد انگلیسی',
            'default_fee' => 'هزینه پیش‌فرض',
            'sort_order' => 'ترتیب نمایش',
        ]);

        return [
            'name' => $input['name'],
            'code' => $input['code'] !== '' ? $input['code'] : null,
            'default_fee' => (int) $input['default_fee'],
            'sort_order' => (int) $input['sort_order'],
            'is_active' => isset($data['is_active']) ? (int) ((string) $data['is_active'] !== '0' && $data['is_active'] !== false) : 1,
        ];
    }
}
