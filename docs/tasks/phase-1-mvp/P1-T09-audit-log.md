---
id: P1-T09
title: Append-Only Audit Events
phase: 1
priority: High
status: TODO
dependencies: [P1-T08]
persona: Security Agent
req_ref: [ENH-05, FR-08, NFR]
---

## 🎯 هدف (Goal)
ثبت قابل جست‌وجوی رویدادهای حساس را فراهم کن تا انتقال مشتری، تغییر کارمند و تغییرات مالی/موجودی قابل پیگیری باشند. کاربران برنامه نباید بتوانند سابقهٔ ممیزی را ویرایش یا حذف کنند.

## 📋 محدوده و مشخصات فنی (Scope & Technical Specs)
- Create `audit_events` with actor ID snapshot, UTC timestamp, event type, target type/ID, request correlation ID, and minimal before/after metadata.
- Provide a single append-only audit service; prohibit update/delete operations from application routes and repositories.
- Record customer transfer, staff activation/deactivation, customer sensitive changes, product price/stock changes, settings changes, and future invoice/check events as their modules are added.
- Redact credentials, session IDs, payment secrets, and unnecessary personal data; scope audit viewing to authorized management roles.
- Document that application-level append-only controls do not protect against a hosting/DB owner with direct write access.

## 🚫 خارج از محدوده (Out of Scope)
- SIEM integration، external immutable storage و ادعای مصونیت رمزنگاری‌شده در برابر مالک هاست.

## 🧪 برنامهٔ آزمون (Test Plan)
- **Unit Tests:** Event schema validation and metadata redaction.
- **Integration / API & Security Tests:** Verify audit records are created for transfers/staff changes, cannot be updated/deleted through the application, and are not visible to a Sales Representative.
- **UI / E2E / Manual Checks:** Management audit listing shows Persian labels, UTC/Jalali display, filters, and no secret fields.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] رویدادهای تعریف‌شده هنگام عمل حساس ثبت شوند و actor/زمان/هدف داشته باشند.
- [ ] هیچ route یا repository عادی برای ویرایش/حذف رویداد ممیزی وجود نداشته باشد.
- [ ] دادهٔ حساس در metadata و گزارش ممیزی redacted باشد.
- [ ] دسترسی مشاهده فقط به نقش مجاز مدیریتی داده شود.
- [ ] هیچ `TODO`، placeholder، خطای lint یا type-check در بخش تکمیل‌شده باقی نماند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:** در انتظار اجرا.
- **Test Results:** هنوز اجرا نشده.
- **Notes / Risks:** برای ادعای immutability در برابر دسترسی مستقیم به MySQL باید در آینده از storage/backup خارج از هاست استفاده شود.