<?php

declare(strict_types=1);

namespace App\Core;

/**
 * File-backed fixed-window rate limiter safe for shared cPanel hosting (no Redis required).
 */
final class RateLimiter
{
    public function __construct(private readonly string $directory)
    {
        if (!is_dir($this->directory)) {
            @mkdir($this->directory, 0755, true);
        }
    }

    public function hit(string $key, int $decaySeconds = 60): int
    {
        $path = $this->filePath($key);
        $now = time();

        $fp = @fopen($path, 'c+');
        if ($fp === false) {
            return 1;
        }

        try {
            flock($fp, LOCK_EX);
            $raw = stream_get_contents($fp);
            $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;

            if (!is_array($data) || !isset($data['reset_at']) || (int) $data['reset_at'] <= $now) {
                $data = ['count' => 1, 'reset_at' => $now + $decaySeconds];
            } else {
                $data['count'] = ((int) ($data['count'] ?? 0)) + 1;
            }

            rewind($fp);
            ftruncate($fp, 0);
            fwrite($fp, json_encode($data));
            fflush($fp);

            return (int) $data['count'];
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    public function tooManyAttempts(string $key, int $maxAttempts): bool
    {
        return $this->attempts($key) >= $maxAttempts;
    }

    public function attempts(string $key): int
    {
        $data = $this->read($key);
        return $data === null ? 0 : (int) $data['count'];
    }

    public function availableIn(string $key): int
    {
        $data = $this->read($key);
        if ($data === null) {
            return 0;
        }
        return max(0, (int) $data['reset_at'] - time());
    }

    public function clear(string $key): void
    {
        $path = $this->filePath($key);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /** @return array{count:int, reset_at:int}|null */
    private function read(string $key): ?array
    {
        $path = $this->filePath($key);
        if (!is_file($path)) {
            return null;
        }
        $raw = @file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || !isset($data['reset_at']) || (int) $data['reset_at'] <= time()) {
            return null;
        }
        return ['count' => (int) ($data['count'] ?? 0), 'reset_at' => (int) $data['reset_at']];
    }

    private function filePath(string $key): string
    {
        return rtrim($this->directory, '/\\') . '/rl_' . hash('sha256', $key) . '.json';
    }
}
