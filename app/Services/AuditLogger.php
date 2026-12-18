<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Logger;
use App\Core\Request;
use App\Repositories\AuditLogRepository;

/**
 * Immutable audit trail writer that redacts secrets before persistence (ENH-05).
 */
final class AuditLogger
{
    public function __construct(private readonly AuditLogRepository $repo)
    {
    }

    /**
     * @param array<string, mixed>|null $actor
     * @param array<string, mixed>|null $old
     * @param array<string, mixed>|null $new
     */
    public function log(
        ?array $actor,
        string $action,
        string $entityType,
        ?int $entityId = null,
        ?array $old = null,
        ?array $new = null,
        ?Request $request = null
    ): int {
        $oldJson = $old !== null
            ? json_encode(Logger::redact($old), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : null;
        $newJson = $new !== null
            ? json_encode(Logger::redact($new), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : null;

        return $this->repo->insert([
            'actor_user_id' => isset($actor['id']) ? (int) $actor['id'] : null,
            'actor_name_snapshot' => isset($actor['full_name']) ? (string) $actor['full_name'] : null,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_values' => $oldJson,
            'new_values' => $newJson,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
        ]);
    }
}
