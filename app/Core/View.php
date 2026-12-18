<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Simple server-side PHP view renderer with layout wrapping and shared globals.
 */
final class View
{
    /** @var array<string, mixed> */
    private array $shared = [];

    /** @var (callable(): array<string, mixed>)|null */
    private $contextProvider = null;

    public function __construct(private readonly string $viewsDir)
    {
    }

    public function share(string $key, mixed $value): void
    {
        $this->shared[$key] = $value;
    }

    /** @param callable(): array<string, mixed> $provider */
    public function setContextProvider(callable $provider): void
    {
        $this->contextProvider = $provider;
    }

    /** @param array<string, mixed> $data */
    public function render(string $template, array $data = [], ?string $layout = 'layouts/app'): string
    {
        $context = $this->shared;
        if ($this->contextProvider !== null) {
            $context = array_merge($context, ($this->contextProvider)());
        }
        $vars = array_merge($context, $data);

        $content = $this->renderFile($template, $vars);
        if ($layout === null || $layout === '') {
            return $content;
        }

        $vars['content'] = $content;
        return $this->renderFile($layout, $vars);
    }

    /** @param array<string, mixed> $data */
    public function partial(string $template, array $data = []): string
    {
        return $this->render($template, $data, null);
    }

    /** @param array<string, mixed> $vars */
    private function renderFile(string $template, array $vars): string
    {
        $clean = ltrim(str_replace(['..', '\\'], ['', '/'], $template), '/');
        $file = rtrim($this->viewsDir, '/\\') . '/' . $clean . '.php';
        if (!is_file($file)) {
            throw new RuntimeException("View template not found: {$template}");
        }

        $view = $this;
        extract($vars, EXTR_SKIP);

        ob_start();
        try {
            include $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }

        return (string) ob_get_clean();
    }
}
