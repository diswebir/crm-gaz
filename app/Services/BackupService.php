<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Request;

/**
 * Pure-PHP SQL backup & restore service (zero mysqldump/exec, shared-cPanel compatible, ENH-06).
 */
final class BackupService
{
    private const HEADER_MARKER = '-- CRM-GAZ BACKUP V1';
    private const SAFE_NAME_REGEX = '/^backup-\d{8}-\d{6}-[a-f0-9]{6}\.sql$/';
    private const MAX_RESTORE_BYTES = 50 * 1024 * 1024;

    public function __construct(
        private readonly string $rootPath,
        private readonly Database $db,
        private readonly AuditLogger $audit
    ) {
    }

    /** @return array<int, array{filename:string, size:int, created_at:int}> */
    public function listBackups(): array
    {
        $dir = $this->backupDir();
        $files = glob($dir . '/backup-*.sql') ?: [];
        $list = [];
        foreach ($files as $f) {
            $base = basename($f);
            if (!preg_match(self::SAFE_NAME_REGEX, $base)) {
                continue;
            }
            $list[] = [
                'filename' => $base,
                'size' => (int) filesize($f),
                'created_at' => (int) filemtime($f),
            ];
        }
        usort($list, static fn(array $a, array $b): int => $b['created_at'] <=> $a['created_at']);
        return $list;
    }

    /**
     * @param array<string, mixed> $actor
     * @return array{filename:string, size:int}
     */
    public function createBackup(array $actor, ?Request $request = null): array
    {
        $dir = $this->backupDir();
        $filename = 'backup-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.sql';
        $path = $dir . '/' . $filename;
        $pdo = $this->db->pdo();
        $isMysql = $this->db->isMysql();

        $fp = fopen($path, 'wb');
        if ($fp === false) {
            throw new \RuntimeException('امکان ایجاد فایل پشتیبان وجود ندارد.');
        }

        fwrite($fp, self::HEADER_MARKER . "\n");
        fwrite($fp, '-- Generated UTC: ' . gmdate('Y-m-d H:i:s') . "\n");
        fwrite($fp, '-- Driver: ' . $this->db->driver() . "\n\n");
        fwrite($fp, $isMysql ? "SET FOREIGN_KEY_CHECKS=0;\n" : "PRAGMA foreign_keys=OFF;\n");

        $tables = $this->listTables();
        foreach ($tables as $table) {
            if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
                continue;
            }
            $qTable = "`{$table}`";
            fwrite($fp, "\n-- Table: {$table}\n");
            fwrite($fp, "DELETE FROM {$qTable};\n");

            $stmt = $pdo->query("SELECT * FROM {$qTable}");
            if ($stmt === false) {
                continue;
            }
            while (($row = $stmt->fetch(\PDO::FETCH_ASSOC)) !== false) {
                $cols = array_map(static fn(string $c): string => "`{$c}`", array_keys($row));
                $vals = [];
                foreach ($row as $v) {
                    if ($v === null) {
                        $vals[] = 'NULL';
                    } elseif (is_int($v) || is_float($v)) {
                        $vals[] = (string) $v;
                    } else {
                        $vals[] = $pdo->quote((string) $v);
                    }
                }
                fwrite($fp, 'INSERT INTO ' . $qTable . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ");\n");
            }
        }

        fwrite($fp, "\n" . ($isMysql ? "SET FOREIGN_KEY_CHECKS=1;\n" : "PRAGMA foreign_keys=ON;\n"));
        fclose($fp);
        @chmod($path, 0640);

