---
id: P1-T11
title: PDF فارسی RTL — فاکتور A4 رسمی و فیش حرارتی ۸۰ میلی‌متری
phase: 1
priority: High
status: TODO
dependencies: [P1-T10]
persona: Backend
req_ref: [FR-07]
---

## 🎯 Goal (هدف تسک)
خروجی PDF فارسی راست‌به‌چپ با فونت وزیرمتن برای فاکتورها بسازیم: قالب **A4 رسمی** (فاکتورهای سازمانی/عمده) و **فیش حرارتی 80mm** (فروش حضوری)، هر دو با برندسازی White-Label، تاریخ جلالی و مبالغ فرمت‌شده فارسی — بدون هیچ وابستگی Composer.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- **آماده‌سازی فونت (یک‌بار، در محیط توسعه — بخشی از همین تسک):**
  - اجرای `tools/tcpdf_addfont.php` (از `app/Libraries/tcpdf/tools/`) روی `public/fonts/vazirmatn/Vazirmatn-Regular.ttf` و `Vazirmatn-Bold.ttf` → تولید فایل‌های متریک فونت TCPDF در `app/Libraries/tcpdf/fonts/vazirmatn/` و commit آن‌ها (کاربر روی سرور چیزی کامپایل نمی‌کند).
- **`app/Libraries/TcpdfFa.php`:**
  - ساخت نمونه TCPDF با `SetRTL(true)`, `setLanguageData('fa')`، جهت، فونت پیش‌فرض وزیرمتن، حاشیه امن.
  - متد `shapeFa(string): string` — اتصال به ArPHP (`khaled-alshamaa/Ar-php`): شکل‌دهی حروف + BiDi قبل از `WriteCell`؛ ورودی ترکیبی فارسی/لاتین/عدد.
  - متدهای کمکی: `faDate(DateTimeUTC)` (جلالی)، `faMoney(int rial)` (از `money_helper`).
- **`Services/PdfService.php`:** `renderInvoice(Invoice $inv, string $format): string` (bytes PDF) — داده را از همان کوئری‌های صفحه مشاهده می‌گیرد (شامل مشتری، اقلام، خلاصه، روش ارسال).
- **قالب A4 (`Views/invoices/pdf_a4.php`):** هدر White-Label (لوگو از `settings` + نام/تلفن/آدرس)، «فاکتور فروش» + شماره/تاریخ جلالی، جدول مشتری (نام/کدملی/کانال)، جدول اقلام (ردیف، نام، تعداد، قیمت، تخفیف، جمع)، خلاصه مالی (جمع، تخفیف، **مالیات با درصد دستی**، ارسال، قابل پرداخت)، جای امضا/مهر، فوتر فاکتور از تنظیمات.
- **قالب حرارتی (`Views/invoices/pdf_thermal.php`):** عرض 80mm، چیدمان فشرده: نام فروشگاه، شماره/تاریخ، مشتری خلاصه، اقلام، جمع‌ها، «با تشکر از خرید شما»، بدون امضا.
- **مسیرها:** `GET /admin/invoices/{id}/pdf?format=a4|thermal` → پاسخ `Content-Type: application/pdf` با `Content-Disposition: attachment; filename="INV-....pdf"`؛ permission مشاهده scopeدار؛ فاکتور حذف‌شده نرم → 404.
- **صفحه مشاهده فاکتور:** دو دکمه «دانلود PDF A4» و «دانلود فیش حرارتی» + دکمه «چاپ» (پنجره print مرورگر روی HTML فاکتور).
- **کش:** PDF هر فاکتور تغییرنیافته کش فایلی با کلید `pdf_{id}_{format}_{updatedAt}` (باطل‌سازی در ویرایش/لغو).

## 🚫 Out of Scope (خارج از محدوده)
- خروجی PDF مشتریان/گزارش‌ها (FR-12 — Phase 2).
- فاکتور پیش‌ proforma، فاکتور رسمی مالیاتی دولتی با کد اقتصادی (Phase 2).
- تولید PDF در سمت کلاینت یا وابستگی به Node/مرورگر روی سرور.

## 🧪 Test Plan (استراتژی تست)
- **Unit:** `tests/unit/ShapingTest.php` — `shapeFa` روی رشته‌های نمونه: (۱) حروف پیوسته — بررسی وجود کدپوینت‌های فرم اتصالی/میانی (مقایسه با ورودی بدون شکل‌دهی)، (۲) ترتیب BiDi فارسی+لاتین+عدد درست است، (۳) رشته خالی/فقط‌عدد امن.
- **Unit:** `tests/unit/TcpdfFontTest.php` — فونت وزیرمتن در TCPDF ثبت شده (`getFont` بدون exception) و `AddFont` فایل‌های تولیدشده موجودند.
- **Feature:** `tests/feature/InvoicePdfTest.php` — برای فاکتور نمونه: هر دو فرمت → هدر `%PDF`، حجم > ۵KB، `Content-Disposition` درست، خارج scope → 404؛ وجود رشته شماره فاکتور در stream PDF (جستجوی bytes برای شماره — چون PDF فشرده است، به‌جای آن: راستی‌آزمایی `PdfService` با mock شماره و بررسی خروجی متنی مرحله قبل از TCPDF؟ — **تصمیم عملی:** تست ساختاری + تست واحد shapeFa + چک‌لیست بصری انسانی در دروازه).
- **دستی (دروازه فاز ۱ — اجباری):** باز کردن هر دو PDF در مرورگر/Adobe: حروف فارسی **پیوسته و درست**، جهت راست‌به‌چپ، تاریخ جلالی، لوگو، جدول خوانا، فیش 80mm بدون برش خوردگی.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] هر دو قالب PDF معتبر و فارسی تولید می‌شوند (تست ساختاری سبز).
- [ ] شکل‌دهی حروف با تست واحد پوشش داده شده.
- [ ] White-Label (لوگو/هدر/فوتر) و مالیات در PDF درست نمایش داده می‌شود.
- [ ] چک‌لیست بصری دستی انجام و نتیجه در Execution Log ثبت شد.
- [ ] `php tests/run.php` سبز؛ بدون TODO/placeholder.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز شد.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
- **Test Results:**
- **Notes / Risks:**
