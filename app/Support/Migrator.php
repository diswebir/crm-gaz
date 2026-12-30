<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Database;
use PDO;
use RuntimeException;

/**
 * Web-friendly, idempotent migration runner (no terminal needed on cPanel).
 * Applies database/migrations/*.sql in filename order, one transaction per file.
 */
final class Migrator
{
    public static function migrationsDir(): string
    {
        return \App\Core\Config::basePath() . '/database/migrations';
    }

    /** @return array<int,string> versions applied, e.g. ['0001_core', ...] */
    public static function applied(): array
    {
        self::ensureTable();
        return array_column(Database::all('SELECT version FROM schema_migrations ORDER BY version'), 'version');
    }

    /** @return array<int,string> pending migration basenames */
    public static function pending(): array
    {
        $applied = self::applied();
        $pending = [];
        foreach (self::files() as $version => $path) {
            if (!in_array($version, $applied, true)) {
                $pending[] = $version;
            }
        }
        return $pending;
    }

    /** @return array<int,string> versions applied in this run */
    public static function applyAll(): array
    {
        self::ensureTable();
        $applied = self::applied();
        $done = [];
        foreach (self::files() as $version => $path) {
            if (in_array($version, $applied, true)) {
                continue;
            }
            self::applyFile($version, $path);
            $done[] = $version;
        }
        return $done;
    }

    /** @return array<string,string> version => absolute path */
    private static function files(): array
    {
        $dir = self::migrationsDir();
        if (!is_dir($dir)) {
            throw new RuntimeException('migrations_dir_missing');
        }
        $files = glob($dir . '/*.sql') ?: [];
        sort($files, SORT_STRING);
        $out = [];
        foreach ($files as $file) {
            $out[basename($file, '.sql')] = $file;
        }
        return $out;
    }

    private static function ensureTable(): void
    {
        Database::execute(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                version VARCHAR(150) NOT NULL PRIMARY KEY,
                applied_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    private static function applyFile(string $version, string $path): void
    {
        $sql = (string)file_get_contents($path);
        $statements = self::splitStatements($sql);
        Database::tx(static function (PDO $pdo) use ($version, $statements): void {
            foreach ($statements as $stmt) {
                $pdo->exec($stmt);
            }
            $pdo->prepare('INSERT INTO schema_migrations (version, applied_at) VALUES (?, ?)')
                ->execute([$version, Clock::nowUtcString()]);
        });
    }

    /**
     * Split a .sql file into statements. Safe for this codebase's migrations:
     * no stored procedures/triggers/events and no semicolons inside string literals.
     * @return array<int,string>
     */
    public static function splitStatements(string $sql): array
    {
        $lines = preg_split('/\r?\n/', $sql) ?: [];
        $buffer = '';
        $statements = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '--')) {
                continue;
            }
            $buffer .= $line . "\n";
            if (str_ends_with($trimmed, ';')) {
                $statements[] = trim($buffer);
                $buffer = '';
            }
        }
        $tail = trim($buffer);
        if ($tail !== '') {
            $statements[] = $tail;
        }
        return array_values(array_filter($statements, static fn($s) => trim($s) !== ''));
    }
}
