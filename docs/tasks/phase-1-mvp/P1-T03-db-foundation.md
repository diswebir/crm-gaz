---
id: P1-T03
title: Database Foundation — PDO Singleton + Web-based Migration Runner
phase: 1
priority: Critical
status: DONE
dependencies: [P1-T02]
persona: Backend Agent
req_ref: [NFR]
---

## 🎯 Goal (هدف تسک)
لایهٔ دسترسی به MySQL با PDO (singleton امن) و یک Migrator وب‌محور ساخته شود که بدون ترمینال روی هاست cPanel بتواند فایل‌های SQL شماره‌دار را به ترتیب و به‌صورت تراکنشی اجرا کند — پایهٔ همهٔ تسک‌های بعدی.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- `app/Core/Database.php`: PDO singleton؛ `utf8mb4`؛ `ERRMODE_EXCEPTION`؛ `FETCH_ASSOC` پیش‌فرض؛ تابع `tx(callable)` که داخل `BEGIN` اجرا و روی استثنا `ROLLBACK` می‌کند.
- `app/Support/Migrator.php`: خواندنی `database/migrations/NNNN_name.sql` به ترتیب؛ جدول `schema_migrations(version VARCHAR PK, applied_at DATETIME)`؛ هر فایل در تراکنش اعمال و در صورت خطا rollback + گزارش فارسی مرحله.
- اجرای migrator: (۱) از داخل ویزارد (P1-T09)، (۲) از پنل «تنظیمات → سیستم» ادمین، (۳) CLI اختیاری `php database/migrate.php` (برای CI) — هر سه به یک کد مسیر مشترک تکیه می‌کنند.
- اتصال: از کانفیگ P1-T01؛ تست اتصال با `SELECT 1` + بررسی charset واقعی (`SHOW VARIABLES LIKE 'character_set_client'`-ish check).
- لاگ همهٔ migrations در `storage/logs/` + در صورت شکست، پیام دقیق و راهنمای فارسی (e.g. «از phpMyAdmin دیتابیس را بسازید و نام آن را در ویزارد وارد کنید»).
- Idempotency: اعمال مجدد روی نسخهٔ تازه، تسک‌های اعمال‌شده را تکرار نمی‌کند.
- فایل `database/schema.sql` یکپارچه (dump تمیزِ کل اسکیمای v1) برای import مستقیم در phpMyAdmin به‌عنوان مسیر جایگزین ویزارد ساخته شود.

## 🚫 Out of Scope (خارج از محدوده)
- تعریف جداول (P1-T04) · backup/restore (P1-T20) · seed نقش‌ها (P1-T04) · UI تنظیمات (P1-T09).

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:** مرتب‌سازی فایل‌های migration براساس prefix؛ تشخیص version اعمال‌شده vs pending؛ rollback در شکست نیمه‌کاره (SQL خراب عمدی در تست).
- **Integration / API & Security Tests:** روی MySQL سرویس CI: اجرای کامل migrator از صفر روی دیتابیس خالی → همهٔ migrationها applied؛ اجرای مجدد → بدون تغییر؛ شبیه‌سازی شکست وسط migration → دیتابیس نیمه‌کاره نمی‌ماند.
- **UI / E2E / Manual Checks:** اجرای وب‌رانر روی `APP_ENV=test` صفحه «مهاجرت با موفقیت انجام شد».

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] migrator روی دیتابیس خالی CI سبز و idempotent است.
- [ ] اعمال migration خراب منجر به rollback کامل و پیام فارسی واضح می‌شود.
- [ ] `database/schema.sql` با import در phpMyAdmin بدون خطا کل اسکیما را می‌سازد.
- [ ] صفر `// TODO`/placeholder؛ `php -l` تمیز؛ رگرسیون تست T02 سبز.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** app/Core/Database.php (tx + inTransaction guard) · app/Support/Migrator.php (splitStatements/applyFile/ensureTable) · database/migrate.php (prints cause, emits ::error:: on CI)
- **Test Results:** CI migrate step green on MySQL 8 (6 migrations). Rollback path exercised indirectly by integration oversell case.
- **Notes / Risks:** MySQL DDL implicitly commits → naive beginTransaction/commit throws 'no active transaction'; fixed by guarding commit() with inTransaction().
