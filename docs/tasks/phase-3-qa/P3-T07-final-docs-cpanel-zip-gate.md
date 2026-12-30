---
id: P3-T07
phase: phase-3-qa
title: Final Documentation, cPanel ZIP Rebuild & Phase 3 Release Gate
status: DONE
depends_on: [P3-T06]
requirements: [FR-00, FR-15]
---

# P3-T07 — مستندسازی نهایی، بازسازی ZIP پنل cPanel و گیت انتشار فاز ۳

## 🎯 هدف (Goal)
تحویل بستهٔ نهایی قابل استقرار: `README` کامل و به‌روز (همهٔ قابلیت‌های فاز ۲/۳)، ZIP تمیز cPanel بازبینی‌شده، پاک‌سازی باقیمانده‌های جزئی و اجرای گیت نهایی انتشار.

## 🔧 مشخصات فنی (Technical Spec)
- **README (`README.md`):** بخش قابلیت‌های فاز ۲ (ورود گروهی Excel، بچ/انقضا، جستجوی سراسری، وفاداری+نوار پیشرفت، B2B/فالوآپ/برچسب فصلی، اقساط و چک صیادی، خروجی Excel/PDF مشتریان، تحلیل‌ها و نمودار، صف و بات بله/تلگرام، اعلانات و ممیزی، بکاپ PHP خالص)، بخش فاز ۳ (نتایج ممیزی‌ها)، روش ساخت ZIP (`php cli/build-cpanel-zip.php`)، نصب روی cPanel بدون ترمینال (گام‌به‌گام)، Cron Job برای `cron/worker.php`، پیش‌نیازها و چک‌لیست تست روی MySQL واقعی (نصب، ورود، مشتری، فاکتور+چاپ/PDF، اقساط/چک، خروجی‌ها، بکاپ/ریستور، بات آزمایشی).
- **پاک‌سازی:** حذف ایمپورت استفاده‌نشدهٔ `FinanceRepository` در `app/Controllers/CustomerController.php` و هر مورد مشابه یافت‌شده در ممیزی.
- **ZIP:** اجرای `cli/build-cpanel-zip.php` به مسیر موقت و راستی‌آزمایی با Python `zipfile`: وجود `index.php`/`app/`/`vendor/`/`assets/`/مایگریشن‌ها، و عدم وجود `.git`، `node_modules`، `tests`، `docs`، `resources`، `storage/config/{app.php,installed.lock}`، `package.json` و سورس‌های توسعه؛ ZIP موقت پس از تأیید حذف شود.
- **Docs sync:** به‌روزرسانی `docs/02_STATUS.md` (فاز ۳ کامل، گیت انتشار) و `docs/03_ROADMAP.md` (تیک تسک‌های فاز ۳ + لینک‌ها).
- **Final gate checks:** بازتولید CSS، `php -l` (یا Lint معادل کل درخت)، `php tests/run.php` کامل، اسکن `TODO|FIXME` و CDN خارجی (`http://`/`https://` در دارایی‌ها جز مستندات/کامنت‌های مجاز)، و Smoke تست مسیرهای اصلی با پیش‌نمایش زنده در صورت امکان.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] `README.md` تمام قابلیت‌های فاز ۲/۳ و راهنمای کامل نصب cPanel + Cron + چک‌لیست MySQL واقعی را داشته باشد.
- [ ] ZIP cPanel بازسازی و ساختار آن راستی‌آزمایی شود (بدون فایل حساس/توسعه).
- [ ] سوئیت کامل سبز، بدون `TODO`/`FIXME` و بدون CDN؛ وضعیت پروژه در `02_STATUS`/`03_ROADMAP` نهایی شود و گیت فاز ۳ برای تأیید کاربر آماده گردد.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:**
  - `README.md` (rewritten: Phase 2 features, Phase 3 audit results, cPanel no-terminal guide, cron, real-MySQL checklist, ZIP build)
  - `app/Controllers/CustomerController.php` (removed unused `FinanceRepository` import)
  - `docs/02_STATUS.md`, `docs/03_ROADMAP.md` (Phase 3 complete)
- **Test Results:**
  - Full suite: 106/106 passed, 1845 assertions (SQLite in-memory).
  - Lint: 165/165 PHP files clean (`php -l` equivalent).
  - Scans: no TODO/FIXME in runtime code or assets; no external CDN references.
  - Unused-import sweep over touched files: only the removed one was found.
- **ZIP Verification:**
  - Built via `php cli/build-cpanel-zip.php /tmp/crm-gaz-cpanel-p3.zip`: 759 files / 881 entries / 3,511,209 bytes (pre-polish: 759 / 881 / 3,505,609).
  - Python zipfile check: index/app/vendor/assets/migrations/seeder/cron present; .git, node_modules, tests, docs, resources, dist, package files and storage/config secrets absent. Temporary ZIP deleted after verification.
