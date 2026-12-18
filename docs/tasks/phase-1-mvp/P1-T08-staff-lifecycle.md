---
id: P1-T08
title: Staff Management, Customer Transfer, and Safe Deactivation
phase: 1
priority: Critical
status: TODO
dependencies: [P1-T07]
persona: Backend Agent
req_ref: [FR-08, ENH-05]
---

## 🎯 هدف (Goal)
مدیر بتواند کارکنان و نقش‌های پایه را مدیریت کند و پیش از غیرفعال‌سازی فروشنده، همهٔ مشتریان او را به مقصدهای انتخاب‌شده منتقل کند. هیچ مشتری یتیم نشود و انتساب تاریخی فروش با انتقال مشتری تغییر نکند.

## 📋 محدوده و مشخصات فنی (Scope & Technical Specs)
- Implement staff listing, create, edit, activate/deactivate, role assignment, and soft deletion for Super Admin/Sales Manager according to the role matrix.
- Support single and bulk customer transfer from one salesperson to one or multiple target salespeople, with preview, validation, confirmation, and transaction-safe commit.
- Block deactivation/deletion while owned customers remain; require an explicit reassignment mapping and prevent self/invalid targets.
- Preserve staff records for historical invoice attribution; invoice creation in P1-T12 stores a salesperson snapshot independent of current customer ownership.
- Emit audit events for staff changes and transfers; invalidate active sessions for deactivated accounts.

## 🚫 خارج از محدوده (Out of Scope)
- حذف فیزیکی کارمند، انتقال بین شعب، سازندهٔ نقش سفارشی، و ابزارهای ارزیابی عملکرد پیشرفته.

## 🧪 برنامهٔ آزمون (Test Plan)
- **Unit Tests:** Transfer mapping validation, target eligibility, and safe-deactivation decision logic.
- **Integration / API & Security Tests:** Attempt deletion with owned customers, transactional bulk transfer failure, deactivated-user session rejection, and historical staff reference retention.
- **UI / E2E / Manual Checks:** Manager flow for previewing and confirming transfers to multiple reps; verify audit entry and Persian confirmation.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] فروشنده تا وقتی مشتری تخصیص‌یافته دارد قابل غیرفعال‌سازی/حذف نیست.
- [ ] انتقال تکی و گروهی به یک یا چند کارمند معتبر بدون مشتری یتیم انجام شود.
- [ ] شکست انتقال گروهی همهٔ تغییرات همان عملیات را rollback کند.
- [ ] غیرفعال‌سازی نشست کارمند را بی‌اعتبار کند و سابقهٔ فروش او را حذف نکند.
- [ ] هر انتقال و تغییر حساس audit event داشته باشد.
- [ ] هیچ `TODO`، placeholder، خطای lint یا type-check در بخش تکمیل‌شده باقی نماند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:** در انتظار اجرا.
- **Test Results:** هنوز اجرا نشده.
- **Notes / Risks:** انتساب مشتری فعلی و انتساب تاریخی فروش دو مفهوم مستقل‌اند؛ فاکتور باید snapshot فروشندهٔ زمان صدور را نگه دارد.