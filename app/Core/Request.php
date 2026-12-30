<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Immutable-ish HTTP request wrapper with BASE_PATH stripping and JSON support.
 */
final class Request
{
    private readonly string $method;
    private readonly string $path;

    /** @var array<string, mixed> */
    private readonly array $body;

    /** @var array<string, string> */
    private readonly array $headers;

    /** @var array<string, string> */
    private array $routeParams = [];

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $files
     * @param array<string, mixed> $server
     * @param array<string, string> $cookies
     */
    public function __construct(
        string $method,
        string $uri,
        private readonly array $query = [],
        array $post = [],
        private readonly array $files = [],
        private readonly array $server = [],
        private readonly array $cookies = [],
        ?string $rawBody = null,
        private readonly string $basePath = ''
    ) {
        $this->headers = $this->extractHeaders($server);

        $contentType = strtolower($this->header('content-type', ''));
        if (str_contains($contentType, 'application/json') && $rawBody !== null && trim($rawBody) !== '') {
            $decoded = json_decode($rawBody, true);
            $this->body = is_array($decoded) ? $decoded : $post;
        } else {
            $this->body = $post;
        }

        $upperMethod = strtoupper($method);
        if ($upperMethod === 'POST') {
            $override = strtoupper((string) ($this->body['_method'] ?? $this->header('x-http-method-override', '')));
            if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
                $upperMethod = $override;
            }
        }
        $this->method = $upperMethod;

        $parsedPath = parse_url($uri, PHP_URL_PATH);
        $rawPath = is_string($parsedPath) ? rawurldecode($parsedPath) : '/';
        $this->path = $this->stripBasePath($rawPath, $basePath);
    }

    public static function capture(string $basePath = ''): self
    {
        $rawBody = null;
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $content = file_get_contents('php://input');
            if ($content !== false) {
                $rawBody = $content;
            }
        }

        return new self(
            $method,
            (string) ($_SERVER['REQUEST_URI'] ?? '/'),
            $_GET,
            $_POST,
            $_FILES,
            $_SERVER,
            $_COOKIE,
            $rawBody,
            $basePath
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function basePath(): string
    {
        return $this->basePath;
    }

    public function fullPath(): string
    {
        return ($this->basePath !== '' ? $this->basePath : '') . $this->path;
    }

    public function isHttps(): bool
    {
        $https = strtolower((string) ($this->server['HTTPS'] ?? ''));
        if ($https === 'on' || $https === '1') {
            return true;
        }
        if ((int) ($this->server['SERVER_PORT'] ?? 0) === 443) {
            return true;
        }
        return strtolower($this->header('x-forwarded-proto', '')) === 'https';
    }

    public function query(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->query;
        }
        return $this->query[$key] ?? $default;
    }

    public function input(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return array_merge($this->query, $this->body);
        }
        if (array_key_exists($key, $this->body)) {
            return $this->body[$key];
        }
        return $this->query[$key] ?? $default;
    }

    /** @return array<string, mixed> */
    public function post(): array
    {
        return $this->body;
    }

    /** @return array<string, mixed>|null */
    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;
        return is_array($file) ? $file : null;
    }

    public function cookie(string $key, ?string $default = null): ?string
    {
        return $this->cookies[$key] ?? $default;
    }

    public function header(string $name, string $default = ''): string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function isAjax(): bool
    {
        return strtolower($this->header('x-requested-with')) === 'xmlhttprequest';
    }

    public function wantsJson(): bool
    {
        if (str_starts_with($this->path, '/api/')) {
            return true;
        }
        $accept = strtolower($this->header('accept'));
        return str_contains($accept, 'application/json') && !str_contains($accept, 'text/html');
    }

    public function ip(): string
    {
        $remote = (string) ($this->server['REMOTE_ADDR'] ?? '127.0.0.1');
        return filter_var($remote, FILTER_VALIDATE_IP) !== false ? $remote : '0.0.0.0';
    }

    public function userAgent(): string
    {
        return mb_substr($this->header('user-agent', ''), 0, 255);
    }

    /**
     * Validate a user-supplied local redirect target (P3-T02 open-redirect hardening).
     * Allows same-site absolute paths (optionally with query/fragment) only:
     * rejects protocol-relative ("//host"), backslash tricks ("/\\host"),
     * whitespace/control characters, and URL-encoded variants of the above.
     */
    public function safeLocalPath(string $candidate, string $fallback = '/'): string
    {
        $candidate = trim($candidate);
        if ($candidate === '' || !str_starts_with($candidate, '/')) {
            return $fallback;
        }
        if (str_starts_with($candidate, '//') || str_starts_with($candidate, '/\\') || str_contains($candidate, '\\')) {
            return $fallback;
        }
        if (preg_match('/[\s\x00-\x1F\x7F]/', $candidate) === 1) {
            return $fallback;
        }
        $decoded = rawurldecode($candidate);
        if (str_starts_with($decoded, '//') || str_starts_with($decoded, '/\\') || str_contains($decoded, '\\')) {
            return $fallback;
        }
        return $candidate;
    }

    public function referer(string $fallback = '/'): string
    {
        $referer = $this->header('referer', '');
        if ($referer === '') {
            return $fallback;
        }
        $parsed = parse_url($referer);
        if (!is_array($parsed) || !isset($parsed['path'])) {
            return $fallback;
        }
        // Only allow same-host redirects to prevent open redirects
        $host = strtolower((string) ($this->server['HTTP_HOST'] ?? ''));
        if (isset($parsed['host']) && $host !== '') {
            $refHost = strtolower($parsed['host'] . (isset($parsed['port']) ? ':' . $parsed['port'] : ''));
            if ($refHost !== $host) {
                return $fallback;
            }
        }
        $path = $this->stripBasePath($parsed['path'], $this->basePath);
        // Backslash path tricks ("/\\host") can be normalized to protocol-relative by browsers.
        if (str_contains($path, '\\') || str_starts_with($path, '//')) {
            return $fallback;
        }
        if (!empty($parsed['query'])) {
            $path .= '?' . $parsed['query'];
        }
        return $path;
    }

    /** @param array<string, string> $params */
    public function withRouteParams(array $params): self
    {
        $clone = clone $this;
        $clone->routeParams = $params;
        return $clone;
    }

    public function param(string $name, ?string $default = null): ?string
    {
        return $this->routeParams[$name] ?? $default;
    }

    public function intParam(string $name): int
    {
        $value = $this->routeParams[$name] ?? '';
        return ctype_digit($value) ? (int) $value : 0;
    }

    /** @return array<string, string> */
    private function extractHeaders(array $server): array
    {
        $headers = [];
        foreach ($server as $key => $value) {
            if (!is_string($value) && !is_numeric($value)) {
                continue;
            }
            $strKey = (string) $key;
            if (str_starts_with($strKey, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($strKey, 5)));
                $headers[$name] = (string) $value;
            } elseif (in_array($strKey, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $name = strtolower(str_replace('_', '-', $strKey));
                $headers[$name] = (string) $value;
            }
        }
        return $headers;
    }

    private function stripBasePath(string $path, string $basePath): string
    {
        $normalized = '/' . ltrim($path, '/');
        $base = rtrim($basePath, '/');
        if ($base !== '' && str_starts_with($normalized, $base)) {
            $rest = substr($normalized, strlen($base));
            if ($rest === '' || str_starts_with($rest, '/')) {
                $normalized = $rest === '' ? '/' : $rest;
            }
        }
        if ($normalized !== '/' && str_ends_with($normalized, '/')) {
            $normalized = rtrim($normalized, '/');
        }
        return $normalized;
    }
}
