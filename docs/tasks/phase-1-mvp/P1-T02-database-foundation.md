---
id: P1-T02
title: Database Foundation and Migration Strategy
phase: 1
priority: Critical
status: TODO
dependencies: [P1-T01]
persona: Backend Agent
req_ref: [FR-00, FR-08, NFR]
---

## 🎯 هدف (Goal)
زیرساخت داده‌ای امن و قابل ارتقا برای MySQL را بساز تا نصب و تغییر نسخه‌های بعدی schema بدون دسترسی ترمینال ممکن باشد. مدل پایه باید از مالکیت مشتری، نقش‌ها، تنظیمات نصب و ثبت زمان UTC پشتیبانی کند.

## 📋 محدوده و مشخصات فنی (Scope & Technical Specs)
- Define CodeIgniter database configuration for MySQL/MariaDB InnoDB and `utf8mb4`; reject unsupported engines for transactional tables.
- Add the migration history table and an idempotent migration registry that can be invoked by the protected web installer in P1-T04; do not require production CLI migrations.
- Create initial tables for `users`, `roles`, `permissions`, `role_permissions`, `user_preferences`, `app_settings`, and `install_state` with indexes and foreign keys.
- Store timestamps in UTC; use `DATETIME`/`TIMESTAMP` conventions consistently. Use `deleted_at` for applicable sensitive records.
- Add test database configuration with no production credentials and document schema naming/index conventions.

## 🚫 خارج از محدوده (Out of Scope)
- جداول جزئی کالا، مشتری، فاکتور و گردش موجودی در تسک‌های دامنه‌ای بعدی ساخته می‌شوند؛ SQLite جایگزین MySQL هدف نیست.

## 🧪 برنامهٔ آزمون (Test Plan)
- **Unit Tests:** Migration ordering, identifier validation, and UTC timestamp conversion.
- **Integration / API & Security Tests:** Apply migrations to MySQL, verify foreign keys/unique constraints, test safe failure on repeated install and rollback behavior for failed migration.
- **UI / E2E / Manual Checks:** Inspect tables with phpMyAdmin and verify `utf8mb4` Persian text round-trips correctly.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] تمام جداول تراکنشی InnoDB و متن فارسی `utf8mb4` باشند.
- [ ] migration history دقیقاً نسخه‌های اعمال‌شده را ثبت کند و اجرای مجدد schema را خراب نکند.
- [ ] ساختار برای کار در installer وب آماده باشد و به CLI روی cPanel وابسته نباشد.
- [ ] کلیدهای خارجی، indexها و محدودیت‌های پایه با آزمون MySQL تأیید شوند.
- [ ] هیچ `TODO`، placeholder، خطای lint یا type-check در بخش تکمیل‌شده باقی نماند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:** در انتظار اجرا.
- **Test Results:** هنوز اجرا نشده.
- **Notes / Risks:** نسخه و قابلیت‌های MySQL واقعی هاست باید پیش از انتشار با این schema تطبیق داده شوند.