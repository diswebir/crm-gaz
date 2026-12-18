---
id: P2-T01
phase: phase-2-full
title: Phase 2 Migrations, Seeds, Vendor Bundles & Branding Alignment
status: DONE
depends_on: [P1-T13]
requirements: [FR-01, FR-06, FR-09, FR-12, FR-13, FR-14, FR-17, FR-19, ENH-01, ENH-04, ENH-06, ENH-08]
---

# P2-T01 — مایگریشن‌های فاز ۲، سید اولیه و بسته‌های محلی

## 🎯 هدف (Goal)
ایجاد اسکیمای دیتابیس فاز ۲ (`MySQL 5.7/8.0+ / MariaDB 10.4+` سازگار با مترجم SQLite در تست‌ها)، بسته‌بندی محلی کتابخانه‌های `Chart.js` و `SimpleXLSX` / `SimpleXLSXGen` (بدون CDN)، افزودن سیدهای اولیه (سطوح وفاداری و برچسب‌های فصلی) و یکدست‌سازی کلیدهای برندینگ چاپ/PDF با `SettingService::branding()`.

## 🔧 مشخصات فنی (Technical Spec)
- **Migrations (`database/migrations/`):**
  - `0005_create_batches_and_loyalty_tables.sql`: `product_batches`, `loyalty_tiers`, `customer_tags`, `customer_tag_links`, `customer_followups`, plus `customers.loyalty_tier_id` (via `ALTER TABLE`).
  - `0006_create_b2b_and_finance_tables.sql`: `organization_profiles`, `organization_contacts`, `installment_plans`, `installments`, `checks`.
  - `0007_create_comms_and_queue_tables.sql`: `announcements`, `announcement_reads`, `jobs`, `bot_logs`.
- **SQLite Translator:** Extend `tests/SqliteSchemaTranslator.php` to translate single-column `ALTER TABLE ... ADD COLUMN` statements (stripping `AFTER`, `COMMENT`, MySQL types).
- **Vendor & Assets:**
  - `vendor/shuchkin/simplexlsx/` (`SimpleXLSX.php` + `LICENSE`) and `vendor/shuchkin/simplexlsxgen/` (`SimpleXLSXGen.php` + `LICENSE`), registered in `vendor/autoload.php` (`Shuchkin\`).
  - `assets/js/chart.min.js` (local `chart.js` UMD bundle from npm, zero CDN).
- **Seeds (`database/seeds/DefaultSeeder.php`):** Idempotent defaults for `loyalty_tiers` (برنزی، نقره‌ای، طلایی، الماس) and `customer_tags` (نوروز، یلدا، هدایای سازمانی، VIP).
- **Branding Alignment:** Align `SettingService::branding()`, `InvoiceController::print()`, `InvoicePdfService`, and `app/Views/invoices/print_*.php` to use canonical keys (`brand_name`, `contact_phone`, `contact_address`, `logo_light`, `invoice_footer`, `company_tax_id`).

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] تمام مایگریشن‌های `0005`–`0007` بدون خطا روی MySQL syntax و SQLite translator اجرا شوند و سید اولیه idempotent باشد.
- [ ] `Shuchkin\SimpleXLSX` و `Shuchkin\SimpleXLSXGen` از طریق `vendor/autoload.php` بارگذاری شده و خواندن/نوشتن `.xlsx` تست شود.
- [ ] `assets/js/chart.min.js` محلی موجود باشد (بدون CDN).
- [ ] چاپ A4/حرارتی و PDF از کلیدهای واقعی `SettingService::branding()` (شامل `brand_name`، `logo_light`، `contact_phone` و `invoice_footer`) استفاده کنند.
- [ ] تمام تست‌های قبلی و جدید پاس شوند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:**
- **Test Results:**
