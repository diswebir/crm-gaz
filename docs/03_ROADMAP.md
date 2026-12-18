# نقشه راه — CRM چندکاناله کارخانه گز

> **نسخه:** 1.1 (فاز ۱ تکمیل، 2026-12-18) · تسک‌های فازهای ۲ و ۳ **Just-in-Time** و پس از تأیید فاز قبل ساخته می‌شوند.

---

## فاز ۰ — کشف و طراحی ✅ (این تحویل)
- استک انتخابی: PHP 8 خالص (Stack A) + MySQL · [ADR-001](01_DECISIONS.md)
- اسناد: [`00_ARCHITECTURE.md`](00_ARCHITECTURE.md) · [`01_DECISIONS.md`](01_DECISIONS.md) · [`02_STATUS.md`](02_STATUS.md) · همین فایل
- تحویل تسک‌های اتمیک فاز ۱ 👇 (۲۱ تسک)
- **Gate:** تأیید صریح کاربر — تا آن لحظه هیچ کد اپلیکیشنی نوشته نمی‌شود.

## فاز ۱ — MVP (حداقل‌های اجرایی) — ✅ پیاده‌سازی شد (همه ۲۱ تسک DONE؛ CI سبز؛ PR #3 باز)
> ۲۱ تسک زیر همگی `status: DONE` در frontmatter دارند و گزارش اجرا در انتهای هر فایل ثبت شده است. بستهٔ نهایی: `build/build-zip.sh` → `dist/crm-gaz.zip` (۱۴۹ فایل، ۴۲۱ کیلوبایت). راهنمای نصب: `README.md` · چک‌لیست تحویل: `docs/DELIVERY-PHASE-1.md`.


| تسک | عنوان | Req/ENH | وابستگی |
|---|---|---|---|
| [P1-T01](tasks/phase-1-mvp/P1-T01-project-skeleton.md) | اسکلت پروژه + کنفیگ/روتر/اتولودر + امنیت `.htaccess` | NFR | — |
| [P1-T02](tasks/phase-1-mvp/P1-T02-test-harness-ci.md) | مینی‌رانر تست + CI گیت‌هاب (PHP 8.2 + MySQL 8) | NFR | T01 |
| [P1-T03](tasks/phase-1-mvp/P1-T03-db-foundation.md) | لایهٔ دیتابیس (PDO) + Migrator وب‌محور | NFR | T02 |
| [P1-T04](tasks/phase-1-mvp/P1-T04-core-schema.md) | اسکیمای v1 + seed نقش/دسترسی + ایندکس | FR-08 | T03 |
| [P1-T05](tasks/phase-1-mvp/P1-T05-jalali-format.md) | کتابخانهٔ جلالی + ارقام/پول فارسی + تست واحد | NFR | T01 |
| [P1-T06](tasks/phase-1-mvp/P1-T06-auth-session.md) | احراز هویت + CSRF + نرخ‌محدودیت لاگین + audit اولیه | FR-08 | T03, T05 |
| [P1-T07](tasks/phase-1-mvp/P1-T07-rbac-staff.md) | RBAC دانه‌دانه + مدیریت کارکنان + انتقال/حذف امن مشتری | FR-08, ENH-05 | T04, T06 |
| [P1-T08](tasks/phase-1-mvp/P1-T08-theme-layout.md) | موتور تم: ۵ پالت × Light/Dark + Vazirmatn + RTL + layout | FR-15, FR-18 | T01 |
| [P1-T09](tasks/phase-1-mvp/P1-T09-setup-wizard.md) | ویزارد نصب FR-00 (سلامت → سوپرادمین → وایت‌لیبل → قفل) | FR-00 | T03..T08 |
| [P1-T10](tasks/phase-1-mvp/P1-T10-products.md) | محصولات CRUD + قیمت چندسطحی + مشخصات گز + بچ/انقضا | FR-01, ENH-01 | T04, T06 |
| [P1-T11](tasks/phase-1-mvp/P1-T11-inventory.md) | موجودی همزمانی‌امن + دفتریت stock_movements + هشدار کم‌موجودی | FR-01 | T10 |
| [P1-T12](tasks/phase-1-mvp/P1-T12-customers.md) | مشتریان CRUD + تگ کانال + تشخیص تکراری بدون نشت (ENH-03) | FR-02 | T06, T07 |
| [P1-T13](tasks/phase-1-mvp/P1-T13-customer-360.md) | پروفایل ۳۶۰° + اعتبارسنجی کد ملی + مدت عضویت + تعاملات (ENH-08) | FR-03 | T12, T14 |
| [P1-T14](tasks/phase-1-mvp/P1-T14-invoices.md) | فاکتور فروش: اقلام/تخفیف/مالیات دستی/شمارنده اتمیک + کسر موجودی | FR-07 | T07, T11, T12 |
| [P1-T15](tasks/phase-1-mvp/P1-T15-print-templates.md) | فاکتور چاپی RTL: A4 رسمی + فیش حرارتی 80mm + وایت‌لیبل | FR-07 | T14 |
| [P1-T16](tasks/phase-1-mvp/P1-T16-shipping.md) | روش‌های ارسال (FR-16) + کد رهگیری + وضعیت تحویل | FR-16 | T14 |
| [P1-T17](tasks/phase-1-mvp/P1-T17-search-basic.md) | جستجوی Ctrl+K + فیلتر پایه (کانال/شهر/بازهٔ تاریخ) — RBAC-scoped | FR-04-lite | T12, T14 |
| [P1-T18](tasks/phase-1-mvp/P1-T18-dashboards.md) | داشبوردهای مینیمال مدیریت/فروشنده + ویجت‌های میانبر + KPI + SVG charts | FR-11, FR-09(پایه) | T11, T14 |
| [P1-T19](tasks/phase-1-mvp/P1-T19-audit-viewer.md) | مشاهدهٔ Audit Log (ادمین) + فیلتر — ENH-05 کامل | ENH-05 | T06 |
| [P1-T20](tasks/phase-1-mvp/P1-T20-backup.md) | بکاپ SQL از پنل (dump خالص PHP) + راهنمای restore — ENH-06 | ENH-06 | T03 |
| [P1-T21](tasks/phase-1-mvp/P1-T21-packaging.md) | بستهٔ نهایی `crm-gaz.zip` + README نصب cPanel + چک‌لیست تحویل | NFR | T01..T20 |

