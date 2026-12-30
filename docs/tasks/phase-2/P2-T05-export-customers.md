---
id: P2
title: FR-12 Customer Export to Excel & RTL PDF (incl. purchased products) — RBAC-scoped
phase: 2
priority: High
status: TODO
dependencies: []
persona: Backend Agent
req_ref: [FR-12]
---

## 🎯 Goal (هدف تسک)
خروجی Excel (xlsx با ZipArchive/SpreadsheetML؛ fallback CSV+BOM) و PDF چاپی RTL از مشتریان فیلترشده؛ هر مشتری با فهرست محصولات خریداری‌شده‌اش.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- دکمهٔ «خروجی Excel» و «خروجی PDF» در `/customers/index` (همان فیلترها اعمال می‌شوند؛ حداکثر ۲۰۰۰ ردیف).
- Excel: `ZipArchive` اگر موجود؛ وگرنه CSV با UTF-8 BOM (ADR-003). ستون‌ها: نام، تلفن، شهر، کانال، کد ملی، نوع، LTV، تعداد فاکتور، آخرین خرید + یک ستون «محصولات خریداری‌شده» (نام‌ها جمع‌زده شده) یا شیت دوم `purchases` (customer_id، محصول، تعداد، مبلغ).
- PDF: view جدید `exports/customers-print.php` با همان الگوی print (A4 RTL, Vazirmatn) قابل «Save as PDF» از مرورگر (ADR-002)؛ صفحه‌بندی + تکرار سربرگ.
- scope: فروشنده فقط مشتریان خودش؛ manager همه؛ audit `customers.export`.

## 🚫 Out of Scope (خارج از محدوده)
- موارد خارج از همین تسک؛ به تسک مربوطه مراجعه کنید.

## 🧪 Test Plan (استراتژی تست)
- **Unit:** تولید XLSX واقعی (بازخوانی با SimpleXML برای صحت) + fallback.
- **CI:** fixture چاپ رندر؛ خروجی CSV parse.
- **UI:** دکمه‌ها و view چاپی.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] Excel خروجی با اکسل باز می‌شود و فارسی درست است (BOM).
- [ ] PDF حاوی تمام مشتریان فیلترشده + اقلام خرید است؛ فروشنده لیست دیگران را نمی‌بیند.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
- **Test Results:**
- **Notes / Risks:**
