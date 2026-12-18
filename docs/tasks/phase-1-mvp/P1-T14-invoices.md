---
id: P1-T14
title: Sales Invoices — Line Items, Discounts, Manual Tax %, Atomic Numbering, Stock Deduction
phase: 1
priority: Critical
status: DONE
dependencies: [P1-T07, P1-T11, P1-T12]
persona: Backend Agent
req_ref: [FR-07]
---

## 🎯 Goal (هدف تسک)
صدور فاکتور فروش کامل ساخته شود: انتخاب مشتری (با quick-add)، اقلام با قیمت و تخفیف سطری، تخفیف کلی، **درصد مالیات دستی به‌ازای هر فاکتور** (پیش‌فرض ۱۰٪ از تنظیمات)، هزینه ارسال، شماره‌گذاری اتمیک جلالی، کسر موجودی تراکنشی، و ثبت‌نام پرداخت — قلب ماژول فروش.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- مسیرها: `/sales/invoices` (لیست scoped: rep=خودش؛ فیلتر: بازه تاریخ جلالی، کانال، وضعیت پرداخت، مشتری) · `/sales/invoices/new` · `/sales/invoices/{id}` (مشاهده + چاپ T15) · `/sales/invoices/{id}/cancel` (فقط manager/admin یا owner قبل از cancel).
- فرم ایجاد: انتخاب مشتری (جستجوی زنده نام/موبایل؛ دکمه «+ مشتری جدید» → فرم سریع در modal، T12 semantics) → افزودن سطرها (search محصول → انتخاب قیمت **retail/online/wholesale** به‌صورت manual toggle پیش‌فرض retail؛ qty؛ تخفیف سطری % یا مبلغ؛ خط جمع) → تخفیف کلی (%/مبلغ) → **هزینه ارسال** (از `shipping_methods` — T16؛ یا مبلغ آزاد) → **درصد مالیات** (prefill از `settings.tax_rate_default=10`؛ ویرایش دستی همیشه؛ برچسب فارسی «درصد مالیات بر ارزش افزوده») → جمع جزء / تخفیف / ارسال / مالیات / **جمع کل** (محاسبه سمت سرور؛ UI فقط نمایش).
- **شماره‌گذاری اتمیک:** `invoice_counters(year, seq)` با `INSERT ... ON DUPLICATE KEY UPDATE seq = LAST_INSERT_ID(seq + 1)` داخل همان ترنزاکشن فاکتور؛ قالب `INV-{4-digit-Jalali-year}-{seq:04}` (ADR-007)؛ تکراری غیرممکن (UNIQUE + retry ۳ بار).
- **ترنزاکشن:** insert invoice → insert items → `StockService::deduct()` (T11) با نوع `sale` → commit؛ هر خطا → rollback کامل + پیام فارسی؛ موجودی ناکافی → ۴۰۹ فارسی با جزئیات کالا.
- `payment_status`: paid/partial/unpaid (رادیو یا انتخاب) + در partial، مبلغ دریافتی → `paid_amount`، مابقی «باقیمانده».
- ویرایش فاکتور: فقط manager/admin؛ rep فقط مشاهده؛ cancel → `status=cancelled` + `cancel_restock` برگشت موجودی + audit؛ فاکتور لغوشده در گزارش/LTV حساب نمی‌شود.
- `salesperson_id` = کاربر صادرکننده در لحظهٔ ثبت؛ هرگز UPDATE نمی‌شود (ADR-017).
- audit برای create/cancel (+ تغییر قیمت در اقلام نسبت به قیمت کاتالوگ → log اختلاف).

## 🚫 Out of Scope (خارج از محدوده)
- چاپ A4/فیش (P1-T15) · روش‌های ارسال CRUD (T16 — اینجا فقط select از موجودها) · اقساط/چک (FR-14 فاز ۲) · فاکتور پیش‌فاکتور (فاز ۲ در صورت نیاز) · تخفیف پلکانی هوشمند.

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:** محاسبهٔ totals (subtotal − discount + shipping + tax×base) با بردارهای ارقام واقعی؛ seq generator (اولین فاکتور سال، wrap سال بعد)؛ تبدیل درصد+مبلغ تخفیف.
- **Integration / API & Security Tests (CI):** فلوی کامل صدور فاکتور ۲ قلمی → موجودی کم شد، movement ثبت شد، شماره `INV-1404-0001`؛ موجودی ناکافی → rollback و **هیچ** ردیف فاکتور باقی نمی‌ماند؛ tax_rate=7 دستی اعمال می‌شود (مستقل از پیش‌فرض ۱۰)؛ rep دیگر → invoice list فقط مال خودش؛ cancel → موجودی برگشت؛ تست IDOR روی `/sales/invoices/{id}` → 404.
- **UI / E2E / Manual Checks:** صدور فاکتور کامل با quick-add مشتری و چاپ preview؛ ارقام فارسی همه‌جا.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] صدور/مشاهده/لیست/لغو فاکتور کامل است؛ مالیات دستی per-invoice کار می‌کند.
- [ ] شماره فاکتور اتمیک و یکتا است؛ همزمانی دو کاربر تصادم نمی‌کند (CI می‌سنجد).
- [ ] کسر موجودی تراکنشی و ۴۰۹ فارسی در ناکافی وجود دارد؛ cancel برمی‌گرداند.
- [ ] rep فقط فاکتورهای خودش را می‌بیند (IDOR منفی پاس).
- [ ] صفر `// TODO`/placeholder؛ رگرسیون سبز.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** app/Modules/Sales/InvoiceController.php (atomic counter invoice_counters+LAST_INSERT_ID, multi-tier lines, manual tax, paid_amount) · resources/views/invoices/*
- **Test Results:** HTTP smoke: create → 302 → /sales/invoices/{id} shows INV-1404-… → print OK → stock 98. Integration: counter seq2=seq1+1 under atomic increment; failed tx leaves stock unchanged.
- **Notes / Risks:** ADR-007 corrected to 4-digit Jalali year (docs updated). Numbering is per-Jalali-year, tx-scoped; UNIQUE + retry on invoices.number.
