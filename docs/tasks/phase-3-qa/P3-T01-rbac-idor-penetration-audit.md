---
id: P3-T01
phase: phase-3-qa
title: RBAC & IDOR Penetration Audit (HTTP-level, cross-salesperson)
status: DONE
depends_on: [P2-T12]
requirements: [FR-08, FR-02, FR-07, FR-12, FR-14, ENH-05]
---

# P3-T01 — ممیزی نفوذ RBAC/IDOR در سطح HTTP

## 🎯 هدف (Goal)
اثبات عملی این قاعدهٔ غیرقابل‌مذاکره که کارشناس فروش **هیچ‌گاه** نمی‌تواند مشتری یا فاکتور کارشناس دیگری را ببیند، ویرایش کند، جستجو کند، خروجی بگیرد یا فایل خصوصی (PDF/چاپ/تصویر چک) او را دریافت کند؛ و رفع هر نشت دسترسی یافت‌شده.

## 🔧 مشخصات فنی (Technical Spec)
- **Test harness:** `tests/Security/Phase3RbacIdorTest.php` با dispatch واقعی HTTP روی `crm_bootstrap()` (الگوی `CustomerIsolationAndDuplicateTest`)، دو فروشنده (`repA`/`repB`) + مدیر فروش به‌عنوان کنترل مثبت.
- **سطح حمله:** همهٔ خانواده‌های مسیری: پروفایل ۳۶۰ مشتری (نمایش/ویرایش/حذف/یادداشت/برچسب/فالوآپ/پروفایل سازمانی/رابطین)، فاکتورها (نمایش/ویرایش/قطعی‌سازی/ابطال/فراموشی تحویل/پلن اقساط/چک/چاپ/PDF)، فاینانس (`/installments/{id}/pay`, `/checks/{id}/status|delete|image`, `/finance/receivables`)، جستجو (`/api/v1/search`, `/api/v1/customers/search`, جستجوی سراسری)، گزارش‌ها (`/reports` + `?salesperson_id=` جعلی + خروجی فروش)، خروجی مشتریان (`POST /customers/export`)، اعلانات هدفمند (`user`/`role`) و رسید خوانده‌شدن، و مسیرهای مدیریتی (`/settings`, `/staff`, `/system/audit-logs`, `/system/backups`, `/integrations/bots`, `/system/jobs`) برای نقش فاقد مجوز.
- **معیار نشت:** پاسخ `404` برای رکورد دیگری (بدون افشای وجود رکورد) یا `403` برای فقدان مجوز؛ بدنهٔ پاسخ نباید نام/تلفن/کد ملی یا شماره سند رکورد دیگر را داشته باشد.
- **استثنای مستند:** لیدربورد تجمیعی فروشندگان در باشگاه مشتریان (`/loyalty`) صرفاً مجموع‌های ناشناس در سطح کاربر است (بدون هیچ رکورد مشتری/فاکتور) و مطابق طراحی گیمیفیکیشن (`FR-06`) باقی می‌ماند؛ توزیع لایه‌های وفاداری نیز فقط شمارش تجمیعی است.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] تست نفوذ HTTP برای تمام مسیرهای فوق پاس شود (۲ فروشنده + مدیر کنترل مثبت).
- [ ] هر نشت یافت‌شده با اصلاح حداقلی (Policy/Scope/Service) رفع و با تست رگرسیون قفل شود.
- [ ] هیچ دادهٔ مشتری/فاکتور کاربر دیگر در بدنهٔ هیچ پاسخ `rep` ظاهر نشود.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:**
  - `tests/Security/Phase3RbacIdorTest.php (new, 3 tests / 126 asserts)`
  - `app/Services/InvoiceService.php (cross-owner denials: Authorization 403 -> privacy-safe NotFound 404)`
  - `tests/Integration/InvoiceLifecycleAndSecurityTest.php (expectation updated 403->404)`
- **Test Results:**
  - P3-T01 subscriber: 3/3 passed (126 asserts) — customer/invoice/finance/search/reports/export/admin-routes/announcements cross-rep probes all blocked; manager positive controls pass.
