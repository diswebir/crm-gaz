<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Versioned SQL migration runner backed by the schema_migrations table.
 */
final class Migrator
{
    /** @var (callable(string): string)|null */
    private $ddlPreprocessor;

    /** @param (callable(string): string)|null $ddlPreprocessor Optional DDL adapter (used only by test harness) */
    public function __construct(
        private readonly Database $db,
        private readonly string $migrationsDir,
        ?callable $ddlPreprocessor = null
    ) {
        $this->ddlPreprocessor = $ddlPreprocessor;
    }

    public function ensureMigrationsTable(): void
    {
        $sql = <<<'SQL'
CREATE TABLE IF NOT EXISTS `schema_migrations` (
    `version` VARCHAR(100) NOT NULL,
    `applied_at` DATETIME NOT NULL,
    PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL;
        $this->runSqlBatch($sql);
    }

    /** @return string[] */
    public function applied(): array
    {
        $this->ensureMigrationsTable();
        $rows = $this->db->fetchAll('SELECT version FROM schema_migrations ORDER BY version ASC');
        return array_map(static fn(array $r): string => (string) $r['version'], $rows);
    }

    /** @return string[] */
    public function available(): array
    {
        if (!is_dir($this->migrationsDir)) {
            return [];
        }
        $files = glob(rtrim($this->migrationsDir, '/\\') . '/*.sql');
        if ($files === false) {
            return [];
        }
        sort($files);
        return array_map(static fn(string $f): string => basename($f, '.sql'), $files);
    }

    /** @return string[] */
    public function pending(): array
    {
        return array_values(array_diff($this->available(), $this->applied()));
    }

    /**
     * Apply all pending migrations in sorted filename order.
     *
     * @return string[] Newly applied migration versions
     */
    public function migrate(): array
    {
        $this->ensureMigrationsTable();
        $pending = $this->pending();
        $newlyApplied = [];

        foreach ($pending as $version) {
            $file = rtrim($this->migrationsDir, '/\\') . '/' . $version . '.sql';
            $sql = file_get_contents($file);
            if ($sql === false) {
                throw new RuntimeException("Unable to read migration file: {$file}");
            }

            $this->runSqlBatch($sql);

            $this->db->execute(
                'INSERT INTO schema_migrations (version, applied_at) VALUES (:version, :applied_at)',
                ['version' => $version, 'applied_at' => gmdate('Y-m-d H:i:s')]
            );
            $newlyApplied[] = $version;
        }

        return $newlyApplied;
    }

    /**
     * Split a SQL script into individual executable statements, respecting quotes and comments.
     *
     * @return string[]
     */
    public static function splitStatements(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $len = strlen($sql);
        $inSingle = false;
        $inDouble = false;
        $inBacktick = false;

        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            $next = $i + 1 < $len ? $sql[$i + 1] : '';

            if (!$inSingle && !$inDouble && !$inBacktick) {
                // Line comment -- or #
                if (($ch === '-' && $next === '-') || $ch === '#') {
                    while ($i < $len && $sql[$i] !== "\n") {
                        $i++;
                    }
                    continue;
                }
                // Block comment /* ... */
                if ($ch === '/' && $next === '*') {
                    $i += 2;
                    while ($i < $len && !($sql[$i] === '*' && ($i + 1 < $len && $sql[$i + 1] === '/'))) {
                        $i++;
                    }
                    $i++;
                    continue;
                }
            }

            if ($ch === "'" && !$inDouble && !$inBacktick) {
                $escaped = $i > 0 && $sql[$i - 1] === '\\';
                if (!$escaped) {
                    $inSingle = !$inSingle;
                }
            } elseif ($ch === '"' && !$inSingle && !$inBacktick) {
                $escaped = $i > 0 && $sql[$i - 1] === '\\';
                if (!$escaped) {
                    $inDouble = !$inDouble;
                }
            } elseif ($ch === '`' && !$inSingle && !$inDouble) {
                $inBacktick = !$inBacktick;
            } elseif ($ch === ';' && !$inSingle && !$inDouble && !$inBacktick) {
                $trimmed = trim($buffer);
                if ($trimmed !== '') {
                    $statements[] = $trimmed;
                }
                $buffer = '';
                continue;
            }

            $buffer .= $ch;
        }

        $trimmed = trim($buffer);
        if ($trimmed !== '') {
            $statements[] = $trimmed;
        }

        return $statements;
    }

    private function runSqlBatch(string $sql): void
    {
        if ($this->ddlPreprocessor !== null) {
            $sql = ($this->ddlPreprocessor)($sql);
        }

        foreach (self::splitStatements($sql) as $statement) {
            $this->db->exec($statement);
        }
    }
}
