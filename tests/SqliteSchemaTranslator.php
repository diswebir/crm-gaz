<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Migrator;

/**
 * Test-only translator converting canonical MySQL InnoDB migrations into valid SQLite 3 DDL.
 * Canonical migrations in database/migrations/ remain 100% pure MySQL/MariaDB SQL.
 */
final class SqliteSchemaTranslator
{
    public static function translate(string $mysqlSql): string
    {
        $out = [];
        foreach (Migrator::splitStatements($mysqlSql) as $stmt) {
            if (preg_match('/^CREATE\s+TABLE\s+(IF\s+NOT\s+EXISTS\s+)?`?([a-zA-Z0-9_]+)`?\s*\((.*)\)\s*(.*)$/is', $stmt, $m) === 1) {
                $ifNot = strtoupper(trim($m[1]));
                $table = $m[2];
                $body = $m[3];
                $out[] = self::translateCreateTable($table, $ifNot, $body);
            } elseif (preg_match('/^ALTER\s+TABLE\s+`?([a-zA-Z0-9_]+)`?\s+ADD\s+COLUMN\s+(.+)$/is', $stmt, $am) === 1) {
                $colDef = preg_replace('/\s+AFTER\s+`?[a-zA-Z0-9_]+`?\s*$/i', '', trim($am[2])) ?? trim($am[2]);
                $colDef = self::translateColumnDef($colDef);
                $out[] = "ALTER TABLE `{$am[1]}` ADD COLUMN {$colDef};";
            } elseif (preg_match('/^ALTER\s+TABLE\s+`?([a-zA-Z0-9_]+)`?\s+ADD\s+(?:UNIQUE\s+)?(?:KEY|INDEX)\s+`?([a-zA-Z0-9_]+)`?\s*\(([^)]+)\)$/is', $stmt, $im) === 1) {
                $unique = stripos($stmt, 'UNIQUE') !== false ? 'UNIQUE ' : '';
                $out[] = "CREATE {$unique}INDEX IF NOT EXISTS `{$im[2]}` ON `{$im[1]}` ({$im[3]});";
            } else {
                $out[] = $stmt . ';';
            }
        }
        return implode("\n", $out);
    }

    private static function translateCreateTable(string $table, string $ifNot, string $body): string
    {
        $clauses = self::splitTopLevelCommas($body);
        $autoIncCols = [];
        $columns = [];
        $indexes = [];
        $constraints = [];

        foreach ($clauses as $clause) {
            $trimmed = trim($clause);
            if ($trimmed === '') {
                continue;
            }

            // Detect inline AUTO_INCREMENT column
            if (preg_match('/^`?([a-zA-Z0-9_]+)`?\s+.*\bAUTO_INCREMENT\b/i', $trimmed, $cm) === 1) {
                $colName = $cm[1];
                $autoIncCols[] = $colName;
                $columns[] = "`{$colName}` INTEGER PRIMARY KEY AUTOINCREMENT";
                continue;
            }

            // PRIMARY KEY (...)
            if (preg_match('/^PRIMARY\s+KEY\s*\(([^)]+)\)/i', $trimmed, $pm) === 1) {
                $pkCols = array_map(static fn(string $c): string => trim($c, " \t\n\r`"), explode(',', $pm[1]));
                if (count($pkCols) === 1 && in_array($pkCols[0], $autoIncCols, true)) {
                    // Already attached as INTEGER PRIMARY KEY AUTOINCREMENT
                    continue;
                }
                $constraints[] = $trimmed;
                continue;
            }

            // UNIQUE KEY idx (cols)
            if (preg_match('/^UNIQUE\s+(?:KEY|INDEX)\s+`?[a-zA-Z0-9_]+`?\s*\(([^)]+)\)/i', $trimmed, $um) === 1) {
                $constraints[] = 'UNIQUE (' . $um[1] . ')';
                continue;
            }

            // KEY / INDEX idx (cols)
            if (preg_match('/^(?:KEY|INDEX)\s+`?([a-zA-Z0-9_]+)`?\s*\(([^)]+)\)/i', $trimmed, $im) === 1) {
                $indexes[] = "CREATE INDEX IF NOT EXISTS `{$im[1]}` ON `{$table}` ({$im[2]});";
                continue;
            }

            // CONSTRAINT ... FOREIGN KEY ...
            if (preg_match('/^CONSTRAINT\b/i', $trimmed) === 1 || preg_match('/^FOREIGN\s+KEY\b/i', $trimmed) === 1) {
                $constraints[] = $trimmed;
                continue;
            }

            // Regular column definition
            $columns[] = self::translateColumnDef($trimmed);
        }

        $all = array_merge($columns, $constraints);
        $prefix = $ifNot !== '' ? 'CREATE TABLE IF NOT EXISTS' : 'CREATE TABLE';
        $sql = "{$prefix} `{$table}` (\n    " . implode(",\n    ", $all) . "\n);";

        if ($indexes !== []) {
            $sql .= "\n" . implode("\n", $indexes);
        }

        return $sql;
    }

    private static function translateColumnDef(string $trimmed): string
    {
        $col = $trimmed;
        $col = preg_replace('/\b(?:BIGINT|INT|INTEGER|MEDIUMINT|SMALLINT|TINYINT)(?:\s*\(\d+\))?(?:\s+UNSIGNED)?/i', 'INTEGER', $col) ?? $col;
        $col = preg_replace('/\bENUM\s*\([^)]+\)/i', 'TEXT', $col) ?? $col;
        $col = preg_replace('/\bDECIMAL\s*\([^)]+\)/i', 'NUMERIC', $col) ?? $col;
        $col = preg_replace('/\b(?:VARCHAR|CHAR)\s*\(\d+\)/i', 'TEXT', $col) ?? $col;
        $col = preg_replace('/\b(?:LONGTEXT|MEDIUMTEXT|TINYTEXT|DATETIME|TIMESTAMP|DATE)\b/i', 'TEXT', $col) ?? $col;
        $col = preg_replace('/\bCHARACTER\s+SET\s+[a-zA-Z0-9_]+/i', '', $col) ?? $col;
        $col = preg_replace('/\bCOLLATE\s+[a-zA-Z0-9_]+/i', '', $col) ?? $col;
        $col = preg_replace('/\bON\s+UPDATE\s+CURRENT_TIMESTAMP(?:\(\))?/i', '', $col) ?? $col;
        $col = preg_replace("/\bCOMMENT\s+'(?:[^'\\\\]|\\\\.)*'/i", '', $col) ?? $col;
        return preg_replace('/\s+/', ' ', trim($col)) ?? $col;
    }

    /** @return string[] */
    private static function splitTopLevelCommas(string $body): array
    {
        $parts = [];
        $buf = '';
        $depth = 0;
        $inSingle = false;
        $len = strlen($body);

        for ($i = 0; $i < $len; $i++) {
            $ch = $body[$i];
            if ($ch === "'" && ($i === 0 || $body[$i - 1] !== '\\')) {
                $inSingle = !$inSingle;
            } elseif (!$inSingle) {
                if ($ch === '(') {
                    $depth++;
                } elseif ($ch === ')') {
                    $depth--;
                } elseif ($ch === ',' && $depth === 0) {
                    $parts[] = $buf;
                    $buf = '';
                    continue;
                }
            }
            $buf .= $ch;
        }
        if (trim($buf) !== '') {
            $parts[] = $buf;
        }
        return $parts;
    }
}