**گیت فاز ۱:** نسخهٔ قابل نصب و تست‌شده E2E · گزارش نهایی + تأیید کاربر → ساخت تسک‌های فاز ۲.

ترتیب اجرای پیشنهادی: T01 → T02 → T03 → T04 → (T05 ∥ T08) → T06 → T07 → T09 → T10 → T11 → T12 → T14 → T15 → (T13, T16, T17, T18) → T19 → T20 → T21

## فاز ۲ — استقرار کامل (خلاصهٔ سطح بالا — تسک‌ها بعد از تأیید فاز ۱ ساخته می‌شوند)
ایمپورت Excel محصولات (قالب+اعتبارسنجی+گزارش خطای ردیفی) · FR-04 جستجوی کامل Ctrl+K · FR-10 فیلتر چندمعیار · FR-06 سطوح وفاداری/گیمیفیکیشن · FR-12 خروجی Excel/PDF مشتریان+محصولات خریداری‌شده · FR-13 پروفایل سازمانی B2B (شناسه ملی/کد اقتصادی/حد اعتباری) · FR-14 اقساط و چک صیادی (pending/cleared/bounced/returned + تصویر چک) · FR-09 گزارش‌های کامل + نمودارها · FR-17 ربات بله (و تلگرام اختیاری با Base URL) · FR-18 پولیش نهایی ۵×۲ تم · FR-19 اعلانات + رسید خوانده‌شده · ENH-04 یادآورها (چک/اقساط/زادروز/کمپین نوروز-یلدا) · ENH-01 هشدار انقضای نزدیک · بکاپ زمان‌بندی‌شده (در صورت وجود cron) · Docker (اختیاری).

**گیت فاز ۲:** سیستم feature-complete و قابل تحویل · تأیید کاربر → تسک‌های فاز ۳.

## فاز ۳ — اشکال‌زدایی، QA، ممیزی امنیتی و پولیش (خلاصهٔ سطح بالا)
E2E رگرسیون همهٔ فلوها · ممیزی RBAC/IDOR با پنتست فعال (تلاش فروشنده A برای دسترسی به مشتری/فاکتور B → 404/403) · ممیزی CSRF/SQLi/XSS/Rate-limit/Wizard-lock/Upload · Edge cases (همزمانی موجودی، چک برگشتی، Excel خراب، export حجیم، سال‌های کبیسه جلالی 1399/1403) · ممیزی RTL + کنتراست ۵×۲ تم · پرفورمنس (N+1، ایندکس، EXPLAIN) · مستندات نهایی README + راهنمای ادمین + آموزش نصب ویرژوال.

**گیت فاز ۳:** ممیزی سبز + تحویل نهایی.
