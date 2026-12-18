---
id: P1-T13
title: بسته استقرار cPanel و راهنمای نصب فارسی
phase: 1
priority: High
status: TODO
dependencies: [P1-T11, P1-T12]
persona: DevOps
req_ref: [FR-00, NFR]
---

## 🎯 Goal (هدف تسک)
یک بسته ZIP استقرار تولید کنیم که کاربر **فقط با File Manager و مرورگر** (بدون ترمینال) روی هاست cPanel نصبش کند، همراه با راهنمای گام‌به‌گام فارسی و چک‌لیست راستی‌آزمایی.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- **`tools/build-zip.sh`** (اسکریپت توسعه — اجرایی در sandbox):
  1. کامپایل CSS (`tools/build-css.sh`) + کپی vendor JS/fonst در صورت نیاز.
  2. کپی درخت تمیز به `dist/crm-gaz/`: `app/`, `system/`, `public/`, `writable/` (خالی به‌جز `.gitkeep`)، `env` (به‌نام `env.txt` برای جلوگیری از بازنویسی `.env` موجود؟ — **تصمیم:** فایل `env` با نام اصلی؛ راهنما می‌گوید کپی به `.env`)، بدون `docs/`, `tests/`, `tools/`, `node_modules/`, `dist/`, `.git/`, `package.json`.
  3. حذف فایل‌های توسعه: `phpunit.xml.dist`, `preload.php` (اگر لازم نباشد).
  4. تنظیم permission: پوشه‌ها 755، فایل‌ها 644 (داخل ZIP).
  5. تولید `dist/crm-gaz-deploy.zip` + `dist/SHA256SUMS.txt`.
  6. اعتبارسنجی: فهرست ZIP شامل `public/index.php`, `system/`, `writable/` باشد؛ حجم < 30MB.
- **`docs/INSTALL_cpanel.md` (راهنمای فارسی — سند تحویلی اصلی کاربر):**
  1. پیش‌نیازها: PHP ≥ نسخه ثبت‌شده (MultiPHP Manager)، اکستنشن‌ها (جدول ✓/✗ + نحوه فعال‌سازی در cPanel)، دیتابیس MySQL.
  2. آپلود و Extract با File Manager.
  3. ساخت دیتابیس + کاربر + «Add User to Database» با All Privileges.
  4. Document Root: روش A (تغییر به `public/` زیرپوشه) و روش B (انتقال محتوای public به public_html + اصلاح مسیرها در `index.php` — با اسکرین‌شات‌توضیحی متنی).
  5. ساخت `.env` از روی `env` + جدول پارامترها (نمونه مقادیر).
  6. مجوز `writable/` (755) + عیب‌یابی «صفحه سفید» (php_errorlog، `display_errors` در .env).
  7. بازدید از سایت → ویزارد نصب (خلاصه ۵ گام).
  8. AutoSSL/HTTPS و `baseURL`.
  9. Cron (فعلاً «لازم نیست» + آمادگی فاز ۲: نمونه دستور `curl` در Cron Jobs cPanel).
  10. پشتیبان‌گیری دستی (phpMyAdmin) + جای فایل‌های آپلودی.
  11. عیب‌یابی رایج: خطای دیتابیس، دسترسی writable، نسخه PHP، حذف/بازنشانی ویزارد با `WIZARD_RESET=1`.
- **`docs/02_STATUS.md` + `03_ROADMAP.md`** به‌روزرسانی + ثبت نسخه بسته در DECISIONS.
- **راستی‌آزمایی داخلی:** اسکریپت `tools/verify-package.sh` — استخراج ZIP در پوشه موقت، اجرای `tools/check-env.php` با PHP موجود، اجرای `tests/run.php` روی نسخه استخراج‌شده (با DB تست محلی) برای اطمینان از اینکه بسته خودکفا است.

## 🚫 Out of Scope (خارج از محدوده)
- استقرار واقعی روی هاست کاربر (کاربر انجام می‌دهد — راهنما کمک می‌کند).
- Docker/CI/CD خودکار (Phase 2/3 طبق نقشه اصلی — در ADR-001 فعلاً منتفی است).
- بازنویسی فاز ۳ README نهایی (فقط INSTALL_cpanel.md در این تسک).

## 🧪 Test Plan (استراتژی تست)
- **Integration:** `tests/feature/PackageBuildTest.php` — اجرای منطق build (به‌صورت تابع PHP قابل تست یا shell در صورت موجود بودن) روی پروژه جاری: ساختار خروجی، غیبت فایل‌های ممنوعه (tests/, docs/, node_modules)، وجود `public/index.php`.
- **Integration:** `tests/feature/ExtractedPackageTest.php` — استخراج به `dist/_smoke/` + اجرای هارنس تست‌ها با ریشه جدید (بوت موفق + یک تست ویزارد).
- **دستی (شبیه‌سازی بدون ترمینال):** باز کردن ZIP در File Manager شبیه‌سازی‌شده (unzip استاندارد) و دنبال کردن راهنما با چشم — هر مرحله باید بدون نیاز به SSH قابل انجام باشد؛ نتیجه در Execution Log.
- **چک‌لیست:** حجم، SHA256، نسخه فریم‌ورک درج‌شده.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] `dist/crm-gaz-deploy.zip` ساخته و verify شد (استخراج + تست سبز).
- [ ] `docs/INSTALL_cpanel.md` کامل و فارسی است (۱۱ بخش بالا پوشش).
- [ ] راهنما هیچ گام SSH/terminal ندارد.
- [ ] `php tests/run.php` سبز؛ بدون TODO/placeholder.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز شد.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
- **Test Results:**
- **Notes / Risks:**
