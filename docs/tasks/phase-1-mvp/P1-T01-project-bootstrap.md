---
id: P1-T01
title: Project Bootstrap and Test Harness
phase: 1
priority: Critical
status: TODO
dependencies: []
persona: Backend Agent
req_ref: [FR-00, NFR]
---

## 🎯 هدف (Goal)
پایهٔ فنی برنامه را طوری آماده کن که توسعه و آزمون محلی ساختارمند باشد و نسخهٔ انتشار بدون ترمینال روی cPanel نصب شود. وابستگی‌های زمان اجرا باید در بستهٔ انتشار موجود باشند و هیچ راز یا اطلاعات واقعی هاست در مخزن ذخیره نشود.

## 📋 محدوده و مشخصات فنی (Scope & Technical Specs)
- Initialize a CodeIgniter 4 application for PHP 8.2+ with a pinned `composer.lock` and environment-based/private configuration.
- Establish `app/`, `public/`, `writable/`, `tests/`, and `docs/` conventions; keep `vendor/` and build artifacts out of Git.
- Configure PHPUnit, coding standards, static analysis, and documented local test commands.
- Define a release build that bundles production Composer dependencies and local frontend assets; production cPanel must not require Composer, Node.js, SSH, or Docker.
- Add safe defaults for error handling and ensure secrets are excluded from logs and repository history.

## 🚫 خارج از محدوده (Out of Scope)
- پیاده‌سازی قابلیت‌های کسب‌وکار، ویزارد نصب نهایی و تولید فایل انتشار نهایی.

## 🧪 برنامهٔ آزمون (Test Plan)
- **Unit Tests:** Application bootstrap, configuration loading, and a basic route/controller response.
- **Integration / API & Security Tests:** Verify invalid or absent secrets fail safely and no public route exposes private configuration.
- **UI / E2E / Manual Checks:** Confirm local assets load without external CDN requests and a clean checkout boots in the documented development environment.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] برنامه با نسخهٔ PHP هدف اجرا شود و پیکربندی محیط توسعه مستند باشد.
- [ ] PHPUnit و static analysis اجرا شوند و نتیجهٔ سبز داشته باشند.
- [ ] وابستگی‌ها در فایل lock ثبت شوند؛ `vendor/` و artifact انتشار وارد Git نشوند.
- [ ] بستهٔ تولیدی بتواند همهٔ وابستگی‌های runtime را بدون دانلود در هاست فراهم کند.
- [ ] هیچ رمز/کلید/دادهٔ واقعی یا مسیر خصوصی هاست در مخزن وجود نداشته باشد.
- [ ] هیچ `TODO`، placeholder، خطای lint یا type-check در بخش تکمیل‌شده باقی نماند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:** در انتظار اجرا.
- **Test Results:** هنوز اجرا نشده.
- **Notes / Risks:** سازگاری نسخه‌های dependency با PHP واقعی هاست در P1-T17 دوباره بررسی می‌شود.