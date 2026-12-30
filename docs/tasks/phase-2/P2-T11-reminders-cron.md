---
id: P2
title: ENH-04 Reminders & ENH-01 expiry alerts + cron URL (backups/jobs/reminders)
phase: 2
priority: High
status: TODO
dependencies: []
persona: Backend Agent
req_ref: [ENH-04]
---

## 🎯 Goal (هدف تسک)
یادآورهای هوشمند: تولدها (ماه جلالی جاری)، سررسید چک و قسط (۷ روز آتی)، مشتریان ۶۰+ روز غیرفعال، انقضای نزدیک محصولات + هشدار هدر؛ endpoint کران امنیتی برای drain/backup.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- صفحه `/reminders` (نمایش برای manager+همه برای rep scoped): کارت‌های تولد این ماه، چک‌های این هفته، قسط‌های معوق، کم‌موجودی+انقضای نزدیک (از ENH-01)، غیرفعالان.
- ویجت داشبورد «یادآورها» با همان داده‌ها (limit ۵) + دکمهٔ «مدیریت».
- `/cron/run?key=<secret OR settings.cron_key>`: (۱) drain صف ربات، (۲) ارسال digest روزانه برای آیتم‌های امروز (اگر ربات فعال)، (۳) در صورت تنظیم `cron_backup=1` → SqlDumper در storage/backups/crm-gaz-YYYY-MM-DD.sql (نگهداری ۳ نسخهٔ آخر).
- تعیین `cron_key` فقط از super_admin در Settings؛ نمایش مرة بالافاصله در UI.

## 🚫 Out of Scope (خارج از محدوده)
- موارد خارج از همین تسک؛ به تسک مربوطه مراجعه کنید.

## 🧪 Test Plan (استراتژی تست)
- **Unit:** محاسبهٔ ماه جلالی جاری؛ تقویم سررسید؛ سن/انقضا.
- **Integration:** cron با key اشتباه → 404؛ backup file ساخته می‌شود (در CI با تنظیمات موقت).
- **UI:** صفحه یادآورها + ویجت.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] یادآورها با دادهٔ واقعی درستند؛ کران بدون key یا با key غلط اجرا نمی‌شود.
- [ ] بکاپ زمان‌بندی‌شده فقط با flag تنظیمات روشن فعال می‌شود.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
- **Test Results:**
- **Notes / Risks:**
