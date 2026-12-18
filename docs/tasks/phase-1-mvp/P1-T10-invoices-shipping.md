---
id: P1-T10
title: فاکتور فروش با مالیات دستی + روش‌های ارسال
phase: 1
priority: Critical
status: TODO
dependencies: [P1-T07, P1-T08]
persona: Backend
req_ref: [FR-07, FR-16]
---

## 🎯 Goal (هدف تسک)
قلب سیستم فروش را بسازیم: ایجاد/ویرایش/مشاهده فاکتور با اقلام، تخفیف، **درصد مالیات دستی (به‌ویژه فروش سازمانی)**، روش ارسال، شماره‌گذاری ترتیبی، وضعیت پرداخت و **کسر اتمیک موجودی در تراکنش** — با رعایت RBAC سطح فروشنده.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- **مدیریت روش ارسال (FR-16):** `/admin/settings/shipping` (permission `shipping.manage` — manager/super_admin): CRUD ساده روی `shipping_methods` (نام، هزینه پیش‌فرض، فعال، ترتیب). seed از T02.
- **ایجاد فاکتور `GET/POST /admin/invoices/create`:**
  - انتخاب مشتری: جستجوی AJAX (`/ajax/customers/search`) — فقط scope خود فروشنده/مدیر.
  - اقلام: افزودن محصول با جستجوی AJAX (`/ajax/products/search` — reps فقط مشاهده)، تعداد، **قیمت واحد پیش‌فرض از سطح قیمت بر اساس کانال مشتری** (in_person→retail، online→online، b2b→wholesale) با امکان ویرایش دستی قیمت هر قلم، تخفیف هر قلم (ریال).
  - جمع‌ها (Service `InvoiceService::compute`): `subtotal`، `discount_total` (جمع تخفیف‌های قلم) + **تخفیف سطح فاکتور (ریال)**، `tax_rate_percent` (**فیلد دستی**، پیش‌فرض `settings.default_tax_percent`، بازه 0–100، ۲ رقم اعشار) → `tax_amount = round((subtotal - discount_total - invoice_discount) * rate/100)`، `shipping_method_id` + `shipping_fee` (دستی قابل تغییر)، `total = ... + tax + shipping`.
  - کانال فاکتور = کانال مشتری (نمایش برچسب)؛ `location_id` محل کسر (پیش‌فرض `is_default`، قابل تغییر).
  - اعتبارسنجی: ≥ ۱ قلم، تعداد > 0، موجودی کافی (پیش‌بررسی با `StockService` + قطعیت در تراکنش).
- **ذخیره‌سازی `InvoiceService::create` (یک تراکنش):**
  1. قفل منطقی شماره: `INSERT INTO invoice_counters (jalali_year, last_seq) VALUES(?,1) ON DUPLICATE KEY UPDATE last_seq=last_seq+1` + خواندن مقدار (MySQL)؛ در SQLite: `UPDATE ... SET last_seq = last_seq + 1 WHERE jalali_year=?` + خواندن — پوشش هر دو رانر؛ شکست → retry ساده. قالب شماره: `INV-{jalaliYear}-{seq6}` (سال جلالی صادرکننده).
  2. درج `invoices` + `invoice_items` (اسنپ‌شات `name/sku/unit_price`).
  3. کسر موجودی با `StockService::deduct` برای هر قلم (در همان تراکنش؛ شکست → rollback کامل با پیام فارسی «موجودی کافی نیست برای: X»).
  4. به‌روزرسانی آمار مشتری: `order_count+1`، `total_spent += total`، `last_purchase_at = issued_at` (در همان تراکنش).
  5. audit `invoice.create`.
- **مشاهده/لیست:** `/admin/invoices` با فیلتر (وضعیت پرداخت، مشتری، بازه تاریخ جلالی، فروشنده — scopeدار)، صفحه‌بندی؛ `/admin/invoices/{id}` جزئیات + اقلام + خلاصه مالی.
- **ویرایش/لغو:** ویرایش فقط تا قبل از `payment_status=paid` و توسط صاحب/مدیر/ادمین (سیاست بخش ۵ معماری): بازگردانی موجودی قبلی + کسر جدید در تراکنش، باشماره‌گذاری ثابت، audit `invoice.update` با before/after. **لغو (void)** = حذف نرم + برگشت موجودی + audit `invoice.void` (فقط super_admin).
- **وضعیت پرداخت:** دکمه‌های «ثبت پرداخت» (مبلغ دستی → `paid_amount`، `partial/paid`) + audit `invoice.payment`؛ تاریخ پرداخت جلالی.
- RBAC: ایجاد = فقط برای مشتریان scope؛ مشاهده = scope؛ ویرایش = سیاست بالا؛ reps به فیلد مالیات دسترسی دارد (طبق نیاز کاربر برای سازمان‌ها).

## 🚫 Out of Scope (خارج از محدوده)
- PDF/چاپ (T11).
- پرداخت آنلاین/درگاه، چک/قسط (FR-14 — Phase 2)، proforma (Phase 2).
- اتوماسیون معافیت مالیاتی/کدینگ کالا، مالیات بر ارزش افزوده فصلی.
- فاکتور خرید/برگشتی (return) — فقط `stock_moves.reason=return` دستی از صفحه موجودی.

## 🧪 Test Plan (استراتژی تست)
- **Unit:** `tests/unit/InvoiceComputeTest.php` — سناریوهای عددی: بدون تخفیف/با تخفیف قلم+فاکتور/مالیات ۱۰٪ و ۹٪ و ۰٪/هزینه ارسال؛ نمونه‌های دستی محاسبه‌شده (round دقیق).
- **Unit:** `tests/unit/InvoiceNumberTest.php` — ۲۵ فاکتور متوالی در سال جلالی مختلف → قالب و ترتیب بدون حفره/تکرار؛ همزمانی: دو فراخوانی موازی (دو اتصال) → دو شماره یکتا.
- **Integration (تراکنشی):** `tests/feature/InvoiceCreateTest.php`:
  - ایجاد موفق: ردیف‌ها، کسر موجودی در هر دو محل، آمار مشتری به‌روز، audit.
  - موجودی ناکافی برای قلم دوم → **rollback کامل** (فاکتور نیست، قلم اول کسر نشده، آمار تغییر نکرده) + پیام فارسی.
  - ویرایش تعداد → بازگردانی+کسر مجدد؛ لغو → موجودی کامل برگشت + `deleted_at`.
  - پرداخت جزئی/کامل → وضعیت‌ها درست.
- **Security:** `tests/feature/InvoiceRbacTest.php` — rep A فاکتور مشتری B: ایجاد/مشاهده/ویرایش → 404؛ لیست scopeدار؛ `paid` ویرایش‌پذیر نیست (حتی برای صاحب) → 422.
- **دستی:** فرم اقلام (افزوده/حذف سطر)، نمایش زنده جمع‌ها، سلکتور روش ارسال، تاریخ جلالی.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] مالیات دستی در هر فاکتور کار می‌کند (تست عددی) — نیاز صریح کاربر.
- [ ] شماره‌گذاری ترتیبی/یکتا زیر همزمانی (تست).
- [ ] کسر موجودی اتمیک + rollback کامل (تست دو اتصال).
- [ ] `php tests/run.php` سبز؛ بدون TODO/placeholder.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز شد.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
- **Test Results:**
- **Notes / Risks:**
