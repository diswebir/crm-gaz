---
id: P1-T16
title: Role-Based Dashboards, Reports, and Exports
phase: 1
priority: High
status: TODO
dependencies: [P1-T12, P1-T13, P1-T14, P1-T15]
persona: Frontend Agent
req_ref: [FR-09, FR-11, FR-12, ENH-05]
---

## 🎯 هدف (Goal)
داشبورد و گزارش‌های پایه را برای تصمیم‌گیری روزانه فراهم کن و اجازه بده دادهٔ مجاز به CSV/XLSX صادر شود. فروشنده فقط آمار و خروجی مشتریان و فاکتورهای خودش را ببیند.

## 📋 محدوده و مشخصات فنی (Scope & Technical Specs)
- Build role-specific dashboards with KPI cards and shortcuts for new customer, new invoice, products, and low-stock view.
- Provide date-filtered sales totals/trends, channel and salesperson summaries, top products, customer/order totals, and inventory/low-stock reports; no AI-generated report.
- Export filtered/selected authorized rows to UTF-8 CSV and XLSX using PhpSpreadsheet; apply the same backend row scopes and filter validation as on-screen results.
- Use streaming/batched exports where practical, cap synchronous export size, and audit export actions without logging row contents or secrets.
- Defer full customer PDF with purchased-product lists and advanced charting to Phase 2; invoice PDFs are handled in P1-T13.

## 🚫 خارج از محدوده (Out of Scope)
- گزارش AI، ارسال گزارش زمان‌بندی‌شده، PDF کامل مشتری، loyalty/مدل‌های پیش‌بینی و اعلان‌های Telegram/Bale.

## 🧪 برنامهٔ آزمون (Test Plan)
- **Unit Tests:** Date/channel/staff aggregation, currency totals, CSV escaping, and XLSX value typing.
- **Integration / API & Security Tests:** Rep export cannot include another rep's rows; filter tampering, formula injection, large-export limits, and audit event coverage.
- **UI / E2E / Manual Checks:** Compare dashboard totals to invoice fixtures; open CSV/XLSX in spreadsheet software and verify Persian text, RTL labels, and currency.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] مدیر و فروشنده داشبورد و shortcutهای متناسب با نقش خود داشته باشند.
- [ ] گزارش فروش، کالاهای پرفروش و موجودی/کمبود با فیلتر تاریخ نمایش داده شود.
- [ ] خروجی CSV و XLSX با داده و فیلتر مجاز تولید شود و فارسی سالم باشد.
- [ ] خروجی Rep شامل مشتری/فاکتور فروشندهٔ دیگر نشود؛ export event بدون دادهٔ حساس ممیزی شود.
- [ ] جمع گزارش با مجموعهٔ فاکتورهای آزمون برابر باشد.
- [ ] هیچ `TODO`، placeholder، خطای lint یا type-check در بخش تکمیل‌شده باقی نماند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:** در انتظار اجرا.
- **Test Results:** هنوز اجرا نشده.
- **Notes / Risks:** محدودیت حافظهٔ پلن cPanel برای XLSX حجیم باید در آزمون انتشار سنجیده شود.