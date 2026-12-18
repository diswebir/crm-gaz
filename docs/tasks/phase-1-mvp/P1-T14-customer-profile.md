---
id: P1-T14
title: Core 360-Degree Customer Profile
phase: 1
priority: High
status: TODO
dependencies: [P1-T07, P1-T12]
persona: Frontend Agent
req_ref: [FR-03]
---

## 🎯 هدف (Goal)
یک صفحهٔ یکپارچه برای شناخت مشتری فراهم کن تا فروشنده بتواند اطلاعات پایه و سابقهٔ خرید مجاز را در یک نگاه ببیند. مجموع خرید و مدت عضویت باید از داده‌های معتبر محاسبه شود، نه مقادیر دستی یا mock.

## 📋 محدوده و مشخصات فنی (Scope & Technical Specs)
- Build a customer profile view with core identity/contact/address/channel, assigned salesperson, Jalali birth date, registration date, notes, and organization basics.
- Calculate invoice history, order count, lifetime spend, and membership duration from persisted records; apply the same RBAC scope as customer detail routes.
- Show product lines, invoice status, payment status, shipping preferences, and navigation to authorized invoice detail/print views.
- Provide accessible empty states for customers with no purchases and use UTC/Jalali formatting services from P1-T03.
- Defer loyalty tier/progress, installment/check status, and interaction scheduling to Phase 2.

## 🚫 خارج از محدوده (Out of Scope)
- امتیازدهی وفاداری، سررسید چک/قسط، تحلیل AI و ثبت پیگیری زمان‌بندی‌شده.

## 🧪 برنامهٔ آزمون (Test Plan)
- **Unit Tests:** LTV/order-count/membership calculations, refunded/voided invoice handling, and date display.
- **Integration / API & Security Tests:** Rep A cannot load Rep B profile/history via direct URL; aggregates only include authorized invoices.
- **UI / E2E / Manual Checks:** Verify Persian profile layout, organization contact display, invoice navigation, and no-purchase state on mobile/desktop.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] سابقهٔ خرید، تعداد سفارش، مجموع خرید و مدت عضویت از DB محاسبه شوند.
- [ ] تاریخ تولد شمسی و اطلاعات پایهٔ مشتری/سازمان خوانا و قابل اصلاح باشند.
- [ ] صفحه و aggregateها جداسازی ردیفی نقش را رعایت کنند.
- [ ] دادهٔ خالی بدون placeholder یا mock به شکل مناسب نمایش داده شود.
- [ ] هیچ `TODO`، placeholder، خطای lint یا type-check در بخش تکمیل‌شده باقی نماند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:** در انتظار اجرا.
- **Test Results:** هنوز اجرا نشده.
- **Notes / Risks:** سیاست محاسبهٔ LTV برای فاکتور void/refund باید با قواعد مالی همان تسک فاکتور هماهنگ باشد.