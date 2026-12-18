<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use Tests\TestCase;

$filter = $argv[1] ?? null;
$start = microtime(true);

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator(__DIR__, FilesystemIterator::SKIP_DOTS)
);

$files = [];
foreach ($iterator as $file) {
    if ($file->isFile() && str_ends_with($file->getFilename(), 'Test.php')) {
        $files[] = $file->getPathname();
    }
}
sort($files);

foreach ($files as $file) {
    require_once $file;
}

$classes = array_values(array_filter(
    get_declared_classes(),
    static fn(string $c): bool => str_starts_with($c, 'Tests\\') && is_subclass_of($c, TestCase::class) && !(new ReflectionClass($c))->isAbstract()
));
sort($classes);

$passed = 0;
$failed = 0;
$totalAssertions = 0;
$failures = [];

foreach ($classes as $class) {
    $ref = new ReflectionClass($class);
    $methods = array_filter(
        $ref->getMethods(ReflectionMethod::IS_PUBLIC),
        static fn(ReflectionMethod $m): bool => str_starts_with($m->getName(), 'test')
    );

    foreach ($methods as $method) {
        $fullName = $class . '::' . $method->getName();
        if ($filter !== null && $filter !== '' && !str_contains($fullName, $filter)) {
            continue;
        }

        /** @var TestCase $instance */
        $instance = $ref->newInstance();
        try {
            $count = $instance->runTestMethod($method->getName());
            $passed++;
            $totalAssertions += $count;
        } catch (Throwable $e) {
            $failed++;
            $failures[] = [$fullName, $e];
        }
    }
}

$elapsed = round((microtime(true) - $start) * 1000, 1);

if ($failures !== []) {
    echo "FAILURES:\n";
    foreach ($failures as $idx => [$name, $e]) {
        echo sprintf(
            "\n%d) %s\n   %s: %s\n   at %s:%d\n",
            $idx + 1,
            $name,
            $e::class,
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        );
    }
    echo "\n";
}

$total = $passed + $failed;
echo sprintf(
    "Tests: %d passed, %d failed, %d total | Assertions: %d | Time: %.1fms\n",
    $passed,
    $failed,
    $total,
    $totalAssertions,
    $elapsed
);

exit($failed === 0 ? 0 : 1);
