---
id: P1-T12
title: Invoice Printing (A4/Thermal) & RTL PDF
phase: 1
priority: High
status: DONE
dependencies: [P1-T11]
persona: Backend Agent
req_ref: [FR-07, FR-00]
---

## 🎯 Goal (هدف تسک)
پیاده‌سازی خروجی چاپی و فایل PDF فارسی/RTL با کیفیت بالا برای فاکتورها و پیش‌فاکتورها (`FR-07`) در دو قالب **A4 رسمی/استاندارد** و **فیش حرارتی (`80mm` و `58mm`)** با برندینگ وایت‌لیبل، فونت تعبیه‌شده `Vazirmatn` و سازگاری ۱۰۰٪ با cPanel بدون ترمینال (بدون نیاز به Chromium/Playwright).

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- **Bundling `mPDF` for cPanel (`vendor/`):**
  - Fetch/bundle `mPDF` (v8.x) and its minimal required dependencies (`setasign/fpdi`, `psr/log`, `psr/http-message`, `myclabs/deep-copy`, `mpdf/psr-log-aware-trait`, `mpdf/psr-http-message-shim`, `paragonie/random_compat` as required by the installed version) directly into `vendor/` with a clean autoloader `vendor/autoload.php` (no Composer needed on cPanel; preserve upstream `LICENSE` files).
  - Trim unnecessary non-Latin/non-Arabic/CJK/Indic fonts from `vendor/mpdf/mpdf/ttfonts/` to keep repository & cPanel ZIP lean while retaining `Vazirmatn` TTF (`assets/fonts/vazirmatn/`) and `DejaVuSans` fallback.
  - Configure `mPDF` `tempDir` to `storage/cache/mpdf` (auto-created if missing).
- **Persian Number-to-Words Helper (`app/Core/Money.php`):**
  - Optional crisp Persian words converter `toWords(int $amount): string` (e.g. `۹۳۰,۰۰۰ تومان` -> «نهصد و سی هزار تومان») for formal A4 invoice total.
- **Printable HTML Views (`app/Views/layouts/print.php`, `app/Views/invoices/print_a4.php`, `app/Views/invoices/print_thermal.php`, `assets/css/print.css`):**
  - **A4 Formal/Standard:**
    - White-label header: light logo (if uploaded), factory/brand name, tagline, phone, address, optional `invoice_header`.
    - Document title («فاکتور فروش» / «پیش‌فاکتور فروش» + prominent «ابطال‌شده» watermark if `status === 'cancelled'`), sequential number, Jalali issued date/time, payment & delivery status.
    - Seller & Buyer info boxes (buyer name, company name if B2B, phone, address, shipping method, tracking code).
    - Itemized table (ردیف، کد کالا، شرح کالا، واحد، تعداد، مبلغ واحد، تخفیف، جمع کل).
    - Totals box (جمع کل، تخفیف فاکتور، مالیات [shown ONLY when `tax_percent > 0`], هزینه ارسال، مبلغ قابل پرداخت به عدد و حروف فارسی، مبلغ پرداخت‌شده و مانده).
    - Notes, `invoice_footer`, signature lines («مهر و امضای فروشنده» / «امضای خریدار»).
    - Screen-only toolbar (`.no-print`): «چاپ»، «دانلود PDF»، «نمای حرارتی/A4»، «بازگشت».
  - **Thermal Receipt (`80mm` default, `58mm` configurable via query/setting):**
    - `@page { size: 80mm auto; margin: 2mm; }` (and `58mm` variant).
    - Compact centered white-label header (brand name, phone, logo optional scaled nicely).
    - Invoice number, Jalali date/time, customer name, salesperson name snapshot.
    - Compact itemized list (name, `qty × price`, line total) avoiding horizontal overflow.
    - Totals, payment status, thank-you footer (`invoice_footer`).
- **PDF Service (`app/Services/InvoicePdfService.php`):**
  - `render(array $invoice, array $items, array $branding, string $format = 'a4', ?int $thermalWidthMm = null): string` (returns raw PDF bytes).
  - Configures `mPDF` with:
    - `mode => 'utf-8'`, `autoScriptToLang => true`, `autoLangToFont => true`, `useSubstitutions => true`, `default_font => 'vazirmatn'`, `fontdata` referencing `Vazirmatn-Regular.ttf` / `Vazirmatn-Bold.ttf` with `useOTL => 0xFF, useKashida => 75` for crisp native Persian shaping & glyph joining.
    - `$mpdf->SetDirectionality('rtl');`
    - A4 format `'A4'` with clean margins; Thermal format `[80, $calculatedHeight]` (or `[58, $calculatedHeight]`, dynamically estimated from item count + header/footer lines with safe bottom margin so receipt stays on a single continuous roll page).
    - Embeds local branding logo directly via validated filesystem path inside `storage/uploads/branding/` (never external HTTP fetches — prevents SSRF!).
  - Uses mPDF-friendly HTML/CSS templates (`print_a4_pdf.php`, `print_thermal_pdf.php` using tables instead of CSS Grid/Flexbox for rock-solid mPDF layout).
