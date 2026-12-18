<?php

declare(strict_types=1);

namespace App\Core;

/**
 * HTTP response container supporting HTML, JSON, redirects, and binary streams.
 */
final class Response
{
    /** @var array<string, string> */
    private array $headers = [];

    private ?string $filePath = null;

    public function __construct(
        private string $body = '',
        private int $status = 200,
        array $headers = []
    ) {
        foreach ($headers as $name => $value) {
            $this->headers[$name] = (string) $value;
        }
    }

    public static function html(string $html, int $status = 200, array $headers = []): self
    {
        return new self($html, $status, array_merge([
            'Content-Type' => 'text/html; charset=UTF-8',
        ], $headers));
    }

    public static function json(array $payload, int $status = 200, array $headers = []): self
    {
        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return new self($encoded, $status, array_merge([
            'Content-Type' => 'application/json; charset=UTF-8',
        ], $headers));
    }

    public static function apiSuccess(mixed $data = null, string $message = '', int $status = 200): self
    {
        $payload = ['ok' => true, 'data' => $data];
        if ($message !== '') {
            $payload['message'] = $message;
        }
        return self::json($payload, $status);
    }

    public static function apiError(string $code, string $message, int $status = 400, array $fields = []): self
    {
        $error = ['code' => $code, 'message' => $message];
        if ($fields !== []) {
            $error['fields'] = $fields;
        }
        return self::json(['ok' => false, 'error' => $error], $status);
    }

    public static function redirect(string $location, int $status = 302): self
    {
        return new self('', $status, ['Location' => $location]);
    }

    public static function binary(string $bytes, string $contentType, string $disposition = 'inline', ?string $filename = null, array $headers = []): self
    {
        $cd = $disposition;
        if ($filename !== null && $filename !== '') {
            $safe = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) ?? 'download';
            $cd .= '; filename="' . $safe . '"';
        }
        return new self($bytes, 200, array_merge([
            'Content-Type' => $contentType,
            'Content-Length' => (string) strlen($bytes),
            'Content-Disposition' => $cd,
            'X-Content-Type-Options' => 'nosniff',
        ], $headers));
    }

    public static function file(string $path, string $contentType, array $headers = []): self
    {
        $res = new self('', 200, array_merge([
            'Content-Type' => $contentType,
            'Content-Length' => (string) filesize($path),
            'X-Content-Type-Options' => 'nosniff',
        ], $headers));
        $res->filePath = $path;
        return $res;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function filePath(): ?string
    {
        return $this->filePath;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function header(string $name): ?string
    {
        $lower = strtolower($name);
        foreach ($this->headers as $k => $v) {
            if (strtolower($k) === $lower) {
                return $v;
            }
        }
        return null;
    }

    public function withHeader(string $name, string $value): self
    {
        $clone = clone $this;
        // Replace case-insensitively to prevent duplicate headers
        $lower = strtolower($name);
        foreach (array_keys($clone->headers) as $existing) {
            if (strtolower($existing) === $lower) {
                unset($clone->headers[$existing]);
            }
        }
        $clone->headers[$name] = $value;
        return $clone;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value, true);
            }
        }

        if ($this->filePath !== null && is_file($this->filePath)) {
            readfile($this->filePath);
            return;
        }

        echo $this->body;
    }
}
