---
id: P1-T02
title: Database Layer & MVP Migrations
phase: 1
priority: Critical
status: DONE
dependencies: [P1-T01]
persona: Backend Agent
req_ref: [NFR]
---

## 🎯 Goal (هدف تسک)
پیاده‌سازی لایه امن اتصال دیتابیس (`PDO`) با پشتیبانی از تراکنش و قفل سطح ردیف (`FOR UPDATE`)، سیستم مایگریشن نسخه‌بندی‌شده و فایل‌های SQL استاندارد MySQL برای تمام جداول فاز ۱ (به‌همراه سید نقش‌ها/مجوزهای پیش‌فرض) و ابزار تست ایزوله دیتابیس.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- **Database & Migrator (`app/Core/`):**
  - `Database.php`: Wraps `PDO` (`ERRMODE_EXCEPTION`, `DEFAULT_FETCH_MODE => FETCH_ASSOC`, `EMULATE_PREPARES => false`); factory `fromConfig(array $dbConfig)` supporting MySQL (`utf8mb4`, `SET time_zone = '+00:00'`, `SET SESSION sql_mode = 'STRICT_TRANS_TABLES,...'`); helpers `fetchOne()`, `fetchAll()`, `fetchColumn()`, `execute()`, `lastInsertId()`, `transaction(callable $fn)` (with nested savepoint support & automatic rollback), `driver()` (`mysql`/`sqlite`), `forUpdateClause()` (returns `' FOR UPDATE'` on MySQL, `''` on SQLite where `BEGIN IMMEDIATE` serializes writers), and `beginWriteTransaction()` (`BEGIN IMMEDIATE` on SQLite test runs, `beginTransaction()` on MySQL).
  - `Migrator.php`: Ensures `schema_migrations` table exists; scans `database/migrations/*.sql` in sorted filename order; skips applied versions; executes each migration statement-by-statement cleanly (handling comments & semicolons); records version & UTC timestamp; supports `migrate()`, `pending()`, `applied()`, and optional DDL preprocessor hook (used **only** by test harness).
- **Canonical MySQL Migrations (`database/migrations/`):**
  - Pure MySQL 5.7/8.0+ / MariaDB 10.4+ `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci` SQL (no SQLite-specific syntax in migrations!):
  - `0001_create_core_tables.sql`: `settings`, `roles`, `permissions`, `role_permissions`, `users`, `audit_logs`, `jobs`.
  - `0002_create_catalog_and_shipping_tables.sql`: `shipping_methods`, `products`, `inventory_movements`.
  - `0003_create_customer_tables.sql`: `customers`, `customer_notes`.
  - `0004_create_invoice_tables.sql`: `invoice_sequences`, `invoices`, `invoice_items`.
  - Include all columns, foreign keys, `deleted_at` soft-delete columns, snapshots, and composite indexes specified in `docs/00_ARCHITECTURE.md` section 4.2.
- **Seeds (`database/seeds/`):**
  - `DefaultSeeder.php`: Idempotent (`INSERT IGNORE` / existence check) seeding of:
    - 3 system roles: `super_admin` (100, مدیرکل), `sales_manager` (50, مدیر فروش), `sales_rep` (10, کارشناس فروش).
    - Full granular `permissions` catalog matching `docs/00_ARCHITECTURE.md` section 5 and `role_permissions` mappings.
    - 5 default shipping methods: تحویل حضوری، پیک موتوری، پست پیشتاز، تیپاکس، باربری (عمده).
- **Test Harness (`tests/`):**
  - `tests/SqliteSchemaTranslator.php`: Test-only translator converting canonical MySQL DDL (`ENGINE=InnoDB`, `AUTO_INCREMENT`, `BIGINT UNSIGNED`, `ENUM(...)`, `LONGTEXT`, `COMMENT`, etc.) to valid SQLite 3 DDL with `PRAGMA foreign_keys = ON`.
  - `tests/DatabaseTestCase.php`: Uses real MySQL when `TEST_DB_DSN` is set, otherwise creates a fresh in-memory/temp SQLite DB, runs all canonical migrations via `Migrator` + `SqliteSchemaTranslator`, and runs `DefaultSeeder`.
  - Static MySQL DDL validator test verifying every migration contains `ENGINE=InnoDB`, `utf8mb4`, no SQLite-isms, and balanced parentheses/FKs.

