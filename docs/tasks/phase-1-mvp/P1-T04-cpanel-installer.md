---
id: P1-T04
title: cPanel Browser Installation Wizard
phase: 1
priority: Critical
status: TODO
dependencies: [P1-T02, P1-T03]
persona: Backend Agent
req_ref: [FR-00, NFR]
---

## 🎯 هدف (Goal)
به مدیر اجازه بده برنامه را از مرورگر و بدون SSH، Composer یا ترمینال روی cPanel نصب کند. ویزارد پس از تنظیم پایگاه داده، مدیر اصلی و برند را بسازد و بعد از پایان برای همیشه قفل شود.

## 📋 محدوده و مشخصات فنی (Scope & Technical Specs)
- Build a first-run route with prerequisite, PHP extension, writable-path, HTTPS, and MySQL connection health checks.
- Accept DB credentials over HTTPS, store configuration outside the public document root, and run versioned migrations through a restricted installer service.
- Create the initial Super Admin using `password_hash()`; configure factory name, logo/favicon references, contact details, invoice header/footer, Toman/Rial display, and base theme.
- Persist an installation lock in the database and private filesystem; deny installer access after completion. Re-opening is allowed only through a documented server-side environment flag/recovery procedure.
- Escape all rendered values, use CSRF protection, rate-limit setup attempts, and never log passwords or DB credentials.

## 🚫 خارج از محدوده (Out of Scope)
- ساخت پنل عمومی مدیریت تمام تنظیمات و پالت‌های فاز بعد؛ ابزار بازیابی با دسترسی مستقیم به DB/هاست نیز جایگزین ویزارد نیست.

## 🧪 برنامهٔ آزمون (Test Plan)
- **Unit Tests:** Prerequisite validation, password handling, setup lock state, and currency/theme defaults.
- **Integration / API & Security Tests:** Fresh-install migration, invalid DB credentials, repeated request, CSRF failure, traversal attempts, and access to installer after lock must be denied.
- **UI / E2E / Manual Checks:** Complete install using only a browser and cPanel-style file/database setup; verify no terminal step and Persian setup messages.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] نصب تمیز با بستهٔ آماده و مرورگر انجام شود؛ اجرای CLI/Composer روی هاست لازم نباشد.
- [ ] تنظیمات و logهای خصوصی از `public_html` قابل دریافت نباشند.
- [ ] پس از اتمام نصب، مسیر installer قفل و آزمون دسترسی مجدد رد شود.
- [ ] کاربر Super Admin، تنظیمات white-label، ارز و پالت پایه ساخته شوند.
- [ ] هیچ رمز یا credential در log یا پاسخ خطای مرورگر افشا نشود.
- [ ] هیچ `TODO`، placeholder، خطای lint یا type-check در بخش تکمیل‌شده باقی نماند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:** در انتظار اجرا.
- **Test Results:** هنوز اجرا نشده.
- **Notes / Risks:** مجوز نوشتن پوشهٔ خصوصی و روش split بین `public_html` و کد برنامه باید روی پلن واقعی تأیید شود.