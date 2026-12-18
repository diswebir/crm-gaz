<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Digits;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Jalali;
use App\Core\Request;
use App\Policies\AuthorizationService;
use App\Policies\CustomerPolicy;
use App\Repositories\CustomerRepository;
use App\Repositories\FollowupRepository;

final class FollowupService
{
    public function __construct(
        private readonly FollowupRepository $followups,
        private readonly CustomerRepository $customers,
        private readonly AuthorizationService $authz,
        private readonly CustomerPolicy $customerPolicy,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public function list(array $actor, array $filters = []): array
    {
        return $this->followups->list($filters, $this->authz->customerScope($actor));
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(array $actor, int $customerId, array $data, ?Request $request = null): array
    {
        $customer = $this->customers->findById($customerId, null);
        if ($customer === null || !$this->customerPolicy->canView($actor, $customer)) {
            throw new NotFoundException('مشتری مورد نظر یافت نشد.');
        }

        $title = trim((string) ($data['title'] ?? ''));
        $type = trim((string) ($data['followup_type'] ?? 'call'));
        if (!array_key_exists($type, FollowupRepository::TYPES)) {
            $type = 'call';
        }
        $dueRaw = Digits::toLatin(trim((string) ($data['due_date'] ?? $data['due_at'] ?? '')));
        $timeRaw = Digits::toLatin(trim((string) ($data['due_time'] ?? '10:00')));
        if (!preg_match('/^\d{1,2}:\d{2}$/', $timeRaw)) {
            $timeRaw = '10:00';
        }

        $dueGreg = null;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueRaw)) {
            $dueGreg = $dueRaw;
        } else {
            $norm = str_replace('-', '/', $dueRaw);
            if (preg_match('/^(13|14)\d{2}\/\d{1,2}\/\d{1,2}$/', $norm)) {
                $dueGreg = Jalali::fromJalali($norm);
            }
        }

        $errors = [];
        if ($title === '' || mb_strlen($title) > 190) {
            $errors['title'][] = 'عنوان پیگیری الزامی است (حداکثر ۱۹۰ کاراکتر).';
        }
        if ($dueGreg === null) {
            $errors['due_date'][] = 'تاریخ سررسید معتبر نیست (مثال: 1405/10/05).';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $dt = new \DateTimeImmutable($dueGreg . ' ' . $timeRaw . ':00', new \DateTimeZone('Asia/Tehran'));
        $dueUtc = $dt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');

        $assignedTo = $this->authz->can($actor, 'customers.view_all') && !empty($data['assigned_to'])
            ? (int) $data['assigned_to']
            : (int) ($customer['assigned_to'] ?: $actor['id']);

        $id = $this->followups->create([
            'customer_id' => $customerId,
            'assigned_to' => $assignedTo,
            'created_by' => (int) $actor['id'],
            'followup_type' => $type,
            'title' => $title,
            'notes' => trim((string) ($data['notes'] ?? '')),
            'due_at' => $dueUtc,
        ]);
        $row = $this->followups->findById($id, null);
        $this->audit->log($actor, 'followup.created', 'followup', $id, null, ['customer_id' => $customerId, 'title' => $title], $request);
        return $row ?? [];
    }

    /** @param array<string, mixed> $actor */
    public function complete(array $actor, int $id, ?string $outcome = null, ?Request $request = null): int
    {
        $row = $this->followups->findById($id, $this->authz->customerScope($actor));
        if ($row === null) {
            throw new NotFoundException('پیگیری مورد نظر یافت نشد.');
        }
        $this->followups->markDone($id, $outcome);
        $this->audit->log($actor, 'followup.completed', 'followup', $id, null, ['outcome' => $outcome], $request);
        return (int) $row['customer_id'];
    }

    /** @param array<string, mixed> $actor */
    public function delete(array $actor, int $id, ?Request $request = null): int
    {
        $row = $this->followups->findById($id, $this->authz->customerScope($actor));
        if ($row === null) {
            throw new NotFoundException('پیگیری مورد نظر یافت نشد.');
        }
        $this->followups->softDelete($id);
        $this->audit->log($actor, 'followup.deleted', 'followup', $id, ['title' => $row['title']], null, $request);
        return (int) $row['customer_id'];
    }
}