## 🚫 Out of Scope (خارج از محدوده)
- No Phase 2 tables (`organizations`, `product_batches`, `loyalty_tiers`, `installments`, `checks`, `announcements`, etc.).
- No business repositories or CRUD screens yet.
- No CLI wizard UI (wizard calls `Migrator` + `DefaultSeeder` in `P1-T04`).

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:**
  - `DatabaseTest`: `fetchOne`, `fetchAll`, `fetchColumn`, parameterized binding, transaction commit, transaction rollback on exception, `forUpdateClause()` per driver.
  - `MySqlMigrationSyntaxTest`: Checks every `.sql` file in `database/migrations/` for valid MySQL `InnoDB`/`utf8mb4` directives and clean statement splitting.
- **Integration / API & Security Tests:**
  - `MigratorTest`: Runs all migrations cleanly from empty DB; verifies all 16 expected tables exist (including `schema_migrations`); verifies running `migrate()` a second time is idempotent (`0` newly applied).
  - `DefaultSeederTest`: Runs seeder twice (idempotent); verifies 3 roles, expected permission assignments (`sales_rep` does NOT have `customers.view_all`, `staff.manage`, `settings.manage`, `invoices.cancel_own`; `sales_manager` does NOT have `settings.manage` or `staff.delete`); verifies 5 shipping methods exist.
  - Foreign key integrity test: Inserting a `customers` row with nonexistent `assigned_to` fails with `PDOException`.
- **UI / E2E / Manual Checks:**
  - None (backend-only task).

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [x] هر ۴ فایل مایگریشن با SQL خالص و استاندارد MySQL (`InnoDB`, `utf8mb4_unicode_ci`) ایجاد شده و تمام ۱۶ جدول و ایندکس‌های سند `00_ARCHITECTURE.md` را بسازند.
- [x] `Migrator` و `DefaultSeeder` کاملاً idempotent باشند و اجرای مجدد آن‌ها خطا یا رکورد تکراری ایجاد نکند.
- [x] `Database::transaction()` در بروز خطا rollback کامل انجام دهد و از `EMULATE_PREPARES => false` استفاده کند.
- [x] هیچ `// TODO`، placeholder یا خطای سینتکس وجود نداشته باشد.
- [x] تمام تست‌های جدید و تست‌های قبلی (`P1-T01`) پاس شوند.
- [x] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روزرسانی شوند.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** `app/Core/Database.php`, `app/Core/Migrator.php`, `app/bootstrap.php`, `database/migrations/0001_create_core_tables.sql`, `0002_create_catalog_and_shipping_tables.sql`, `0003_create_customer_tables.sql`, `0004_create_invoice_tables.sql`, `database/seeds/DefaultSeeder.php`, `tests/SqliteSchemaTranslator.php`, `tests/DatabaseTestCase.php`, `tests/Unit/DatabaseTest.php`, `tests/Unit/MySqlMigrationSyntaxTest.php`, `tests/Integration/MigratorAndSeederTest.php`.
- **Test Results:** `php -l` passed across all PHP files; `php tests/run.php` -> `25 passed, 0 failed, 25 total | Assertions: 233`.
- **Notes / Risks:** Fixed SQLite `BEGIN IMMEDIATE` raw transaction commit/rollback tracking in `Database::transaction()` since PDO does not toggle `PDO::inTransaction()` after `exec('BEGIN IMMEDIATE')`. Used MySQL 5.7–8.4 compatible `sql_mode`. Canonical migrations are verified with static MySQL checks and executed on SQLite via `tests/SqliteSchemaTranslator.php` (live MySQL verification runs when `TEST_DB_DSN` is set).
