---
id: P1-T06
title: RBAC and Row-Level Data Isolation
phase: 1
priority: Critical
status: TODO
dependencies: [P1-T05]
persona: Security Agent
req_ref: [FR-04, FR-08, FR-12, NFR]
---

## 🎯 هدف (Goal)
دسترسی هر نقش را در backend اعمال کن تا فروشنده نتواند مشتری، فاکتور، جست‌وجو یا خروجی فروشندهٔ دیگر را با تغییر URL یا شناسه ببیند. امنیت نباید به مخفی‌کردن دکمه‌ها در رابط کاربری متکی باشد.

## 📋 محدوده و مشخصات فنی (Scope & Technical Specs)
- Implement centralized role/permission policies and query scopes for `Super Admin`, `Sales Manager`, and `Sales Representative`.
- Default policy: Super Admin has full access; Sales Manager has operational cross-rep access; Sales Representative is scoped to records assigned to that user.
- Apply authorization before fetch/update/export and return 404 or 403 consistently for unauthorized resource IDs.
- Add reusable ownership filters for customers, invoices, profile history, search results, dashboards, and future exports.
- Keep the Phase 1 role matrix fixed in application configuration/seed data; do not add a custom role builder.

## 🚫 خارج از محدوده (Out of Scope)
- مجوزهای سفارشی قابل ساخت توسط مدیر و دسترسی چندتیمی در فازهای بعد بررسی می‌شوند.

## 🧪 برنامهٔ آزمون (Test Plan)
- **Unit Tests:** Permission matrix and ownership-scope policy for each role.
- **Integration / API & Security Tests:** Rep A attempts to view/edit/search/export Rep B records; manager and Super Admin positive cases; IDOR tests must return 403/404 without leaking names or counts.
- **UI / E2E / Manual Checks:** Verify navigation hides unavailable actions while direct URL/API calls remain denied server-side.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] هر query مشتری/فاکتور/گزارش فروشنده، scope کاربر را در backend اعمال کند.
- [ ] دسترسی Rep A به رکورد Rep B با URL مستقیم، فرم و جست‌وجو رد شود.
- [ ] هیچ جزئیات حساس یا تعداد رکوردهای غیرمجاز در پاسخ خطا افشا نشود.
- [ ] آزمون‌ها نقش مدیر و Super Admin را نیز مطابق ماتریس تأیید کنند.
- [ ] هیچ `TODO`، placeholder، خطای lint یا type-check در بخش تکمیل‌شده باقی نماند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:** در انتظار اجرا.
- **Test Results:** هنوز اجرا نشده.
- **Notes / Risks:** هر endpoint/گزارش جدید باید از policyهای مرکزی استفاده کند؛ کنترل دسترسی در UI کافی نیست.