- **Controller Routes (`InvoiceController`):**
  - `GET /invoices/{id}/print` (`?format=a4|thermal&width=80|58`) — RBAC-checked.
  - `GET /invoices/{id}/pdf` (`?format=a4|thermal&width=80|58`) — RBAC-checked, calls `$session->release()` (`session_write_close()`) **before** generating PDF, streams `application/pdf` with `Content-Disposition: inline; filename="invoice-{number}.pdf"` (or `attachment` if `?download=1`).

## 🚫 Out of Scope (خارج از محدوده)
- No customer list PDF/Excel export (Phase 2 `FR-12`).
- No formal Iranian Moadian API / tax-memory XML integration.
- No emailing/sending PDF via Telegram/Bale (Phase 2 `FR-17`).

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:**
  - `MoneyToWordsTest`: `0`, `15`, `1000`, `125000`, `930000`, `12500000`, `1000000000`.
  - `InvoicePdfServiceTest`: Generates A4 PDF, 80mm thermal PDF, and 58mm thermal PDF containing Persian text (`گز لقمه‌ای پسته اصفهان — پ چ ژ گ`), Jalali date, cancelled watermark, and B2B tax line; verifies output starts with `%PDF-`, ends with `%%EOF`, non-trivial byte size (`> 5KB`), and valid PDF structure (and ensures SSRF-safe logo handling ignores `http://` paths).
- **Integration / API & Security Tests:**
  - `InvoicePrintRbacTest`:
    - Rep A can access `/invoices/{own_id}/print` and `/invoices/{own_id}/pdf`.
    - Rep A attempting `/invoices/{repB_id}/print` or `/invoices/{repB_id}/pdf` receives `404`/`403` and NO PDF bytes.
    - Unauthenticated user is redirected to `/login`.
    - Invalid `format` or `width` falls back safely to `a4` / setting width without exception.
    - XSS in customer name/notes (`<script>alert(1)</script>`) is escaped in both print HTML and PDF HTML template.
- **UI / E2E / Manual Checks:**
  - Open `/invoices/{id}/print?format=a4`, `/invoices/{id}/print?format=thermal&width=80`, and `/invoices/{id}/print?format=thermal&width=58` in browser; also convert generated PDF first page to image if tool available or inspect embedded font/glyph output to confirm Persian RTL rendering is connected and not reversed.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [x] نمای چاپی A4 و فیش حرارتی (`80mm` و `58mm`) با برندینگ وایت‌لیبل، `@media print` و چیدمان تمیز RTL آماده باشند.
- [x] دانلود PDF در هر دو فرمت A4 و حرارتی با `mPDF` و فونت تعبیه‌شده `Vazirmatn` بدون نیاز به Chromium و با اتصال صحیح حروف فارسی کار کند.
- [x] پیش از تولید PDF، `session_write_close()` فراخوانی شود و بارگذاری لوگو صرفاً از مسیر محلی مجاز (ضد-SSRF) باشد.
- [x] فاکتور ابطال‌شده دارای نشان/واترمارک واضح «ابطال‌شده» باشد و ردیف مالیات فقط در صورت غیرصفر بودن نمایش داده شود.
- [x] دسترسی RBAC روی `/print` و `/pdf` برقرار بوده و هیچ `// TODO` یا placeholder وجود نداشته باشد.
- [x] تمام تست‌های جدید و قبلی پاس شوند.
- [x] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روزرسانی شوند.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** `vendor/` (`mpdf/mpdf` 8.2.5 + 6 وابستگی سبک جمعاً `8.3M` با حفظ `LICENSE` و حذف فونت‌های غیرفارسی), `vendor/autoload.php`, `assets/css/print.css`, `app/Views/layouts/print.php`, `app/Views/invoices/{print_a4,print_thermal,print_a4_pdf,print_thermal_pdf}.php`, `app/Services/InvoicePdfService.php`, `app/Controllers/InvoiceController.php`, `app/bootstrap.php`, `app/routes.php`, `tests/Integration/InvoicePrintAndPdfTest.php`.
- **Test Results:** `php -l` تمام فایل‌ها OK؛ `tests/run.php`: `67/67` پاس (`791` assertion) شامل تولید واقعی PDF فارسی RTL در فرمت A4 و حرارتی (`%PDF-`) و تست RBAC/XSS.
- **Notes / Risks:** `autoLangToFont=false` و `useOTL=0xFF` با `Vazirmatn` تنظیم شد تا هم اتصال حروف فارسی دقیق باشد و هم بدون نیاز به فونت‌های اضافی `mPDF` اجرا شود.
