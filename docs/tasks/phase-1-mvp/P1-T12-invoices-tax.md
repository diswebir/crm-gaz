---
id: P1-T12
title: Sales Invoices, Stock Transaction, and B2B Tax
phase: 1
priority: Critical
status: TODO
dependencies: [P1-T07, P1-T08, P1-T09, P1-T10, P1-T11]
persona: Backend Agent
req_ref: [FR-07, FR-08, FR-13, FR-16, NFR]
---

## 🎯 هدف (Goal)
صدور فاکتور فروش را به شکل اتمیک و قابل پیگیری فراهم کن تا هم محاسبهٔ مالی درست باشد و هم دو فروش هم‌زمان موجودی را خراب نکنند. فاکتور سازمانی باید درصد مالیات دستی و snapshot محاسبات داشته باشد.

## 📋 محدوده و مشخصات فنی (Scope & Technical Specs)
- Implement invoice create/view/edit-with-audit, sequential unique numbering, line items, quantities, price snapshots, discounts, shipping snapshot, payment status, and basic cash/card/transfer payments.
- For organization invoices only, accept an editable per-invoice tax rate with a default of 0%; calculate it on discounted line subtotal excluding shipping; store rate, taxable base, amount, display currency, and rounding result.
- In one MySQL InnoDB transaction: reserve invoice number, validate customer/owner scope, lock inventory rows with `SELECT ... FOR UPDATE`, validate stock, create invoice/lines/payments, deduct stock, and append audit event. Roll back all changes on any failure.
- Store immutable salesperson-at-issue and product/price snapshots so customer reassignment, staff deactivation, or future product edits cannot rewrite historical attribution.
- Use exact integer Rial storage for money; no floating-point arithmetic. Enforce ownership/RBAC on create, read, edit, and void operations.

## 🚫 خارج از محدوده (Out of Scope)
- چک، اقساط، VAT قانونی خودکار، اتصال فروشگاه، تخفیف loyalty و ارسال پیام در این تسک نیستند.

## 🧪 برنامهٔ آزمون (Test Plan)
- **Unit Tests:** Discount/tax/rounding totals, invoice number allocation, currency conversion, and payment-state rules.
- **Integration / API & Security Tests:** Concurrent invoice creation against limited stock, rollback on insufficient stock, duplicate numbering race, Rep IDOR, B2B-only tax rule, and historical attribution after transfer/deactivation.
- **UI / E2E / Manual Checks:** Create retail and organizational invoices, adjust tax rate, verify displayed total and Persian validation errors.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] شمارهٔ فاکتور در شرایط هم‌زمان یکتا و ترتیبی بماند.
- [ ] صدور فاکتور و کسر موجودی یک transaction باشند؛ خطا هیچ اثر نیمه‌کاره نگذارد.
- [ ] موجودی منفی ممکن نباشد و فروشنده فقط برای مشتری مجاز فاکتور بسازد.
- [ ] مالیات سازمانی دستی، صفرپیش‌فرض، دقیق و ذخیره‌شده باشد؛ برای فاکتور فردی اعمال نشود.
- [ ] تغییر مالک مشتری/قیمت کالا، نسبت فروشنده و مبلغ تاریخی فاکتور را تغییر ندهد.
- [ ] هیچ `TODO`، placeholder، خطای lint یا type-check در بخش تکمیل‌شده باقی نماند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:** در انتظار اجرا.
- **Test Results:** هنوز اجرا نشده.
- **Notes / Risks:** قواعد مالیاتی فوق پیش‌فرض محصول‌اند و جایگزین مشاورهٔ حسابداری/حقوقی ایران نیستند.