<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * Thin PDO database wrapper tuned for MySQL/MariaDB InnoDB with UTC timestamps
 * and strict prepared statements. Also supports SQLite for isolated tests.
 */
final class Database
{
    private readonly string $driver;
    private int $transactionDepth = 0;
    private int $queryCount = 0;
    private bool $rawSqliteTransaction = false;

    public function __construct(private readonly PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        $this->driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        if ($this->driver === 'sqlite') {
            $this->pdo->exec('PRAGMA foreign_keys = ON');
            $this->pdo->exec('PRAGMA busy_timeout = 5000');
        }
    }

    /** @param array<string, mixed> $config */
    public static function fromConfig(array $config): self
    {
        $driver = strtolower((string) ($config['driver'] ?? 'mysql'));

        if ($driver === 'sqlite') {
            $path = (string) ($config['database'] ?? ':memory:');
            $pdo = new PDO('sqlite:' . $path);
            return new self($pdo);
        }

        if ($driver !== 'mysql') {
            throw new RuntimeException("Unsupported database driver: {$driver}");
        }

        $host = (string) ($config['host'] ?? '127.0.0.1');
        $port = (int) ($config['port'] ?? 3306);
        $database = (string) ($config['database'] ?? '');
        $username = (string) ($config['username'] ?? '');
        $password = (string) ($config['password'] ?? '');
        $charset = (string) ($config['charset'] ?? 'utf8mb4');

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $database, $charset);
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 5,
        ];
        if (defined('PDO::MYSQL_ATTR_INIT_COMMAND')) {
            $options[PDO::MYSQL_ATTR_INIT_COMMAND] = "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+00:00'";
        }

        $pdo = new PDO($dsn, $username, $password, $options);
        $pdo->exec("SET time_zone = '+00:00'");
        $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");

        return new self($pdo);
    }

    public static function fromPdo(PDO $pdo): self
    {
        return new self($pdo);
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function driver(): string
    {
        return $this->driver;
    }

    public function isMysql(): bool
    {
        return $this->driver === 'mysql';
    }

    public function isSqlite(): bool
    {
        return $this->driver === 'sqlite';
    }

    public function serverVersion(): string
    {
        return (string) $this->pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
    }

    /**
     * Row-level lock suffix for SELECT inside a write transaction.
     * SQLite serializes writers at transaction start via BEGIN IMMEDIATE.
     */
    public function forUpdateClause(): string
    {
        return $this->isMysql() ? ' FOR UPDATE' : '';
    }

    public function insertIgnoreKeyword(): string
    {
        return $this->isMysql() ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
    }

    /** @param array<int|string, mixed> $params */
    /**
     * Number of prepared statements executed through query() since construction
     * or the last resetQueryCount() call (P3-T05 performance instrumentation).
     * fetchOne/fetchAll/fetchColumn/execute all funnel through query().
     */
    public function queryCount(): int
    {
        return $this->queryCount;
    }

    public function resetQueryCount(): void
    {
        $this->queryCount = 0;
    }

    public function query(string $sql, array $params = []): PDOStatement
    {
        $this->queryCount++;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * @param array<int|string, mixed> $params
     * @return array<string, mixed>|null
     */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $row = $this->query($sql, $params)->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<int|string, mixed> $params
     * @return array<int, array<string, mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @param array<int|string, mixed> $params */
    public function fetchColumn(string $sql, array $params = [], int $column = 0): mixed
    {
        return $this->query($sql, $params)->fetchColumn($column);
    }

    /** @param array<int|string, mixed> $params */
    public function execute(string $sql, array $params = []): int
    {
        return $this->query($sql, $params)->rowCount();
    }

    public function exec(string $sql): int|false
    {
        return $this->pdo->exec($sql);
    }

    public function lastInsertId(): int
    {
        return (int) $this->pdo->lastInsertId();
    }

    public function inTransaction(): bool
    {
        return $this->transactionDepth > 0 || $this->pdo->inTransaction();
    }

    /**
     * Execute a callback inside a transaction (or nested SAVEPOINT).
     *
     * @template T
     * @param callable(self): T $callback
     * @return T
     */
    public function transaction(callable $callback, bool $writeLock = false): mixed
    {
        if ($this->transactionDepth === 0) {
            if ($writeLock && $this->isSqlite()) {
                $this->pdo->exec('BEGIN IMMEDIATE');
                $this->rawSqliteTransaction = true;
            } else {
                $this->pdo->beginTransaction();
                $this->rawSqliteTransaction = false;
            }
        } else {
            $savepoint = 'crm_sp_' . $this->transactionDepth;
            $this->pdo->exec("SAVEPOINT {$savepoint}");
        }

        $this->transactionDepth++;

        try {
            $result = $callback($this);
            $this->transactionDepth--;

            if ($this->transactionDepth === 0) {
                if ($this->rawSqliteTransaction) {
                    $this->pdo->exec('COMMIT');
                    $this->rawSqliteTransaction = false;
                } else {
                    $this->pdo->commit();
                }
            } else {
                $savepoint = 'crm_sp_' . $this->transactionDepth;
                $this->pdo->exec("RELEASE SAVEPOINT {$savepoint}");
            }

            return $result;
        } catch (Throwable $e) {
            $this->transactionDepth = max(0, $this->transactionDepth - 1);

            if ($this->transactionDepth === 0) {
                if ($this->rawSqliteTransaction) {
                    $this->pdo->exec('ROLLBACK');
                    $this->rawSqliteTransaction = false;
                } elseif ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
            } else {
                $savepoint = 'crm_sp_' . $this->transactionDepth;
                $this->pdo->exec("ROLLBACK TO SAVEPOINT {$savepoint}");
            }

            throw $e;
        }
    }

    /**
     * @template T
     * @param callable(self): T $callback
     * @return T
     */
    public function writeTransaction(callable $callback): mixed
    {
        return $this->transaction($callback, true);
    }
}
