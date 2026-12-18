---
id: P1-T05
title: Authentication and Session Security
phase: 1
priority: Critical
status: TODO
dependencies: [P1-T04]
persona: Backend Agent
req_ref: [FR-08, NFR]
---

## 🎯 هدف (Goal)
ورود امن کارکنان را فراهم کن تا فقط حساب‌های فعال بتوانند به CRM دسترسی داشته باشند. اعتبارنامه و نشست باید در برابر حدس رمز، سرقت نشست و درخواست‌های جعلی محافظت شوند.

## 📋 محدوده و مشخصات فنی (Scope & Technical Specs)
- Implement login, logout, password change/reset-by-admin, and active/deactivated account checks using CodeIgniter session services.
- Hash passwords with PHP `password_hash()` and verify with `password_verify()`; rotate session ID after authentication and privilege changes.
- Enforce CSRF for state-changing forms, secure cookie flags under HTTPS, idle timeout, and DB-backed login throttling/temporary lockout.
- Return Persian, non-enumerating authentication errors; do not reveal whether an email/username exists.
- Add login audit events without recording passwords, tokens, or session IDs.

## 🚫 خارج از محدوده (Out of Scope)
- ورود یکپارچه، MFA، بازیابی ایمیل/SMS و BYOK key management در این فاز نیستند.

## 🧪 برنامهٔ آزمون (Test Plan)
- **Unit Tests:** Password hashing, verification, lockout threshold, timeout, and account activation rules.
- **Integration / API & Security Tests:** Invalid credentials, brute-force throttling, CSRF rejection, session fixation, deactivated user, and logout invalidation.
- **UI / E2E / Manual Checks:** Persian login/logout flow, keyboard navigation, and secure cookie inspection under HTTPS.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] رمز خام در DB، log یا response ذخیره/نمایش داده نشود.
- [ ] نشست پس از ورود شناسهٔ جدید بگیرد و پس از خروج بی‌اعتبار شود.
- [ ] درخواست تغییردهندهٔ بدون CSRF token رد شود.
- [ ] ورود پرتکرار محدود و پاسخ‌ها برای حساب معتبر/نامعتبر غیرقابل‌شمارش باشند.
- [ ] هیچ `TODO`، placeholder، خطای lint یا type-check در بخش تکمیل‌شده باقی نماند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:** در انتظار اجرا.
- **Test Results:** هنوز اجرا نشده.
- **Notes / Risks:** ارسال ایمیل بازیابی در محدودهٔ این فاز نیست؛ تغییر رمز از مسیر امن مدیر انجام می‌شود.