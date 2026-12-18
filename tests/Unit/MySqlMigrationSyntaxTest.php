<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Migrator;
use Tests\TestCase;

final class MySqlMigrationSyntaxTest extends TestCase
{
    public function testAllMigrationsArePureMysqlInnoDbUtf8mb4(): void
    {
        $files = glob(CRM_ROOT . '/database/migrations/*.sql');
        $this->assertNotNull($files);
        $this->assertCount(7, $files);
        sort($files);

        foreach ($files as $file) {
            $sql = file_get_contents($file);
            $this->assertTrue(is_string($sql) && $sql !== '');
            $name = basename($file);

            // Must NOT contain SQLite-isms
            $this->assertStringNotContains('AUTOINCREMENT', $sql, "{$name} must use MySQL AUTO_INCREMENT");
            $this->assertStringNotContains('PRAGMA', $sql, "{$name} must not contain SQLite PRAGMA");
            $this->assertStringNotContains('INSERT OR IGNORE', $sql, "{$name} must not contain SQLite INSERT OR IGNORE");

            $statements = Migrator::splitStatements($sql);
            $this->assertGreaterThan(0, count($statements), "{$name} has no statements");

            foreach ($statements as $stmt) {
                // Balanced parentheses
                $this->assertSame(substr_count($stmt, '('), substr_count($stmt, ')'), "Unbalanced parens in {$name}");

                if (str_starts_with(strtoupper(ltrim($stmt)), 'CREATE TABLE')) {
                    $this->assertStringContains('ENGINE=InnoDB', $stmt, "Missing ENGINE=InnoDB in {$name}");
                    $this->assertStringContains('utf8mb4', $stmt, "Missing utf8mb4 in {$name}");
                    $this->assertStringContains('utf8mb4_unicode_ci', $stmt, "Missing utf8mb4_unicode_ci in {$name}");
                }
            }
        }
    }

    public function testBundledExcelLibrariesAndChartJsExist(): void
    {
        $this->assertTrue(is_file(CRM_ROOT . '/assets/js/chart.min.js'));
        require_once CRM_ROOT . '/vendor/autoload.php';
        $bytes = (string) \Shuchkin\SimpleXLSXGen::fromArray([['کد', 'نام'], ['GZ-1', 'گز پسته']]);
        $this->assertTrue(str_starts_with($bytes, 'PK'));
        $parsed = \Shuchkin\SimpleXLSX::parseData($bytes);
        $this->assertTrue($parsed !== false);
        $this->assertSame('گز پسته', $parsed->rows()[1][1] ?? '');
    }
}
