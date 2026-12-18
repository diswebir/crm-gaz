<?php

declare(strict_types=1);

namespace Tests;

use RuntimeException;
use Throwable;

final class AssertionFailed extends RuntimeException
{
}

abstract class TestCase
{
    private int $assertions = 0;

    /** @var string[] */
    private array $tempDirs = [];

    protected function setUp(): void
    {
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->tempDirs) as $dir) {
            $this->removeDir($dir);
        }
        $this->tempDirs = [];
    }

    public function runTestMethod(string $method): int
    {
        $this->assertions = 0;
        $this->setUp();
        try {
            $this->{$method}();
        } finally {
            $this->tearDown();
        }
        return $this->assertions;
    }

    protected function createTempDir(string $prefix = 'crm_test_'): string
    {
        $dir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . $prefix . bin2hex(random_bytes(6));
        mkdir($dir, 0755, true);
        $this->tempDirs[] = $dir;
        return $dir;
    }

    protected function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }

    protected function fail(string $message): never
    {
        throw new AssertionFailed($message);
    }

    protected function assertTrue(mixed $condition, string $message = ''): void
    {
        $this->assertions++;
        if ($condition !== true) {
            $this->fail($message !== '' ? $message : 'Failed asserting that value is true: ' . var_export($condition, true));
        }
    }

    protected function assertFalse(mixed $condition, string $message = ''): void
    {
        $this->assertions++;
        if ($condition !== false) {
            $this->fail($message !== '' ? $message : 'Failed asserting that value is false: ' . var_export($condition, true));
        }
    }

    protected function assertNull(mixed $value, string $message = ''): void
    {
        $this->assertions++;
        if ($value !== null) {
            $this->fail($message !== '' ? $message : 'Failed asserting that value is null: ' . var_export($value, true));
        }
    }

    protected function assertNotNull(mixed $value, string $message = ''): void
    {
        $this->assertions++;
        if ($value === null) {
            $this->fail($message !== '' ? $message : 'Failed asserting that value is not null.');
        }
    }

    protected function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $this->fail(
                ($message !== '' ? $message . ' — ' : '')
                . 'Expected ' . var_export($expected, true)
                . ', got ' . var_export($actual, true)
            );
        }
    }

    protected function assertNotSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected === $actual) {
            $this->fail(
                ($message !== '' ? $message . ' — ' : '')
                . 'Failed asserting that two values are not identical: ' . var_export($actual, true)
            );
        }
    }

    protected function assertEquals(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected != $actual) {
            $this->fail(
                ($message !== '' ? $message . ' — ' : '')
                . 'Expected ' . var_export($expected, true)
                . ', got ' . var_export($actual, true)
            );
        }
    }

    protected function assertGreaterThan(int|float $expected, int|float $actual, string $message = ''): void
    {
        $this->assertions++;
        if (!($actual > $expected)) {
            $this->fail(($message !== '' ? $message . ' — ' : '') . "Expected {$actual} > {$expected}");
        }
    }

    /** @param array<mixed> $haystack */
    protected function assertCount(int $expected, array|\Countable $haystack, string $message = ''): void
    {
        $this->assertions++;
        $actual = count($haystack);
        if ($actual !== $expected) {
            $this->fail(($message !== '' ? $message . ' — ' : '') . "Expected count {$expected}, got {$actual}");
        }
    }

    /** @param array<mixed> $array */
    protected function assertArrayHasKey(string|int $key, array $array, string $message = ''): void
    {
        $this->assertions++;
        if (!array_key_exists($key, $array)) {
            $this->fail(($message !== '' ? $message . ' — ' : '') . "Failed asserting that array has key '{$key}'");
        }
    }

    /** @param array<mixed> $array */
    protected function assertArrayNotHasKey(string|int $key, array $array, string $message = ''): void
    {
        $this->assertions++;
        if (array_key_exists($key, $array)) {
            $this->fail(($message !== '' ? $message . ' — ' : '') . "Failed asserting that array does not have key '{$key}'");
        }
    }

    protected function assertStringContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            $this->fail(($message !== '' ? $message . ' — ' : '') . "Failed asserting that '{$haystack}' contains '{$needle}'");
        }
    }

    protected function assertStringNotContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertions++;
        if (str_contains($haystack, $needle)) {
            $this->fail(($message !== '' ? $message . ' — ' : '') . "Failed asserting that string does not contain '{$needle}'");
        }
    }

    /** @param array<mixed> $haystack */
    protected function assertContains(mixed $needle, array $haystack, string $message = ''): void
    {
        $this->assertions++;
        if (!in_array($needle, $haystack, true)) {
            $this->fail(($message !== '' ? $message . ' — ' : '') . 'Failed asserting that array contains ' . var_export($needle, true));
        }
    }

    protected function assertMatchesRegularExpression(string $pattern, string $subject, string $message = ''): void
    {
        $this->assertions++;
        if (preg_match($pattern, $subject) !== 1) {
            $this->fail(($message !== '' ? $message . ' — ' : '') . "Failed asserting that '{$subject}' matches {$pattern}");
        }
    }

    /**
     * @template T of Throwable
     * @param class-string<T> $class
     * @return T
     */
    protected function assertThrows(string $class, callable $fn, string $message = ''): Throwable
    {
        $this->assertions++;
        try {
            $fn();
        } catch (Throwable $e) {
            if ($e instanceof $class) {
                return $e;
            }
            $this->fail(
                ($message !== '' ? $message . ' — ' : '')
                . "Expected exception {$class}, got " . $e::class . ': ' . $e->getMessage()
            );
        }
        $this->fail(($message !== '' ? $message . ' — ' : '') . "Expected exception {$class} was not thrown.");
    }
}
