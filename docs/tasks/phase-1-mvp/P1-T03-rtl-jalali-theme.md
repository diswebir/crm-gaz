---
id: P1-T03
title: RTL, Jalali, and Base Theme Foundation
phase: 1
priority: High
status: TODO
dependencies: [P1-T01, P1-T02]
persona: Frontend Agent
req_ref: [FR-00, FR-15, FR-18, NFR]
---

## 🎯 هدف (Goal)
یک پایهٔ رابط فارسی و راست‌چین فراهم کن تا همهٔ صفحات از زبان، تاریخ شمسی، فونت و حالت نمایش یکسان استفاده کنند. فاز ۱ زیرساخت حالت روشن/تیره و یک پالت پایه را می‌سازد؛ پنج پالت کامل برای فاز بعدی است.

## 📋 محدوده و مشخصات فنی (Scope & Technical Specs)
- Create a shared `fa-IR`, `dir="rtl"` application layout with locally bundled Bootstrap RTL and Vazirmatn assets; do not use runtime CDNs.
- Add a pinned Jalali conversion dependency and a single date/time formatting service using UTC persistence and `Asia/Tehran` display.
- Implement CSS variable tokens for one accessible base palette and light/dark/system modes; persist an authenticated user's preference through `user_preferences`.
- Provide reusable Persian number, currency, date, form validation, and empty/error state helpers.
- Keep all labels/messages in Persian; source identifiers and comments remain English.

## 🚫 خارج از محدوده (Out of Scope)
- پنج پالت نهایی، اعلان‌های داخلی، طراحی همهٔ صفحات دامنه و PDF فاکتور در این تسک انجام نمی‌شوند.

## 🧪 برنامهٔ آزمون (Test Plan)
- **Unit Tests:** Gregorian/Jalali conversion, leap-year boundaries, Tehran timezone, number/currency formatting, and theme preference resolution.
- **Integration / API & Security Tests:** Verify preference is user-scoped and one user's theme cannot modify another user's settings.
- **UI / E2E / Manual Checks:** Check RTL navigation/forms at mobile, tablet, and desktop widths; verify no external asset requests and readable contrast in both modes.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] همهٔ صفحات پایه `fa-IR` و RTL باشند و فونت محلی بارگذاری شود.
- [ ] زمان‌ها در backend با UTC ذخیره و در رابط با Tehran/Jalali نمایش داده شوند.
- [ ] حالت روشن، تیره و system بدون flicker آشکار کار کند و برای کاربر واردشده ذخیره شود.
- [ ] آزمون مرز سال کبیسهٔ شمسی و تغییر روز/منطقهٔ زمانی سبز باشد.
- [ ] هیچ `TODO`، placeholder، خطای lint یا type-check در بخش تکمیل‌شده باقی نماند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:** در انتظار اجرا.
- **Test Results:** هنوز اجرا نشده.
- **Notes / Risks:** نسخهٔ نهایی کتابخانهٔ Jalali باید در برابر PHP و افزونه‌های موجود روی هاست آزمایش شود.