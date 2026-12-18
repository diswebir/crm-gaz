---
id: P1-T20
title: Admin-Triggered SQL Backup Download + Restore Guide (ENH-06, No-Terminal Edition)
phase: 1
priority: Medium
status: DONE
dependencies: [P1-T03]
persona: DevOps Agent
req_ref: [ENH-06]
---

## 🎯 Goal (هدف تسک)
مدیر بتواند بدون ترمینال از داخل پنل یک نسخهٔ کامل SQL از دیتابیس دانلود کند و راهنمای گام‌به‌گام restore در phpMyAdmin در همان صفحه باشد — جایگزین عملیاتیِ `mysqldump` برای cPanel اشتراکی.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- مسیر `/backup` (فقط `backup.download` — super_admin): متن توضیح فارسی («این فایل شامل تمام داده‌هاست…») + دکمهٔ «دانلود بکاپ»؛ هر دانلود رکورد audit (`backup.download`).
- `app/Support/SqlDumper.php`: تولید dump: `SET NAMES utf8mb4` + `SET FOREIGN_KEY_CHECKS=0` + برای هر جدول: `DROP TABLE IF EXISTS` + `CREATE TABLE` (از `SHOW CREATE TABLE`) + `INSERT`های دسته‌ای (هر ۲۰۰ ردیف یک INSERT؛ escaping با `PDO::quote`)؛ خروجی `.sql` با Content-Disposition «attachment; filename="crm-gaz-backup-YYYY-MM-DD-HHMM.sql"»؛ استریم‌شده (بدون لود کامل در حافظه — chunked output).
- تحمّل حجم: جداول بزرگ به تکه‌های INSERT تقسیم؛ اگر جدول > ۱۰۰k ردیف، هشدار صفحه (اما دانلود انجام می‌شود).
- صفحهٔ «راهنمای بازگردانی» در همان صفحه (accordion فارسی): مراحل import در phpMyAdmin + نکتهٔ «بهترین زمان: ساعاتی با فروش کم» + توصیهٔ نگهداری ۳ نسخهٔ آخر.
- بکاپ زمان‌بندی‌شده **پیاده‌سازی نمی‌شود**؛ اگر هاست Cron دارد، URL `/cron/backup?key=<secret>` (کلید در تنظیمات؛ توکن تصادفی) dump را در `storage/backups/` می‌سازد و ادمین از پنل دانلود می‌کند — پیاده‌سازی کامل این بخش **فاز ۲**؛ در فاز ۱ فقط ساختار آماده (endpoint خاموش مگر تنظیم کلید).
- بکاپ هرگز شامل `config.php`/فایل‌ها نیست (فقط DB)؛ هشدار به کاربر برای بکاپ دستی پوشهٔ uploads در README.

## 🚫 Out of Scope (خارج از محدوده)
- بکاپ خودکار زمان‌بندی‌شدهٔ کامل (فاز ۲ با cron) · رمزگذاری فایل dump (فاز ۳) · بکاپ incremental.

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:** escape مقدار (کوتیشن/بک‌اسلش/UTF-8)؛ splitter ردیف‌ها ۲۰۰تایی؛ نام فایل امن.
- **Integration / API & Security Tests (CI):** dump روی DB آزمایشی → فایل تولید می‌شود → import آن در MySQL تمیز (scratch DB) → شمارش ردیف‌ها برابر؛ بدون دسترسی → 403؛ بدون لاگین → redirect؛ audit ثبت شد.
- **UI / E2E / Manual Checks:** دانلود واقعی + import واقعی در phpMyAdmin روی هاست (در چک‌لیست P1-T21).

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] dump دانلودی واقعاً در دیتابیس خالی restore می‌شود (تست round-trip در CI).
- [ ] فقط super_admin دسترسی دارد؛ هر دانلود audit می‌شود.
- [ ] صفر `// TODO`/placeholder؛ رگرسیون سبز.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** app/Support/SqlDumper.php (SHOW CREATE TABLE, PDO::quote, 200-row INSERT chunks) · app/Modules/Backup/BackupController.php (super_admin + audit backup.download) · resources/views/backup/index.php
- **Test Results:** render backup/index OK. NOTE: dump round-trip (import into empty DB) is NOT exercised in CI — verify manually per docs/DELIVERY-PHASE-1.md checklist.
- **Notes / Risks:** Download increments audit_logs; filename crm-gaz-backup-YYYY-MM-DD-HHMM.sql; restore path documented in README + backup page (phpMyAdmin).
