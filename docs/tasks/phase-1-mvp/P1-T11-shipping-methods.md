---
id: P1-T11
title: Configurable Shipping Methods
phase: 1
priority: Medium
status: TODO
dependencies: [P1-T04, P1-T06]
persona: Backend Agent
req_ref: [FR-16]
---

## 🎯 هدف (Goal)
روش‌های ارسال را در تنظیمات قابل مدیریت کن تا فروشنده هنگام صدور فاکتور، روش و هزینهٔ درست را انتخاب کند. اطلاعات ارسال فاکتور پس از صدور باید برای گزارش و پیگیری ثابت بماند.

## 📋 محدوده و مشخصات فنی (Scope & Technical Specs)
- Implement manager-only CRUD/activation for shipping methods: in-store pickup, courier, post, Tipax, and freight; allow custom labels.
- Validate non-negative fee, optional tracking code, and delivery status; apply RBAC and audit sensitive method changes.
- Persist selected method, fee, tracking code, and status as invoice snapshot fields in P1-T12 so later setting edits do not mutate issued invoices.
- Support customer shipping preference as a default hint only; invoice selection remains explicit.

## 🚫 خارج از محدوده (Out of Scope)
- Carrier API integrations, live shipping rates, online-store fulfillment synchronization, and automated tracking notifications.

## 🧪 برنامهٔ آزمون (Test Plan)
- **Unit Tests:** Fee validation, method activation, tracking-code length, and status transitions.
- **Integration / API & Security Tests:** Non-manager settings access denied; inactive method cannot be selected for a new invoice; old invoice snapshot remains unchanged after method edit.
- **UI / E2E / Manual Checks:** Persian settings form and invoice shipping selection on desktop/mobile.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] مدیر روش ارسال را ایجاد، ویرایش و غیرفعال کند.
- [ ] هزینهٔ ارسال منفی پذیرفته نشود و انتخاب روش غیرفعال برای فاکتور جدید رد شود.
- [ ] فاکتور روش/هزینه/کد رهگیری/status انتخاب‌شده را snapshot کند.
- [ ] تغییر تنظیمات روش ارسال فاکتورهای قبلی را تغییر ندهد.
- [ ] هیچ `TODO`، placeholder، خطای lint یا type-check در بخش تکمیل‌شده باقی نماند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:** در انتظار اجرا.
- **Test Results:** هنوز اجرا نشده.
- **Notes / Risks:** مسیرهای پیک و باربری ممکن است به فیلدهای تکمیلی در فاز بعد نیاز داشته باشند.