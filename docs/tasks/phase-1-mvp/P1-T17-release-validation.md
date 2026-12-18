---
id: P1-T17
title: End-to-End Validation and cPanel Release Package
phase: 1
priority: Critical
status: TODO
dependencies: [P1-T01, P1-T02, P1-T03, P1-T04, P1-T05, P1-T06, P1-T07, P1-T08, P1-T09, P1-T10, P1-T11, P1-T12, P1-T13, P1-T14, P1-T15, P1-T16]
persona: QA Agent
req_ref: [FR-00, FR-01, FR-02, FR-03, FR-07, FR-08, FR-11, FR-12, NFR]
---

## 🎯 هدف (Goal)
کل مسیرهای حیاتی MVP را یکپارچه آزمون کن و بسته‌ای آماده کن که روی cPanel با بارگذاری فایل و مرورگر نصب شود. پیش از درخواست تأیید فاز ۱، نتیجهٔ آزمون‌ها و محدودیت‌های واقعی هاست باید شفاف گزارش شوند.

## 📋 محدوده و مشخصات فنی (Scope & Technical Specs)
- Run the complete PHPUnit suite, static analysis, coding standards, MySQL integration suite, and browser E2E regression suite.
- Validate clean install, wizard lock, login/roles, customer creation/duplicate privacy, staff reassignment, product stock, invoice/tax/rollback, A4/thermal PDF, search, dashboard, and scoped exports.
- Build a cPanel split-layout release archive with production dependencies and local assets; exclude tests, development config, secrets, logs, and writable user data.
- Perform a manual install using cPanel File Manager/phpMyAdmin/browser only on a compatible Apache/PHP/MySQL environment; document PHP/extensions, permissions, HTTPS, rewrite, and rollback steps in Persian admin/deployment docs.
- Run an available load smoke test targeting 100 authenticated concurrent users. If no representative host/plan is available, explicitly mark capacity unverified rather than claiming it passed.

## 🚫 خارج از محدوده (Out of Scope)
- استقرار مستقیم روی حساب واقعی کاربر، تضمین ظرفیت نامحدود، ساخت Docker/VPS deployment و تولید دادهٔ واقعی.

## 🧪 برنامهٔ آزمون (Test Plan)
- **Unit Tests:** Full regression and financial/date edge cases across all modules.
- **Integration / API & Security Tests:** IDOR matrix, CSRF, installer lock, file exposure, upload/path traversal, SQL injection, XSS, transaction rollback, and scoped exports.
- **UI / E2E / Manual Checks:** Complete workflows on desktop/tablet/mobile and verify cPanel installation without terminal; inspect PDF/Excel/CSV output.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] تمام آزمون‌های جدید و رگرسیون، lint و type/static analysis سبز باشند.
- [ ] سناریوهای حیاتی MVP از نصب تا فاکتور و گزارش end-to-end اجرا شوند.
- [ ] بستهٔ انتشار بدون secret و development artifact باشد و نصب مرورگری مستند شود.
- [ ] جداسازی ردیفی و قفل ویزارد با آزمون منفی اثبات شوند.
- [ ] نتیجهٔ هدف ۱۰۰ کاربر هم‌زمان روی محیط معادل ثبت شود یا به‌صورت شفاف «تأییدنشده» بماند.
- [ ] `docs/02_STATUS.md`، `docs/03_ROADMAP.md` و گزارش تسک‌های انجام‌شده به‌روزرسانی شوند.
- [ ] هیچ `TODO`، placeholder، خطای lint یا type-check در بخش تکمیل‌شده باقی نماند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:** در انتظار اجرا.
- **Test Results:** هنوز اجرا نشده.
- **Notes / Risks:** پلن و مشخصات واقعی هاست برای تأیید ظرفیت و مسیرهای انتشار لازم است.