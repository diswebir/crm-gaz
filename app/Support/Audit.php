<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;

/**
 * Append-only audit log (ENH-05). Never throws — auditing must never break the flow.
 * There is intentionally no update/delete path anywhere in the app.
 */
final class Audit
{
    public static function log(string $action, ?string $entityType = null, mixed $entityId = null, array $meta = []): void
    {
        try {
            Database::execute(
                'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, meta, ip, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [
                    Auth::id(),
                    substr($action, 0, 80),
                    $entityType !== null ? substr($entityType, 0, 50) : null,
                    $entityId !== null ? (string)$entityId : null,
                    $meta === [] ? null : substr((string)json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 4000),
                    Request::ip(),
                    Clock::nowUtcString(),
                ]
            );
        } catch (\Throwable $e) {
            $log = sprintf('[%s] audit_failed %s %s %s' . "\n", Clock::nowUtcString(), $action, (string)$entityId, $e->getMessage());
            @file_put_contents(\App\Core\Config::basePath() . '/storage/logs/audit-fallback.log', $log, FILE_APPEND | LOCK_EX);
        }
    }
}
