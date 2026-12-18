---
id: P1-T15
title: Basic Search and Filters
phase: 1
priority: High
status: TODO
dependencies: [P1-T06, P1-T07, P1-T10, P1-T12]
persona: Backend Agent
req_ref: [FR-04, FR-10]
---

## 🎯 هدف (Goal)
جست‌وجوی سریع و فیلترهای پایه را برای کارهای روزمره فراهم کن، بدون آنکه نتیجهٔ مربوط به فروشندهٔ دیگر از طریق جست‌وجو قابل کشف باشد. جست‌وجو باید از صفحه‌کلید و موبایل قابل استفاده باشد.

## 📋 محدوده و مشخصات فنی (Scope & Technical Specs)
- Implement server-side paginated search across customers, products, and invoices by allowed identifiers/name/phone/SKU/invoice number.
- Add Phase 1 filters for customer type/channel/assigned salesperson (manager only), registration/date range, invoice status, and product low-stock state.
- Enforce centralized RBAC scopes before filtering, counting, sorting, or returning results; parameterize all SQL and cap page size.
- Add indexes/normalization for common lookup columns and a keyboard-accessible search entry point; defer Ctrl+K global search and checks/staff/organization-wide search to Phase 2.

## 🚫 خارج از محدوده (Out of Scope)
- جست‌وجوی AI، full-text مستقل، سرچ چک/اقساط/اعلانات و فیلترهای پیشرفتهٔ همهٔ FR-10.

## 🧪 برنامهٔ آزمون (Test Plan)
- **Unit Tests:** Query/filter normalization, pagination limits, and sort allowlist.
- **Integration / API & Security Tests:** Cross-rep results/count leakage, SQL injection payloads, unauthorized filter combinations, and maximum page size.
- **UI / E2E / Manual Checks:** Keyboard operation, Persian search input, empty results, filter reset, and mobile layout.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] مشتری، کالا و فاکتور در محدودهٔ دسترسی کاربر جست‌وجو و صفحه‌بندی شوند.
- [ ] فیلترهای تعریف‌شده ترکیب‌پذیر باشند و counts دادهٔ غیرمجاز را افشا نکنند.
- [ ] ورودی جست‌وجو SQL injection نداشته باشد و اندازهٔ صفحه محدود شود.
- [ ] هیچ `TODO`، placeholder، خطای lint یا type-check در بخش تکمیل‌شده باقی نماند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:** در انتظار اجرا.
- **Test Results:** هنوز اجرا نشده.
- **Notes / Risks:** برای دادهٔ بزرگ، indexهای منتخب باید در آزمون روی حجم واقع‌بینانه بازبینی شوند.