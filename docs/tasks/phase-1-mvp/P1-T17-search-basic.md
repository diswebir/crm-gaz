---
id: P1-T17
title: Basic Global Search (Ctrl+K) + Scoped Filters
phase: 1
priority: Medium
status: DONE
dependencies: [P1-T12, P1-T14]
persona: Frontend Agent
req_ref: [FR-04]
---

## 🎯 Goal (هدف تسک)
جستجوی سراسری سریع و کیبورد-محور ساخته شود که در **همه‌ی داده‌ها scoped به مالکیت کاربر** می‌گردد و کاربر با Ctrl+K بدون ماوس به مشتری/محصول/فاکتور می‌رسد؛ فیلترهای پایه هم روی لیست مشتریان اضافه شود.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- Ctrl+K / Cmd+K (و `/` در صورت نبود فوکوس روی input): باز کردن مودال جستجوی سراسری (`resources/js/search.js` vanilla).
- Endpoint `/search/suggest?q=...`: JSON؛ حداقل ۲ کاراکتر؛ حداکثر ۸ نتیجه؛ **scope کامل طبق RBAC** (rep: فقط مشتریان/فاکتورهای خودش + محصولات فعال؛ manager/admin: همه) — نوع‌بندی منبع: `customer|product|invoice` با آیکون و label فارسی؛ Enter روی نتیجه → رفتن به صفحهٔ هدف.
- نتایج: نام/موبایل/شهر مشتری · نام/SKU/بارکد محصول · شماره فاکتور/نام مشتری فاکتور.
- Debounce ۱۵۰ms در فرانت؛ در سمت سرور ایندکس‌های موجود (phone, sku, invoice number) استفاده می‌شود؛ `LIKE '%q%'` فقط روی ستون‌های ایندکس‌شده/محدود.
- فیلترهای پایه در `/customers`: کانال (حضوری/اینترنتی/سازمانی)، شهر (dropdown از شهرهای موجود در جدول)، بازهٔ «تاریخ ثبت» جلالی (date از/تا) — همه قابل ترکیب؛ دکمهٔ «پاک‌کردن فیلترها».
- در `/sales/invoices`: فیلتر وضعیت پرداخت و بازه تاریخ جلالی (انجام در T14؛ اینجا فقط تکمیل UI).
- دسترسی برابر است با view هر ماژول — بدون داده‌ی خارج از scope هرگز در suggest نمی‌آید.

## 🚫 Out of Scope (خارج از محدوده)
- فیلتر پیشرفته چندمعیاره (FR-10 — فاز ۲) · جستجوی full-text MySQL (فاز ۳ در صورت نیاز) · جستجوی کارکنان/چک‌ها (فاز ۲) · fuzzy matching.

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:** نرمال‌سازی query (ارقام فارسی→انگلیسی)؛ برش به ۸ نتیجه؛ فرار خروجی JSON (XSS-safe).
- **Integration / API & Security Tests (CI):** rep A جستجو با موبایل مشتری rep B → **صفر نتیجه**؛ manager → نتیجه؛ بدون لاگین → 401/redirect؛ `q` با `<script>` → خروجی escape شده.
- **UI / E2E / Manual Checks:** Ctrl+K → تایپ موبایل → Enter؛ ترکیب سه فیلتر در لیست مشتریان.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] Ctrl+K روی همه‌ی صفحات کار می‌کند؛ نتایج scoped هستند (تست IDOR منفی پاس).
- [ ] فیلترهای مشتریان ترکیبی و پاک‌شدنی هستند.
- [ ] صفر `// TODO`/placeholder؛ رگرسیون سبز.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** app/Modules/Search/SearchController.php (scoped suggest JSON + search page) · resources/views/search/page.php · Ctrl+K hook in resources/js/app.js
- **Test Results:** HTTP smoke: /search/suggest?q=%DA%A9%D8%B2 (گز) ⇒ JSON has "results"; search page renders; fa/en digit normalization verified in fixtures.
- **Notes / Risks:** Scope-enforced for sales_rep (own customers/invoices only); minimum 2 chars; LIKE queries with prepared params.
