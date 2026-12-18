<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Core\Migrator;
use Database\Seeds\DefaultSeeder;
use PDO;

/**
 * Base test case providing a clean migrated & seeded database for each test.
 * Uses real MySQL when TEST_DB_DSN is set; otherwise uses isolated SQLite via SqliteSchemaTranslator.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected Database $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = $this->createFreshDatabase();
        $this->migrateDatabase($this->db);
        (new DefaultSeeder($this->db))->seed();
    }

    protected function createFreshDatabase(?string $sqlitePath = null): Database
    {
        $dsn = getenv('TEST_DB_DSN');
        if ($sqlitePath === null && is_string($dsn) && $dsn !== '') {
            $pdo = new PDO(
                $dsn,
                (string) (getenv('TEST_DB_USER') ?: ''),
                (string) (getenv('TEST_DB_PASS') ?: ''),
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
            $pdo->exec("SET time_zone = '+00:00'");
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
                $pdo->exec('DROP TABLE IF EXISTS `' . str_replace('`', '', (string) $table) . '`');
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            return Database::fromPdo($pdo);
        }

        return Database::fromConfig([
            'driver' => 'sqlite',
            'database' => $sqlitePath ?? ':memory:',
        ]);
    }

    /** @return string[] */
    protected function migrateDatabase(Database $db): array
    {
        $preprocessor = $db->isSqlite()
            ? static fn(string $sql): string => SqliteSchemaTranslator::translate($sql)
            : null;
        $migrator = new Migrator($db, CRM_ROOT . '/database/migrations', $preprocessor);
        return $migrator->migrate();
    }

    /** @return string[] */
    protected function listTables(Database $db): array
    {
        if ($db->isMysql()) {
            $rows = $db->pdo()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        } else {
            $rows = $db->pdo()->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
        }
        $names = array_map(static fn(mixed $v): string => (string) $v, $rows);
        sort($names);
        return $names;
    }

    protected function roleId(string $slug): int
    {
        return (int) $this->db->fetchColumn('SELECT id FROM roles WHERE slug = ?', [$slug]);
    }
}
