<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Database;
use PDO;
use RuntimeException;
use Tests\TestCase;

final class DatabaseTest extends TestCase
{
    public function testQueriesAndStrictPreparedStatements(): void
    {
        $db = Database::fromConfig(['driver' => 'sqlite', 'database' => ':memory:']);
        $this->assertSame('sqlite', $db->driver());
        $this->assertSame(PDO::ERRMODE_EXCEPTION, $db->pdo()->getAttribute(PDO::ATTR_ERRMODE));
        $this->assertSame(PDO::FETCH_ASSOC, $db->pdo()->getAttribute(PDO::ATTR_DEFAULT_FETCH_MODE));
        if ($db->isMysql()) {
            $this->assertFalse((bool) $db->pdo()->getAttribute(PDO::ATTR_EMULATE_PREPARES));
        }
        $this->assertSame('', $db->forUpdateClause());

        $db->exec('CREATE TABLE items (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
        $db->execute('INSERT INTO items (name) VALUES (?)', ['گز پسته']);
        $id = $db->lastInsertId();
        $this->assertSame(1, $id);

        $row = $db->fetchOne('SELECT * FROM items WHERE id = ?', [$id]);
        $this->assertSame('گز پسته', $row['name']);
        $this->assertSame(1, (int) $db->fetchColumn('SELECT COUNT(*) FROM items'));
        $this->assertCount(1, $db->fetchAll('SELECT * FROM items'));
    }

    public function testTransactionCommitAndRollbackAndNestedSavepoint(): void
    {
        $db = Database::fromConfig(['driver' => 'sqlite', 'database' => ':memory:']);
        $db->exec('CREATE TABLE items (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');

        $db->transaction(static function (Database $d): void {
            $d->execute('INSERT INTO items (name) VALUES (?)', ['committed']);
            try {
                $d->transaction(static function (Database $inner): void {
                    $inner->execute('INSERT INTO items (name) VALUES (?)', ['nested-rolled-back']);
                    throw new RuntimeException('boom');
                });
            } catch (RuntimeException) {
                // Savepoint rolled back
            }
        });

        $this->assertThrows(RuntimeException::class, static function () use ($db): void {
            $db->transaction(static function (Database $d): void {
                $d->execute('INSERT INTO items (name) VALUES (?)', ['outer-rolled-back']);
                throw new RuntimeException('fail outer');
            });
        });

        $names = array_column($db->fetchAll('SELECT name FROM items'), 'name');
        $this->assertSame(['committed'], $names);
        $this->assertFalse($db->inTransaction());

        // Verify writeTransaction (BEGIN IMMEDIATE on SQLite) commit, nested savepoint, and rollback
        $db->writeTransaction(static function (Database $d): void {
            $d->execute('INSERT INTO items (name) VALUES (?)', ['write-ok']);
        });
        $this->assertThrows(RuntimeException::class, static function () use ($db): void {
            $db->writeTransaction(static function (Database $d): void {
                $d->execute('INSERT INTO items (name) VALUES (?)', ['write-rollback']);
                throw new RuntimeException('abort write');
            });
        });
        $namesAfter = array_column($db->fetchAll('SELECT name FROM items ORDER BY id'), 'name');
        $this->assertSame(['committed', 'write-ok'], $namesAfter);
        $this->assertFalse($db->inTransaction());
    }
}
