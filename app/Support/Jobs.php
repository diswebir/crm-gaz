<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Database;

/**
 * Minimal DB-backed job queue (FR-17) — no daemon, no external broker.
 * Drained opportunistically on web requests (App::run) and via /cron/drain.
 * Retry policy: exponential backoff 2^attempts minutes, max_attempts (default 5) → failed.
 */
final class Jobs
{
    /** Enqueue a job. Caller decides whether the feature is enabled. */
    public static function enqueue(string $type, array $payload): int
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return Database::insert(
            'INSERT INTO jobs (type, payload, attempts, max_attempts, next_attempt_at, status, created_at)
             VALUES (?, ?, 0, 5, ?, \'pending\', ?)',
            [$type, $json === false ? '{}' : $json, Clock::nowUtcString(), Clock::nowUtcString()]
        );
    }

    public static function pendingCount(): int
    {
        return (int)Database::val("SELECT COUNT(*) FROM jobs WHERE status = 'pending'");
    }

    /**
     * Process due jobs.
     *
     * @param callable(string,array):array{ok:bool,error?:string}|null $transport
     *        injected in tests; production uses BotClient::curlTransport via send()
     * @return array{picked:int,sent:int,retried:int,failed:int,errors:array<int,string>}
     */
    public static function drain(int $limit = 3, ?callable $transport = null): array
    {
        $limit = max(1, min(50, $limit));
        $now = Clock::nowUtcString();
        $due = Database::all(
            "SELECT * FROM jobs WHERE status = 'pending' AND next_attempt_at <= ? ORDER BY id ASC LIMIT {$limit}",
            [$now]
        );
        $out = ['picked' => count($due), 'sent' => 0, 'retried' => 0, 'failed' => 0, 'errors' => []];
        $settings = Settings::all();
        foreach ($due as $job) {
            $payload = json_decode((string)$job['payload'], true);
            if (!is_array($payload)) {
                $payload = [];
            }
            $provider = (string)($payload['provider'] ?? ($settings['bot_provider'] ?? 'bale'));
            $result = BotClient::send($provider, $settings, (string)($payload['text'] ?? ''), $transport);
            if ($result['ok']) {
                Database::execute("UPDATE jobs SET status = 'sent' WHERE id = ?", [(int)$job['id']]);
                $out['sent']++;
                continue;
            }
            $attempts = (int)$job['attempts'] + 1;
            $error = mb_substr((string)($result['error'] ?? 'unknown'), 0, 1000);
            if ($attempts >= (int)$job['max_attempts']) {
                Database::execute("UPDATE jobs SET status = 'failed', attempts = ?, last_error = ? WHERE id = ?", [$attempts, $error, (int)$job['id']]);
                $out['failed']++;
                $out['errors'][] = 'job#' . (int)$job['id'] . ': ' . $error;
                Audit::log('bot.job_failed', 'job', (int)$job['id'], ['error' => $error]);
            } else {
                $backoff = (int)(60 * (2 ** $attempts));
                $next = gmdate('Y-m-d H:i:s', time() + $backoff);
                Database::execute("UPDATE jobs SET attempts = ?, next_attempt_at = ?, last_error = ? WHERE id = ?", [$attempts, $next, $error, (int)$job['id']]);
                $out['retried']++;
            }
        }
        return $out;
    }
}