        $size = (int) filesize($path);
        $this->audit->log($actor, 'backup.created', 'backup', null, null, ['filename' => $filename, 'size' => $size], $request);
        return ['filename' => $filename, 'size' => $size];
    }

    public function resolveDownloadPath(string $filename): string
    {
        if (!preg_match(self::SAFE_NAME_REGEX, $filename)) {
            throw new NotFoundException('فایل پشتیبان یافت نشد.');
        }
        $path = $this->backupDir() . '/' . $filename;
        if (!is_file($path)) {
            throw new NotFoundException('فایل پشتیبان یافت نشد.');
        }
        return $path;
    }

    /** @param array<string, mixed> $actor */
    public function deleteBackup(array $actor, string $filename, ?Request $request = null): void
    {
        $path = $this->resolveDownloadPath($filename);
        @unlink($path);
        $this->audit->log($actor, 'backup.deleted', 'backup', null, ['filename' => $filename], null, $request);
    }

    /**
     * Restore a verified CRM-GAZ SQL backup file (DELETE + INSERT statements only).
     *
     * @param array<string, mixed> $actor
     */
    public function restoreBackup(array $actor, string $filename, ?Request $request = null): int
    {
        $path = $this->resolveDownloadPath($filename);
        $size = (int) filesize($path);
        if ($size <= 0 || $size > self::MAX_RESTORE_BYTES) {
            throw new ValidationException(['backup' => ['حجم فایل پشتیبان مجاز نیست.']]);
        }
        $sql = (string) file_get_contents($path);
        if (!str_starts_with($sql, self::HEADER_MARKER)) {
            throw new ValidationException(['backup' => ['امضای فایل پشتیبان معتبر نیست.']]);
        }

        $pdo = $this->db->pdo();
        $isMysql = $this->db->isMysql();
        $statements = $this->splitSqlStatements($sql);
        $executed = 0;

        $pdo->exec($isMysql ? 'SET FOREIGN_KEY_CHECKS=0' : 'PRAGMA foreign_keys=OFF');
        try {
            $this->db->transaction(function () use ($pdo, $statements, &$executed): void {
                foreach ($statements as $trim) {
                    if ($trim === '' || str_starts_with($trim, '--') || str_starts_with($trim, 'SET ') || str_starts_with($trim, 'PRAGMA ')) {
                        continue;
                    }
                    if (!preg_match('/^(DELETE FROM `[a-zA-Z0-9_]+`|INSERT INTO `[a-zA-Z0-9_]+` \()/i', $trim)) {
                        throw new ValidationException(['backup' => ['دستور غیرمجاز در فایل پشتیبان شناسایی شد.']]);
                    }
                    $pdo->exec($trim);
                    $executed++;
                }
            });
        } finally {
            $pdo->exec($isMysql ? 'SET FOREIGN_KEY_CHECKS=1' : 'PRAGMA foreign_keys=ON');
        }

        $this->audit->log($actor, 'backup.restored', 'backup', null, null, ['filename' => $filename, 'statements' => $executed], $request);
        return $executed;
    }

    /** @return string[] */
    private function splitSqlStatements(string $sql): array
    {
        $stmts = [];
        $buf = '';
        $inQuote = false;
        $len = strlen($sql);
        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            if (!$inQuote && $ch === '-' && ($sql[$i + 1] ?? '') === '-') {
                while ($i < $len && $sql[$i] !== "\n") {
                    $i++;
                }
                continue;
            }
            if ($ch === "'") {
                $buf .= $ch;
                if ($inQuote) {
                    if (($sql[$i + 1] ?? '') === "'") {
                        $buf .= "'";
                        $i++;
                    } else {
                        $inQuote = false;
                    }
                } else {
                    $inQuote = true;
                }
                continue;
            }
            if ($inQuote && $ch === '\\' && $this->db->isMysql() && $i + 1 < $len) {
                $buf .= $ch . $sql[$i + 1];
                $i++;
                continue;
            }
            if (!$inQuote && $ch === ';') {
                $t = trim($buf);
                if ($t !== '') {
                    $stmts[] = $t;
                }
                $buf = '';
                continue;
            }
            $buf .= $ch;
        }
        $t = trim($buf);
        if ($t !== '') {
            $stmts[] = $t;
        }
        return $stmts;
    }

    /** @return string[] */
    private function listTables(): array
    {
        if ($this->db->isMysql()) {
            $rows = $this->db->fetchAll('SHOW TABLES');
            return array_values(array_map(static fn(array $r): string => (string) array_values($r)[0], $rows));
        }
        $rows = $this->db->fetchAll("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name ASC");
        return array_values(array_map(static fn(array $r): string => (string) $r['name'], $rows));
    }

    private function backupDir(): string
    {
        $dir = $this->rootPath . '/storage/backups';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        return $dir;
    }
}
