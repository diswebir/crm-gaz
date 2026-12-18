<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class BotLogRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    public function log(string $provider, string $eventType, string $chatId, string $status, ?int $httpStatus, string $preview, ?string $error = null, ?int $jobId = null): int
    {
        $this->db->execute(
            'INSERT INTO bot_logs (provider, event_type, chat_id, status, http_status, message_preview, error_message, job_id, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $provider === 'telegram' ? 'telegram' : 'bale',
                mb_substr($eventType, 0, 80),
                mb_substr($chatId, 0, 100),
                $status === 'sent' ? 'sent' : 'failed',
                $httpStatus,
                mb_substr($preview, 0, 255),
                $error !== null ? mb_substr($error, 0, 2000) : null,
                $jobId,
                gmdate('Y-m-d H:i:s'),
            ]
        );
        return $this->db->lastInsertId();
    }

    /** @return array<int, array<string, mixed>> */
    public function listRecent(int $limit = 50): array
    {
        return $this->db->fetchAll('SELECT * FROM bot_logs ORDER BY id DESC LIMIT ' . max(1, min(200, $limit)));
    }
}
