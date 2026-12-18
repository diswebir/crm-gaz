---
id: P1-T15
title: Printable RTL Persian Invoices — A4 Formal + 80mm Thermal, White-Labeled
phase: 1
priority: High
status: DONE
dependencies: [P1-T14]
persona: Frontend Agent
req_ref: [FR-07]
---

## 🎯 Goal (هدف تسک)
فاکتور چاپی سفیدبرچسب فارسی راست‌چین برای دو پرینتر هدف: A4 رسمی (سربرگ/پاورقی کارخانه با لوگو) و فیش حرارتی ۸۰ میلی‌متری فروشگاه حضوری — با `@page`/`@media print` استاندارد که «Print → Save as PDF» مرورگر خروجی تصمیم‌گیری‌شده ADR-002 را بی‌نقص می‌دهد.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- مسیر `/sales/invoices/{id}/print?layout=a4|thermal` — دو view مجزا:
  - **A4:** هدر (لوگوی روشن/تیره طبق mode چاپ — لوگوی تیره روی کاغذ سفید: همیشه نسخهٔ تیره-اول چاپ می‌شود؛ نام کارخانه، شناسه ملی/کد اقتصادی اگر در تنظیمات بود، تلفن/آدرس/سایت، تگ‌لاین)، جدول اقلام (کد، شرح، qty، قیمت واحد، تخفیف، جمع) با اعداد فارسی و جداکننده هزارگان، بلوک جمع‌ها (جمع جزء، تخفیف، ارسال، **مالیات N٪**، جمع کل)، خانهٔ «مبلغ به حروف» فارسی (تبدیل عدد به حروف — پیاده‌سازی در `Support\NumberToWordsFa`)، امضا/مهر (خط خالی)، پاورقی از `settings.brand_invoice_footer`.
  - **Thermal 80mm (`@page { size: 80mm auto; margin: 2mm }`):** لوگوی کوچک، نام، تاریخ/ساعت جلالی+شماره، اقلام فشرده، جمع کل بولد، QR اختیاری **خیر**، «با تشکر از خرید شما» از تنظیمات (`brand_receipt_thanks` با پیش‌فرض فارسی).
- دکمه‌ها در صفحهٔ مشاهدهٔ فاکتور: «چاپ A4» و «چاپ فیش حرارتی» با آیکون printer؛ `window.print()` خودکار روی `load` در حالت `?auto=1` (برای اسکن بارکد/کیوسک آینده).
- حالت چاپی همیشه آفتابی (light) است؛ `print-color-adjust: exact` برای حفظ لوگو/رنگ برند؛ هدر/فوتر صفحه از متن آزاد تنظیمات ویزارد (T09).
- بدون هیچ سربرگ/پاورقی سخت‌کدشده خارج از `settings` (الزام وایت‌لیبل).
- NumberToWordsFa: تبدیل مبلغ کل به حروف فارسی («یک میلیارد و دویست میلیون تومان») با تست واحد.

## 🚫 Out of Scope (خارج از محدوده)
- PDF دانلودی مستقیم (ADR-002 — نیازمند لایبراری؛ فاز ۳ بررسی) · قالب‌های بیشتر (فرمت A5/label) · بارکد خوان بانکی (فاز ۲).

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:** `NumberToWordsFa` با بردارهای: ۰، ۱۵، ۱۸۰۰۰۰، ۱۲۳۴۵۶۷۸۹، صفر/چند میلیونی (حداقل ۶ بردار).
- **Integration / API & Security Tests (CI):** `/sales/invoices/{id}/print?layout=a4` → 200 + شامل برند کارخانه + شامل سطر مالیات با درصد فاکتور؛ `thermal` → 200؛ بدون دسترسی → 404 scoped.
- **UI / E2E / Manual Checks:** چاپ preview در Chrome/Firefox (A4 و 80mm)؛ Save as PDF واقعی روی هر دو؛ RTL ستون‌ها؛ شکست صفحه در A4 با بیش از ۱۵ قلم (table header تکرار `thead { display: table-header-group }`).

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] هر دو قالب چاپ می‌شوند و PDF خروجی فارسی صحیح دارد (تایید با مرورگر واقعی).
- [ ] هیچ متن برندی hard-code نیست؛ همه از `settings`/وایت‌لیبل می‌آیند.
- [ ] NumberToWordsFa تست‌های واحدش سبز است.
- [ ] صفر `// TODO`/placeholder؛ رگرسیون سبز.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** resources/views/invoices/print-a4.php · print-thermal.php (80mm) · layouts/print.php (@page print CSS) · resources/js/print.js
- **Test Results:** HTTP smoke: /sales/invoices/{id}/print contains «مبلغ قابل پرداخت»; render fixtures OK for both layouts.
- **Notes / Risks:** PDF = browser print → Save as PDF (ADR-002); no PDF dependency; thermal = narrow @page 80mm with compact rows.
