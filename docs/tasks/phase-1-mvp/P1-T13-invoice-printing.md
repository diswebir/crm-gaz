---
id: P1-T13
title: Persian A4 and Thermal Invoice Printing
phase: 1
priority: High
status: TODO
dependencies: [P1-T03, P1-T12]
persona: Frontend Agent
req_ref: [FR-07, NFR]
---

## 🎯 هدف (Goal)
فاکتور قابل چاپ و PDF فارسی تولید کن که در چاپ رسمی A4 و رسید حرارتی خوانا باشد. خروجی باید نام/برند کارخانه، مبالغ و متن RTL را بدون وارونگی یا به‌هم‌ریختگی نمایش دهد.

## 📋 محدوده و مشخصات فنی (Scope & Technical Specs)
- Render invoice HTML templates for A4 and thermal receipt sizes using server-side templates and mPDF; embed the locally bundled Vazirmatn font.
- Apply white-label logo, header/footer, invoice number/date, customer/org details, line items, discount, B2B tax snapshot, shipping, totals, and payment status.
- Escape all user-controlled invoice/customer fields; authorize PDF generation with the same invoice ownership policy as HTML view.
- Use explicit print CSS, page-break rules, font sizing, and RTL/LTR handling for numeric values and codes.

## 🚫 خارج از محدوده (Out of Scope)
- PDF خروجی کامل مشتریان/گزارش‌ها، امضای دیجیتال، بارکد و ارسال ایمیل/پیام‌رسان.

## 🧪 برنامهٔ آزمون (Test Plan)
- **Unit Tests:** Template value formatting, currency display, and B2B tax/discount line rendering.
- **Integration / API & Security Tests:** Generate both formats from seeded invoices, deny cross-rep PDF access, and verify HTML escaping against XSS payloads.
- **UI / E2E / Manual Checks:** Inspect Persian glyph shaping/RTL, embedded font, A4 pagination, thermal width, and print preview on common browsers.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] A4 و فیش حرارتی از یک فاکتور با مبالغ و برند صحیح تولید شوند.
- [ ] حروف فارسی پیوسته و راست‌به‌چپ باشند؛ فونت در PDF جاسازی شده باشد.
- [ ] فاکتور سازمانی نرخ و مبلغ مالیات ذخیره‌شده را دقیق نشان دهد.
- [ ] کاربر غیرمجاز نتواند PDF فاکتور فروشندهٔ دیگر را تولید یا دریافت کند.
- [ ] هیچ `TODO`، placeholder، خطای lint یا type-check در بخش تکمیل‌شده باقی نماند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:** در انتظار اجرا.
- **Test Results:** هنوز اجرا نشده.
- **Notes / Risks:** تفاوت پرینترهای حرارتی و اندازهٔ کاغذ باید در آزمون پذیرش با دستگاه هدف بررسی شود.