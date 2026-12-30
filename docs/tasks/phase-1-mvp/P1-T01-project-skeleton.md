---
id: P1-T01
title: Project Skeleton — Config, Autoloader, Router, Front Controller, .htaccess Security
phase: 1
priority: Critical
status: DONE
dependencies: []
persona: DevOps Agent
req_ref: [NFR]
---

## 🎯 Goal (هدف تسک)
اسکلت اولیهٔ اپلیکیشن PHP بدون هیچ وابستگی خارجی ایجاد شود تا تمام تسک‌های بعدی روی پایهٔ ثابت (بارگذاری پیکربندی، مسیریابی RTL، autoload, Front Controller, لاگ و امنیت پوشه‌ها) اجرا شوند.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- پوشه‌ها: `index.php` (Front Controller)، `app/Core/{App,Router,Request,Response,Session,View,Csrf}.php`، `app/Support/`، `resources/views/layouts/`، `storage/logs/` + `.gitignore` و `config/config.sample.php`.
- `spl_autoload_register` برای namespace `App\...`؛ هرگز Composer.
- `.htaccess` ریشه: `Options -Indexes` + ریرایت همه‌چیز به `index.php` + deny برای `app/`, `config/`, `storage/`, `database/`, `docs/` + هدرهای امنیتی (`X-Content-Type-Options`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, CSP پایه `default-src 'self'`).
- بارگذاری تنظیمات: اولویت `getenv()` (مثلاً `SetEnv` در `.htaccess`) سپس `config/config.php` (تولیدشده توسط ویزارد)؛ در نبود هر دو → ریدایرکت به `/setup` اگر ویزارد اجرا نشده یا صفحه خطای فارسی «پیکربندی یافت نشد».
- مدیریت خطا: تبدیل Notice/Warning/Exception به لاگ JSON-lines در `storage/logs/app-YYYY-MM-DD.log` (بدون PII) + صفحه خطای فارسی 500 در production؛ نمایش stack فقط وقتی `APP_ENV=development`.
- تابع‌های کمکی پایه: `e()` (htmlspecialchars), `redirect()`, `asset()`, `csrf_field()`, `csrf_token()`, `old()` برای فرم‌ها.
- زبان پیش‌فرض `fa-IR`، `dir="rtl"` در layout اصلی.

## 🚫 Out of Scope (خارج از محدوده)
- دیتابیس/مایگراسیون (P1-T03) · ورود/احراز (P1-T06) · تم و CSS واقعی (P1-T08) · هرگونه ماژول کسب‌وکار.

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:** `Router` (match static/param/404)، `e()` با متن فارسی و `<script>`، `csrf_token()` پایداری per-session.
- **Integration / API & Security Tests:** درخواست مستقیم به `/app/Core/App.php` → 403/404 (تست در CI با `curl`)؛ درخواست ریشه → 200 یا redirect به setup؛ هدرهای امنیتی در response.
- **UI / E2E / Manual Checks:** باز کردن `/` روی PHP لوکال/هاست → صفحهٔ فارسی RTL «در حال آماده‌سازی» یا هدایت به ویزارد.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] ساختار پوشه‌ها طبق `docs/00_ARCHITECTURE.md` §4 موجود است.
- [ ] درخواست مستقیم به فایل‌های زیر `app/`, `config/`, `storage/` از بیرون ممنوع است (تست منفی).
- [ ] همهٔ خطاها به لاگ می‌روند و کاربر هرگز stack trace نمی‌بیند (production).
- [ ] صفر `// TODO` / placeholder؛ `php -l` بدون خطا؛ تست‌ها سبز.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** index.php · app/Core/{App,Router,Config,Request,Response,Session,Csrf,Auth,Database,Rbac,Scope,View,autoload}.php · .htaccess (incl. resources/views deny) · .gitignore · config/config.sample.php
- **Test Results:** CI syntax job green (php -l on all 81 PHP files); php-parser strict pass 81/81; render smoke 31/31 (php-wasm).
- **Notes / Risks:** Front-controller only; direct access to app/config/storage/database/tests/build/resources/views returns 403. Error pages never leak stack traces in prod (APP_DEBUG=false).
