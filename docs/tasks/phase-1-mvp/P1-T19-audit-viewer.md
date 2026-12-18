---
id: P1-T19
title: Audit Log Viewer — Immutable, Admin-Only, Filterable (Completes ENH-05)
phase: 1
priority: Medium
status: DONE
dependencies: [P1-T06]
persona: Security Agent
req_ref: [ENH-05]
---

## 🎯 Goal (هدف تسک)
لاگ ممیزی غیرقابل‌تغییر که در سراسر سیستم نوشته می‌شود (T06/T07/T11/T14/T16) یک صفحهٔ مشاهدهٔ ادمین-محور با فیلتر (تاریخ جلالی/کاربر/نوع عملیات) بگیرد — کامل‌کنندهٔ ENH-05.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- مسیر `/audit` (فقط `audit.view` — super_admin و sales_manager): جدول RTL با ستون‌ها: زمان جلالی، کاربر (نام+نقش)، عملیات (برچسب فارسی: `auth.locked`→«قفل لاگین»، `customer.transfer`→«انتقال مشتری», `staff.deactivate`→«غیرفعال‌سازی کارکن», `invoice.create/cancel`→…، `stock.adjust`→«اصلاح موجودی», `settings.update`→«تغییر تنظیمات»)، موجودیت (نوع + #id + لینک در صورت وجود مسیر مشاهده)، جزئیات (JSON خوانا — تبدیل به جدول کلید/مقدار فارسی).
- فیلترها: بازهٔ تاریخ جلالی، کاربر (dropdown)، گروه عملیات؛ صفحه‌بندی ۵۰تایی؛ **بدون** دکمهٔ ویرایش/حذف (route وجود ندارد)؛ export CSV کوچک (حداکثر ۱۰۰۰ ردیف، BOM) برای تحویل به بازرس.
- همهٔ کدهای عملیات در `app/Support/AuditActions.php` به‌صورت const + نگاشت فارسی — ثبت جدید بدون نگاشت → نمایش خودِ کد (هشدار بصری در dev).
- retention: بدون حذف خودکار (تعریف نشده — داده ممیزی است).

## 🚫 Out of Scope (خارج از محدوده)
- هشدار/آنومالی خودکار (فاز ۳) · ارسال به SIEM · حذف/آرشیو خودکار لاگ.

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:** نگاشت AuditActions→فارسی کامل است (همهٔ constها پوشش دارند).
- **Integration / API & Security Tests (CI):** تولید audit از فلوهای T06/T07/T14 → در `/audit` دیده می‌شوند و فیلتر تاریخ کار می‌کند؛ rep → `403`؛ هیچ route mutating روی audit وجود ندارد (لیست routeها اسکن شود).
- **UI / E2E / Manual Checks:** فیلترها + صفحه‌بندی؛ متن JSON خوانا.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] لاگ همهٔ عملیات حساس تعریف‌شده در تسک‌ها در `/audit` قابل مشاهده و فیلتر است.
- [ ] هیچ مسیر ویرایش/حذف audit وجود ندارد (تست route-scan).
- [ ] صفر `// TODO`/placeholder؛ رگرسیون سبز.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** app/Modules/Audit/AuditController.php (filters: date/user/action) · app/Support/AuditActions.php (labels, + report.export) · resources/views/audit/index.php
- **Test Results:** Integration: audit row persisted (test.integration); render audit/index OK; RBAC audit.view (manager/super_admin).
- **Notes / Risks:** audit_logs is append-only from the app; no UPDATE/DELETE paths exposed; IP captured via Request::ip().
