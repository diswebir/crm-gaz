---
id: P3-T03
phase: phase-3-qa
title: Edge Cases & Resilience (Tax, Double Finalize/Cancel, Bounced Checks, Malformed Excel, Jalali Leap, Bot Offline)
status: DONE
depends_on: [P3-T01]
requirements: [FR-01, FR-07, FR-14, FR-17, FR-16]
---

# P3-T03 — تست موارد مرزی و تاب‌آوری

## 🎯 هدف (Goal)
قفل‌کردن رفتار سیستم در مرزهای خطرناک: مالیات صفر/صددرصدی و سقف تخفیف، قطعی‌سازی و ابطال دوبار، کسر موجودی بیش از انبار، چک برگشتی و اثر آن بر مبلغ پرداختی، فایل اکسل خراب، سال‌های کبیسهٔ جلالی، نصب در زیرپوشه و قطعی بات — بدون هیچ خرابی داده یا `500`.

## 🔧 مشخصات فنی (Technical Spec)
- **Test file:** `tests/Integration/Phase3EdgeCasesTest.php` (+ واحدهای جلالی در صورت نیاز).
  - *Tax boundaries:* مشتری حقیقی با `tax_percent=50` → خطای اعتبارسنجی (مالیات فقط سازمانی)؛ سازمانی با مالیات `100%` روی `max(0, subtotal-discount)`؛ تخفیف برابر کل مبلغ → پایهٔ مالیات صفر؛ مالیات اعشاری دو رقمی (`9.5%`) و رد بیش از دو رقم اعشار یا بیش از `100%`.
  - *Idempotency:* قطعی‌سازی پیش‌فاکتور دوبار → بار دوم خطا و کسر موجودی فقط یک‌بار؛ ابطال دوبار → بار دوم خطا و برگشت موجودی فقط یک‌بار؛ سفارش بیش از موجودی → خطا، بدون سند و بدون تغییر انبار.
  - *Staff reassignment:* حذف کارشناس با تقسیم (`split`) درصدی/عددی نامعتبر، مقصد غیرفعال/حذف‌شده → رد؛ تقسیم معتبر → جابه‌جایی کامل و حفظ اسنپ‌شات فروشنده در فاکتورهای تاریخی.
  - *Bounced check:* تغییر وضعیت چک به `bounced` مبلغ پرداختی فاکتور را طبق `reconcileInvoicePaid` کاهش می‌دهد؛ برگشت به `cleared`/`paid` آن را بازیابی می‌کند؛ وضعیت نامعتبر → خطای اعتبارسنجی.
  - *Malformed import:* فایل `.xlsx` خراب (بایت تصادفی)، CSV با هدر اشتباه و فایل بیش از سقف ردیف → خطای اعتبارسنجی فارسی سطربه‌سطر، بدون درج جزئی و بدون `500`.
  - *Jalali leap:* `1403/12/30` و `1408/12/30` معتبر، `1404/12/30` نامعتبر؛ مرز نوروز (`1404/01/01`) در `dayBoundsUtc`/`monthBoundsUtc`.
  - *Subfolder install:* `Request` با `BASE_PATH=/crm` و URI زیرپوشه‌دار → مسیر strip‌شده درست و `Location` ریدایرکت‌ها پیشوند `/crm` داشته باشند؛ `referer()` فقط مسیر داخلی برگرداند.
  - *Bot offline:* Transport تزریقی که HTTP 500 بدهد یا Exception پرتاب کند → Job در `pending` با `available_at` آینده (Backoff نمایی `60*2^(attempts-1)` تا سقف ۳۶۰۰ ثانیه) و لاگ بدون توکن؛ پس از اتمام `max_attempts` → `failed` و دکمهٔ Retry مدیر.
- **قاعده:** هر خطای قابل پیش‌بینی کسب‌وکاری باید `ValidationException`/`ConflictException`/`NotFoundException` فارسی باشد، نه `500`.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] تمام سناریوهای مرزی بالا با تست خودکار پاس شوند و موجودی/مبالغ پس از هر خطا بدون تغییر بمانند.
- [ ] قطعی‌سازی/ابطال مضاعف هرگز موجودی را دوبار کسر/برنمی‌گرداند.
- [ ] قطع بات به از دست رفتن Job یا نشت توکن منجر نشود.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:**
  - `tests/Integration/Phase3EdgeCasesTest.php (new, 7 tests / 93 asserts)`
  - `app/Services/BotNotificationService.php (throwing transport caught + token scrubbed before logs/jobs)`
- **Test Results:**
  - P3-T03 subscriber: 7/7 passed (93 asserts) — tax boundaries, double finalize/cancel, over-stock, split boundaries, bounced-check reconcile, malformed import, Jalali leap, subfolder BASE_PATH, bot backoff 60s->120s + retry.
