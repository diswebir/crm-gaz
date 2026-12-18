<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * MySQL/SQLite-backed asynchronous job queue repository reusing the `jobs` table (ADR-004).
 */
final class JobRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @param array<string, mixed> $payload */
    public function enqueue(string $jobType, array $payload, string $queue = 'default', int $maxAttempts = 3, int $delaySeconds = 0): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $available = gmdate('Y-m-d H:i:s', time() + max(0, $delaySeconds));
        $this->db->execute(
            "INSERT INTO jobs (queue, job_type, payload, status, attempts, max_attempts, available_at, created_at)
             VALUES (?, ?, ?, 'pending', 0, ?, ?, ?)",
            [$queue, $jobType, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), max(1, min(10, $maxAttempts)), $available, $now]
        );
        return $this->db->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function claimNext(string $queue = 'default'): ?array
    {
        return $this->db->writeTransaction(function () use ($queue): ?array {
            $now = gmdate('Y-m-d H:i:s');
            $lock = $this->db->forUpdateClause();
            $row = $this->db->fetchOne(
                "SELECT * FROM jobs
                 WHERE queue = ? AND status = 'pending' AND available_at <= ?
                 ORDER BY id ASC LIMIT 1{$lock}",
                [$queue, $now]
            );
            if ($row === null) {
                return null;
            }
            $this->db->execute(
                "UPDATE jobs SET status = 'processing', attempts = attempts + 1, started_at = ? WHERE id = ?",
                [$now, (int) $row['id']]
            );
            $row['attempts'] = (int) $row['attempts'] + 1;
            $row['status'] = 'processing';
            return $row;
        });
    }

    public function markDone(int $id): void
    {
        $this->db->execute(
            "UPDATE jobs SET status = 'completed', completed_at = ?, last_error = NULL WHERE id = ?",
            [gmdate('Y-m-d H:i:s'), $id]
        );
    }

    public function markFailed(int $id, int $attempts, int $maxAttempts, string $error): void
    {
        $err = mb_substr($error, 0, 1000);
        if ($attempts < $maxAttempts) {
            $backoff = min(3600, 60 * (2 ** max(0, $attempts - 1)));
            $next = gmdate('Y-m-d H:i:s', time() + $backoff);
            $this->db->execute(
                "UPDATE jobs SET status = 'pending', available_at = ?, last_error = ? WHERE id = ?",
                [$next, $err, $id]
            );
            return;
        }
        $this->db->execute(
            "UPDATE jobs SET status = 'failed', completed_at = ?, last_error = ? WHERE id = ?",
            [gmdate('Y-m-d H:i:s'), $err, $id]
        );
    }

    public function retry(int $id): bool
    {
        return $this->db->execute(
            "UPDATE jobs SET status = 'pending', attempts = 0, available_at = ?, last_error = NULL, completed_at = NULL WHERE id = ? AND status = 'failed'",
            [gmdate('Y-m-d H:i:s'), $id]
        ) > 0;
    }

    /** @return array<int, array<string, mixed>> */
    public function listRecent(int $limit = 100): array
    {
        return $this->db->fetchAll('SELECT * FROM jobs ORDER BY id DESC LIMIT ' . max(1, min(300, $limit)));
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        $rows = $this->db->fetchAll('SELECT status, COUNT(*) AS cnt FROM jobs GROUP BY status');
        $out = ['pending' => 0, 'processing' => 0, 'completed' => 0, 'failed' => 0];
        foreach ($rows as $r) {
            $out[(string) $r['status']] = (int) $r['cnt'];
        }
        return $out;
    }
}
