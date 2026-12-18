<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\JobRepository;

final class QueueWorkerService
{
    public function __construct(
        private readonly JobRepository $jobs,
        private readonly BotNotificationService $bots
    ) {
    }

    /** @return array{processed:int, succeeded:int, failed:int} */
    public function processBatch(int $limit = 20, string $queue = 'default'): array
    {
        $limit = max(1, min(100, $limit));
        $processed = 0;
        $succeeded = 0;
        $failed = 0;

        for ($i = 0; $i < $limit; $i++) {
            $job = $this->jobs->claimNext($queue);
            if ($job === null) {
                break;
            }
            $processed++;
            $id = (int) $job['id'];
            $attempts = (int) $job['attempts'];
            $maxAttempts = (int) $job['max_attempts'];
            $payload = json_decode((string) $job['payload'], true);
            if (!is_array($payload)) {
                $payload = [];
            }

            try {
                $type = (string) $job['job_type'];
                if ($type === 'bot.send_message') {
                    $res = $this->bots->deliverNow(
                        (string) ($payload['provider'] ?? 'bale'),
                        (string) ($payload['chat_id'] ?? ''),
                        (string) ($payload['text'] ?? ''),
                        (string) ($payload['event_type'] ?? 'notification'),
                        $id
                    );
                    if ($res['ok']) {
                        $this->jobs->markDone($id);
                        $succeeded++;
                    } else {
                        $this->jobs->markFailed($id, $attempts, $maxAttempts, (string) ($res['error'] ?? 'Bot error'));
                        $failed++;
                    }
                } else {
                    $this->jobs->markFailed($id, $maxAttempts, $maxAttempts, 'Unknown job_type: ' . $type);
                    $failed++;
                }
            } catch (\Throwable $e) {
                $this->jobs->markFailed($id, $attempts, $maxAttempts, $e->getMessage());
                $failed++;
            }
        }

        return ['processed' => $processed, 'succeeded' => $succeeded, 'failed' => $failed];
    }
}
