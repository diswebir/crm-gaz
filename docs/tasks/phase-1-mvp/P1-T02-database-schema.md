---
id: P1-T02
title: اسکیمای پایگاه‌داده، Migration ها و Seeder ها
phase: 1
priority: Critical
status: TODO
dependencies: [P1-T01]
persona: Backend
req_ref: [FR-01, FR-02, FR-07, FR-08, ENH-05]
---

## 🎯 Goal (هدف تسک)
کل اسکیمای فاز ۱ (بخش ۴ معماری) را با Migration های قابل حمل MySQL/SQLite و Seeder های پایه بسازیم تا ویزارد نصب (T04) و همه ماژول‌ها روی یک شالوده استاندارد سوار شوند.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- Migration ها در `app/Database/Migrations/` (تاریخ‌گذاری منظم، قابل اجرا با `MigrationRunner` از وب):
  1. `create_roles_permissions_tables` — `roles`, `permissions`, `role_permission` + seed سه نقش (`super_admin`, `sales_manager`, `sales_rep`) و کلیدهای دسترسی جدول ماتریس بخش ۵ معماری.
  2. `create_users_table` — شامل `password_hash`, `role_id`, `active`, `last_login_at`, `deleted_at` (Soft Delete) + ایندکس.
  3. `create_settings_table` — `key` (PK)، `value` TEXT JSON؛ ردیف‌های پیش‌فرض: `installed_at=null`, `brand_name`, `logo_light`, `logo_dark`, `favicon`, `tagline`, `contact_json`, `invoice_header`, `invoice_footer`, `currency=toman`, `default_tax_percent=10`, `theme=pistachio`, `mode=light`.
  4. `create_tiers_table` + seed یک سطح پیش‌فرض `برنزی` (موتور قواعد = فاز ۲).
  5. `create_customers_table` — همه ستون‌های بخش ۴ شامل فیلدهای سازمانی (`company_name`, `org_national_id`, `economic_code`, `registration_no`, `credit_limit`) و آمار نرمال‌شده (`total_spent`, `order_count`, `last_purchase_at`) + ایندکس‌های `assigned_to/channel/total_spent/last_purchase_at`.
  6. `create_products_and_stock_tables` — `products` (شامل `gaz_type, nut_type, nut_percent, weight_grams, batch_no, expiry_date`، سه قیمت `BIGINT` ریال، `low_stock_threshold`)، `stock_locations` + seed سه محل (`FACTORY`, `STORE`, `ONLINE` با `is_default` برای FACTORY)، `product_stock` با `UNIQUE(product_id, location_id)`، `stock_moves`.
  7. `create_shipping_methods_table` + seed: «تحویل حضوری», «پیک», «پست», «تیپاکس», «باربری».
  8. `create_invoices_tables` — `invoices` (شامل `number UNIQUE`, `tax_rate_percent DECIMAL(5,2)`, `payment_status`, `location_id`, `deleted_at`)، `invoice_items` (اسنپ‌شات نام/قیمت)، `invoice_counters` (`jalali_year` PK).
  9. `create_audit_logs_table` — ایندکس `(entity_type, entity_id)`.
- قواعد نوشتن: استفاده از Forge/Schema CI4 (نوع‌ها بین MySQL و SQLite قابل حمل)، `utf8mb4` (در MySQL) با `$this->db->table(...)`، تاریخ‌ها UTC، بدون FOREIGN KEY صریح (یکپارچگی در سرویس‌ها + سادگی هاست) ولی **همه ایندکس‌های خارجی به‌صورت دستی** ساخته شوند.
- Seeder ها در `app/Database/Seeds/`: `RolesPermissionsSeeder`, `SettingsDefaultsSeeder`, `TiersSeeder`, `StockLocationsSeeder`, `ShippingMethodsSeeder`.
- مهاجرت «یک‌بارمصرف» اجرا: سرویس `Services/InstallerService.php` با `schemaStatus(): array` (فهرست migration های انجام‌شده/باقی‌مانده) و `runPendingMigrations(): void` — **از همین الان** بدون وابستگی به CLI.

## 🚫 Out of Scope (خارج از محدوده)
- جدول‌های فاز ۲ (`installments`, `checks`, `announcements`, `notifications`, `jobs`, `followups`) — پس از تأیید فاز ۱.
- منطق کسب‌وکار فاکتور/موجودی (T07/T10).
- رابط کاربری.

## 🧪 Test Plan (استراتژی تست)
- **Integration:** `tests/unit/MigrationsTest.php` — اجرای همه migration ها روی SQLite خالی در دو نوبت (نوبت دوم: بدون migration جدید = idempotent)؛ راستی‌آزمایی وجود همه جدول‌ها و ایندکس‌ها با `listTables()`/`getIndexNames()`.
- **Unit:** `tests/unit/SeedersTest.php` — بعد از seed: دقیقاً ۳ نقش، ≥ ۱۵ permission،۵ روش ارسال، ۳ محل موجودی، تنظیمات پیش‌فرض (`currency=toman`, `default_tax_percent=10`, `installed_at` خالی)، یک tier.
- **Unit:** `tests/unit/SchemaPortabilityTest.php` — برای هر migration: عدم استفاده از API غیرقابل حمل (بررسی رشته‌ای کد: بدون `ENGINE=InnoDB` در انتقال SQLite و...) + اجرای واقعی روی SQLite.
- **Integration:** `tests/unit/InstallerServiceTest.php` — `schemaStatus` روی DB خالی همه را «pending» و بعد از `runPendingMigrations` همه را «done» گزارش می‌کند.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] `php tests/run.php` سبز؛ migration ها هم روی SQLite و هم (از نظر سازگاری API) آماده MySQL.
- [ ] همه جدول‌ها/ایندکس‌های بخش ۴ معماری موجودند؛ Soft Delete روی `users/customers/products/invoices`.
- [ ] seed ها در DB خالی فقط‌یک‌بار اثر می‌گذارند (اجرای مجدد بی‌اثر/امن).
- [ ] هیچ TODO/placeholder.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز شد.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
- **Test Results:**
- **Notes / Risks:**
