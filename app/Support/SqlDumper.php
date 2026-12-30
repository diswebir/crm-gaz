<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Database;

/**
 * Pure-PHP SQL dump (structure + data) for no-terminal cPanel backups (ENH-06).
 * Output is streamed by the caller; memory usage stays flat via chunked reads.
 */
final class SqlDumper
{
    /**
     * @param callable(string):void $write  receives raw SQL text chunks
     * @param callable(string):void|null $progress optional progress callback (table name)
     */
    public static function dump(callable $write, ?callable $progress = null): void
    {
        $db = (string)\App\Core\Config::get('db.name');
        $write("-- CRM Gaz database backup\n");
        $write("-- generated_utc: " . Clock::nowUtcString() . "\n");
        $write("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

        $tables = Database::all('SELECT table_name FROM information_schema.tables WHERE table_schema = ? AND table_type = \'BASE TABLE\' ORDER BY table_name', [$db]);
        foreach ($tables as $row) {
            $table = $row['table_name'] ?? $row['TABLE_NAME'] ?? null;
            if (!$table) {
                continue;
            }
            if ($progress) {
                $progress((string)$table);
            }
            $create = Database::row('SHOW CREATE TABLE `' . str_replace('`', '``', $table) . '`');
            $createStmt = $create ? ($create['Create Table'] ?? null) : null;
            if ($createStmt) {
                $write("DROP TABLE IF EXISTS `{$table}`;\n");
                $write($createStmt . ";\n\n");
            }
            self::dumpRows($table, $write);
        }
        $write("SET FOREIGN_KEY_CHECKS=1;\n");
    }

    private static function dumpRows(string $table, callable $write): void
    {
        $offset = 0;
        $chunk = 200;
        while (true) {
            $rows = Database::all('SELECT * FROM `' . str_replace('`', '``', $table) . '` LIMIT ' . $chunk . ' OFFSET ' . $offset);
            if ($rows === []) {
                break;
            }
            $offset += count($rows);
            $pdo = Database::pdo();
            $columns = array_keys($rows[0]);
            $colList = '`' . implode('`, `', $columns) . '`';
            $values = [];
            foreach ($rows as $r) {
                $escaped = array_map(static function ($v) use ($pdo): string {
                    return $v === null ? 'NULL' : $pdo->quote((string)$v);
                }, array_values($r));
                $values[] = '(' . implode(', ', $escaped) . ')';
            }
            $write('INSERT INTO `' . str_replace('`', '``', $table) . '` (' . $colList . ") VALUES\n" . implode(",\n", $values) . ";\n\n");
            if (count($rows) < $chunk) {
                break;
            }
        }
    }
}
