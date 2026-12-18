---
id: P1-T04
title: Core Schema v1 — Tables, Indexes, Seed Roles & Permissions
phase: 1
priority: Critical
status: DONE
dependencies: [P1-T03]
persona: Backend Agent
req_ref: [FR-08]
---

## 🎯 Goal (هدف تسک)
اسکیمای کامل دیتابیس فاز ۱ (جداول، کلیدهای خارجی، ایندکس‌ها، CHECKها) و seed نقش‌ها/دسترسی‌های سیستم مطابق معماری §۵ ایجاد شود تا ماژول‌های بعدی آمادهٔ اجرا باشند.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
Migrations:
- `0001_core.sql`: `settings`, `roles`, `permissions`, `role_permissions`, `users` (با `theme_pref`, `is_active`, soft-delete), `schema_migrations` (هم‌خوانی با T03).
- `0002_seed_roles.sql`: نقش‌های سیستمی `super_admin`, `sales_manager`, `sales_rep` + ماتریس کامل دسترسی‌ها (staff.*, customers.*, products.view|manage, invoices.*, reports.view, audit.view, backup.download, settings.manage, search.use).
- `0003_customers.sql`: `customers` (type individual/organization-reserved, national_id, phone, channel enum, birth_date میلادی، assigned_to FK، soft-delete) + ایندکس‌ها.
- `0004_catalog.sql`: `products` (specs گز: product_type/nut_type/nut_percent/weight_g/packaging؛ price 3-tier؛ `stock` با `CHECK (stock >= 0)`؛ low_stock_threshold؛ batch_no/expiry_date؛ sku UNIQUE) + `stock_movements` (append-only ledger).
- `0005_sales.sql`: `shipping_methods`, `invoices` (شمارنده `INV-1404-0001`، tax_rate DECIMAL(5,2)، payment_status، delivery_status، salesperson_id immutable), `invoice_items`, `invoice_counters(year, seq)`.
- `0006_collab.sql`: `customer_interactions` (ENH-08)، `audit_logs` (ENH-05) (بدون updated_at — append-only).
- همهٔ جداول: InnoDB, utf8mb4/utf8mb4_unicode_ci, `created_at/updated_at` (UTC)، FK با `ON DELETE RESTRICT` مگر مشخص.
- `database/schema.sql` تجمیعی به‌روز شود (ADR-001/003 از T03).

قواعد:
- هیچ دادهٔ نمونه/کاربر واقعی seed نشود (فقط roles/permissions ساختاری).
- `national_id` قابل NULL و فقط UNIQUE در صورت غیرNULL؟ — **خیر**: UNIQUE نیست (تکراری باید قابل ثبت با هشدار ENH-03 باشد)؛ فقط ایندکس.
- `settings` seed اولیه محدود به کلیدهای ساختاری: `tax_rate_default=10`, `currency=TOMAN`, `invoice_prefix=INV`, `wizard_completed=0`, `default_theme=pistachio`, `default_mode=light`, `telegram/bale=خالی(فاز ۲)`.

## 🚫 Out of Scope (خارج از محدوده)
- منطق auth/RBAC (P1-T06/T07) · جداول فاز ۲ (organizations, checks, installments, announcements) · seed محصول/مشتری نمونه.

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:** n/a (SQL فقط) — به‌جایش story test: اعمال و inspect.
- **Integration / API & Security Tests (CI روی MySQL 8):** اعمال همهٔ migrations از صفر؛ `SHOW CREATE TABLE` برای وجود `CHECK stock >= 0` و charset utf8mb4؛ وجود همهٔ ایندکس‌های §۵ معماری؛ نقش‌ها و دسترسی‌های seed شده با query تأیید؛ درخواست `INSERT INTO products(stock=-1)` → خطا.
- **UI / E2E / Manual Checks:** بررسی phpMyAdmin: همهٔ جداول + FKها سبز.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] مهاجرت کامل روی دیتابیس خالی CI سبز است؛ `schema.sql` معادل همان است.
- [ ] `CHECK (stock >= 0)` فعال؛ همهٔ ایندکس‌های مستند وجود دارند.
- [ ] نقش‌ها/دسترسی‌های سیستمی seed شده و permission keys با ماژول‌های بعدی هم‌نام‌اند.
- [ ] صفر `// TODO`/placeholder؛ `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** database/migrations/0001_core.sql (settings/roles/permissions/users) · 0002_seed_roles.sql (3 roles × permission matrix, base settings)
- **Test Results:** Integration asserts: 6 schema versions applied; roles seeded; permissions ≥ 20; super_admin ⇒ settings.manage = 1 (query backticks `p`.`key`).
- **Notes / Risks:** KEY is a reserved word in MySQL 8 — all `key` identifiers backticked (migrations + Rbac + tests).
