---
id: P1-T10
title: Products and Single-Branch Inventory
phase: 1
priority: Critical
status: TODO
dependencies: [P1-T06, P1-T09]
persona: Backend Agent
req_ref: [FR-01, ENH-01, ENH-05]
---

## 🎯 هدف (Goal)
مدیریت کالا و موجودی تک‌شعبه‌ای را ایجاد کن تا قیمت‌گذاری گز و تغییرات انبار قابل کنترل و ممیزی باشند. مدل محصول از ویژگی‌های اصلی گز پشتیبانی کند و موجودی منفی ایجاد نشود.

## 📋 محدوده و مشخصات فنی (Scope & Technical Specs)
- Implement product CRUD/soft delete with SKU, name, type, nut type/percentage, weight, packaging, unit, low-stock threshold, and retail/wholesale price tiers; retain an optional online price field without online-store integration.
- Use `inventory_balances` and append-only `inventory_movements`; record opening balance and authorized adjustments with actor/reason.
- Use MySQL InnoDB transactions and row locks for stock adjustments; reject negative balances and duplicate active SKUs.
- Apply role permissions and audit price/stock changes. Product search/listing must use server-side pagination and indexes.
- Defer batch/lot number, expiry alerts, and bulk Excel import to Phase 2.

## 🚫 خارج از محدوده (Out of Scope)
- چندشعبه/چندانبار، انتقال بین انبار، فروشگاه آنلاین و ورود گروهی Excel.

## 🧪 برنامهٔ آزمون (Test Plan)
- **Unit Tests:** SKU normalization, product validation, price tier rules, and low-stock threshold.
- **Integration / API & Security Tests:** Concurrent stock adjustments, negative-stock rejection, duplicate SKU, unauthorized price edit, soft delete, and audit event verification.
- **UI / E2E / Manual Checks:** Persian product form, gaz-specific attributes, list filtering, and low-stock indicator.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] کالا با ویژگی‌های اصلی گز و قیمت‌های پایه ایجاد/ویرایش/soft delete شود.
- [ ] همهٔ تغییرات موجودی movement قابل ردیابی داشته باشند.
- [ ] عملیات هم‌زمان موجودی با transaction/row lock سازگار و مانع موجودی منفی باشد.
- [ ] حذف کالا سابقهٔ ردیف‌های فاکتور را از بین نبرد.
- [ ] هیچ `TODO`، placeholder، خطای lint یا type-check در بخش تکمیل‌شده باقی نماند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:** در انتظار اجرا.
- **Test Results:** هنوز اجرا نشده.
- **Notes / Risks:** تعداد و اندازهٔ محصولات واقعی برای انتخاب indexها و محدودیت صفحه‌بندی باید در QA بررسی شود.