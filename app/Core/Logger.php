<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Daily structured file logger with automatic secret redaction.
 */
final class Logger
{
    private const REDACTED_KEYS = [
        'password',
        'password_hash',
        'password_confirmation',
        'current_password',
        'app_key',
        'key',
        'token',
        'api_key',
        'bot_token',
        'cron_token',
        'secret',
        'authorization',
        '_token',
    ];

    public function __construct(private readonly string $logDir)
    {
        if (!is_dir($this->logDir)) {
            @mkdir($this->logDir, 0755, true);
        }
    }

    /** @param array<string, mixed> $context */
    public function info(string $message, array $context = []): void
    {
        $this->write('INFO', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function warning(string $message, array $context = []): void
    {
        $this->write('WARNING', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function error(string $message, array $context = []): void
    {
        $this->write('ERROR', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function write(string $level, string $message, array $context = []): void
    {
        $date = gmdate('Y-m-d');
        $timestamp = gmdate('Y-m-d\TH:i:s\Z');
        $safeContext = self::redact($context);
        $line = sprintf(
            "[%s] %s: %s%s\n",
            $timestamp,
            strtoupper($level),
            $message,
            $safeContext !== [] ? ' ' . json_encode($safeContext, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : ''
        );

        @file_put_contents(rtrim($this->logDir, '/\\') . "/app-{$date}.log", $line, FILE_APPEND | LOCK_EX);
    }

    /**
     * Recursively mask sensitive keys before persisting to logs or audit trails.
     *
     * @param array<mixed> $data
     * @return array<mixed>
     */
    public static function redact(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            $lower = is_string($k) ? strtolower($k) : '';
            $isSensitive = false;
            if ($lower !== '') {
                foreach (self::REDACTED_KEYS as $needle) {
                    if ($lower === $needle || str_ends_with($lower, '_' . $needle)) {
                        $isSensitive = true;
                        break;
                    }
                }
            }

            if ($isSensitive) {
                $out[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $out[$k] = self::redact($v);
            } else {
                $out[$k] = $v;
            }
        }
        return $out;
    }
}
