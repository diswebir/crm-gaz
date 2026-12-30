# نقشه راه ۳ فاز (Project Roadmap)

این پروژه با روش **برنامه‌ریزی به‌موقع (Just-in-Time Planning)** در ۳ فاز اجرایی (پس از فاز ۰) تحویل داده می‌شود. تسک‌های دقیق هر فاز تنها پس از تکمیل و تأیید فاز قبلی تولید می‌شوند تا بر پایه کد واقعی و تست‌شده باشند.

---

## Phase 0 — کشف، معماری و برنامه‌ریزی فاز ۱ (`DONE`)
- تعیین استک فنی سازگار با cPanel بدون ترمینال و MySQL.
- ثبت پاسخ‌های کاربر، ADRها و `ENH-*`های مصوب در [`01_DECISIONS.md`](./01_DECISIONS.md).
- طراحی معماری، ERD، ماتریس RBAC و امنیت استقرار در [`00_ARCHITECTURE.md`](./00_ARCHITECTURE.md).
- تولید ۱۳ تسک اتمیک فاز ۱ در `docs/tasks/phase-1-mvp/`.
- **گیت خروجی:** تأیید صریح کاربر پیش از نوشتن اولین خط کد.

---

## Phase 1 — MVP (حداقل‌های اجرایی قابل استفاده) (`DONE — 13 / 13`)

هدف: تحویل یک سیستم کامل، قابل نصب روی cPanel بدون ترمینال، امن و تست‌شده برای مدیریت کارمندان، محصولات، مشتریان، پروفایل ۳۶۰ درجه، فاکتورها (با چاپ A4/حرارتی و PDF فارسی RTL) و داشبوردهای نقش‌محور.

- [x] [`P1-T01`](./tasks/phase-1-mvp/P1-T01-project-scaffolding-and-core-runtime.md) — Project Scaffolding & Core Runtime *(NFR)*
- [x] [`P1-T02`](./tasks/phase-1-mvp/P1-T02-database-layer-and-mvp-migrations.md) — Database Layer & MVP Migrations *(NFR)*
- [x] [`P1-T03`](./tasks/phase-1-mvp/P1-T03-ui-shell-rtl-jalali-and-theme-engine.md) — UI Shell, RTL, Jalali & Theme Engine *(FR-15, FR-18)*
- [x] [`P1-T04`](./tasks/phase-1-mvp/P1-T04-installation-wizard-and-whitelabel-setup.md) — Installation Wizard & White-Label Setup *(FR-00)*
- [x] [`P1-T05`](./tasks/phase-1-mvp/P1-T05-authentication-rbac-and-audit-foundation.md) — Authentication, RBAC & Audit Foundation *(FR-08, ENH-05)*
- [x] [`P1-T06`](./tasks/phase-1-mvp/P1-T06-staff-management-transfer-and-safe-deletion.md) — Staff Management, Transfer & Safe Deletion *(FR-08, ENH-05)*
- [x] [`P1-T07`](./tasks/phase-1-mvp/P1-T07-products-pricing-and-inventory.md) — Products, Pricing & Concurrency-Safe Inventory *(FR-01, ENH-01 core)*
- [x] [`P1-T08`](./tasks/phase-1-mvp/P1-T08-shipping-methods-and-system-settings.md) — Shipping Methods & System Settings *(FR-00, FR-15, FR-16)*
- [x] [`P1-T09`](./tasks/phase-1-mvp/P1-T09-customers-crud-and-privacy-safe-dedup.md) — Customers CRUD & Privacy-Safe Deduplication *(FR-02, ENH-03)*
- [x] [`P1-T10`](./tasks/phase-1-mvp/P1-T10-customer-360-profile-and-notes.md) — Customer 360° Profile & Notes *(FR-03)*
- [x] [`P1-T11`](./tasks/phase-1-mvp/P1-T11-sales-invoices-and-stock-transactions.md) — Sales Invoices & Atomic Stock Transactions *(FR-07, FR-16)*
- [x] [`P1-T12`](./tasks/phase-1-mvp/P1-T12-invoice-printing-a4-thermal-and-rtl-pdf.md) — Invoice Printing (A4/Thermal) & RTL PDF *(FR-07)*
- [x] [`P1-T13`](./tasks/phase-1-mvp/P1-T13-mvp-dashboards-basic-search-and-e2e-gate.md) — MVP Dashboards, Quick Search & Phase 1 Gate *(FR-11)*

**گیت خروجی فاز ۱:** اجرای کامل تست‌ها، پیش‌نمایش زنده، خلاصه فارسی و تأیید کاربر ← سپس تولید فایل‌های تسک فاز ۲.

---

## Phase 2 — استقرار کامل قابلیت‌ها (`DONE — 12 / 12`)

- [x] [`P2-T01`](./tasks/phase-2-full/P2-T01-migrations-seeds-and-vendor-bundles.md) — Phase 2 Migrations, Seeds, Vendor Bundles & Branding Alignment
- [x] [`P2-T02`](./tasks/phase-2-full/P2-T02-bulk-product-import.md) — Bulk Product Import via Excel/CSV & Template *(FR-01)*
- [x] [`P2-T03`](./tasks/phase-2-full/P2-T03-product-batches-and-expiry.md) — Product Batches, Expiry Dates & Near-Expiry Alerts *(ENH-01)*
- [x] [`P2-T04`](./tasks/phase-2-full/P2-T04-global-search-and-advanced-filters.md) — Global Command Palette (`Ctrl+K`) & Advanced Customer Filter *(FR-04, FR-10, ENH-03)*
- [x] [`P2-T05`](./tasks/phase-2-full/P2-T05-loyalty-tiers-and-gamification.md) — Customer Loyalty Tiers & Gamification *(FR-06)*
- [x] [`P2-T06`](./tasks/phase-2-full/P2-T06-b2b-tags-and-followups.md) — B2B Organization Profiles, Seasonal Tags & Follow-ups *(FR-13, ENH-04, ENH-08)*
- [x] [`P2-T07`](./tasks/phase-2-full/P2-T07-installments-and-sayadi-checks.md) — Installment Sales, Sayadi Checks & Private Check Images *(FR-14)*
- [x] [`P2-T08`](./tasks/phase-2-full/P2-T08-customer-export-excel-and-pdf.md) — Customer Export to Excel & RTL PDF with Purchased Products *(FR-12)*
- [x] [`P2-T09`](./tasks/phase-2-full/P2-T09-analytics-and-chartjs.md) — Analytics Dashboard & Local `Chart.js` Reports *(FR-09, No AI)*
- [x] [`P2-T10`](./tasks/phase-2-full/P2-T10-queue-and-bale-telegram-bots.md) — Async MySQL Job Queue & Bale/Telegram Bots *(FR-17, No Proxy)*
- [x] [`P2-T11`](./tasks/phase-2-full/P2-T11-announcements-and-audit-viewer.md) — Internal Announcements (Read Receipts) & Audit Log Viewer *(FR-19, ENH-05)*
- [x] [`P2-T12`](./tasks/phase-2-full/P2-T12-backups-cpanel-zip-and-phase2-gate.md) — Pure-PHP Backups, cPanel ZIP Packager & Phase 2 Gate *(ENH-06, FR-15, FR-18)*

**گیت خروجی فاز ۲:** اجرای کامل تست‌ها، پیش‌نمایش زنده، خلاصه فارسی و تأیید کاربر ← سپس تولید فایل‌های تسک فاز ۳.

- **`FR-01` (Bulk Import):** ورود گروهی محصولات با Excel (`.xlsx`/`.csv`) + فایل نمونه، پیش‌نمایش اعتبارسنجی و گزارش خطای سطربه‌سطر.
- **`FR-04` & `FR-10`:** جستجوی سراسری کامل (`Ctrl+K` / `Cmd+K`) روی همه موجودیت‌ها (با رعایت RBAC) + فیلتر پیشرفته چندمعیاره مشتریان.
- **`FR-06`:** لول‌بندی مشتریان / گیمیفیکیشن (قوانین قابل تنظیم، نشان‌ها، تخفیف سطحی، محاسبه خودکار و نمایش نوار پیشرفت در پروفایل ۳۶۰ درجه).
- **`FR-09` (Graphical & Tabular):** داشبورد تحلیلی و نمودارهای گرافیکی (`Chart.js` محلی): روند فروش، مقایسه کانال‌ها، پرفروش‌ترین گزها، جدول رتبه فروشندگان، B2B در برابر B2C *(بخش تحلیل متنی AI مطابق تصمیم کاربر در حالت تعویق است)*.
- **`FR-12`:** خروجی مشتریان فیلترشده/انتخاب‌شده به **Excel (`.xlsx`)** و **PDF فارسی RTL** همراه با **لیست ساختاریافته محصولات خریداری‌شده توسط هر مشتری** (با رعایت RBAC).
- **`FR-13`:** فروش سازمانی و عمده تکمیلی (شناسه ملی، کد اقتصادی، شماره ثبت، رابطین مجاز، سقف اعتبار، قیمت اختصاصی/عمده).
- **`FR-14`:** فروش قسطی و چکی (برنامه اقساط، پیش‌پرداخت، سررسید شمسی، وضعیت‌ها، ثبت چک با **شناسه صیادی**، بانک/شعبه، آپلود خصوصی تصویر چک).
- **`FR-17`:** یکپارچه‌سازی **بات بله** (`https://tapi.bale.ai` — اصلی) و **بات تلگرام** (اتصال مستقیم + `custom_base_url` اختیاری، بدون پروکسی) از طریق الگوی Adapter و صف غیرهمزمان MySQL + گزارش خودکار ثبت مشتری جدید.
- **`FR-15` & `FR-18`:** تکمیل و پولیش هر ۵ پالت رنگی × ۲ حالت روشن/تیره (۱۰ ترکیب) با رعایت کنتراست WCAG.
- **`FR-19`:** اعلانات داخلی مدیریت (ارسال به همه/نقش/کاربر، سطح اولویت، مرکز اعلان و رسید خوانده‌شدن Read Receipts).
- **قابلیت‌های `ENH-*` مصوب:**
  - `ENH-01`: مدیریت بچ/لات، تاریخ انقضا و هشدار نزدیک انقضا.
  - `ENH-03`: تکمیل بررسی تکراری (همراه با پیش‌نمایش و اخطار زنده در فرم).
  - `ENH-04`: یادآور خودکار (چک/قسط، تولد، مشتریان غیرفعال) و برچسب‌های فصلی (نوروز، یلدا، هدایای سازمانی).
  - `ENH-05`: پنل مشاهده و فیلتر گزارش ممیزی (Audit Log).
  - `ENH-06`: پشتیبان‌گیری و بازیابی دیتابیس با **PHP خالص** (بدون `mysqldump`) + زمان‌بندی Cron.
  - `ENH-08`: لاگ تماس و پیگیری‌های زمان‌بندی‌شده (Follow-up) برای فروشندگان.
- **بسته‌بندی cPanel:** اسکریپت ساخت بسته ZIP تمیز و آماده آپلود روی cPanel (بدون `node_modules`، `tests` و `resources`).

---

## Phase 3 — دیباگ جامع، QA، ممیزی امنیتی و پولیش نهایی (`DONE — 7 / 7`)

*(فایل‌های تسک پس از تأیید فاز ۲ در `docs/tasks/phase-3-qa/` تولید شدند.)*

- [x] [`P3-T01`](./tasks/phase-3-qa/P3-T01-rbac-idor-penetration-audit.md) — RBAC & IDOR Penetration Audit (HTTP-level)
- [x] [`P3-T02`](./tasks/phase-3-qa/P3-T02-security-hardening-audit.md) — Security Hardening Audit (CSRF/XSS/SQLi/Upload/Install Lock/Open Redirect)
- [x] [`P3-T03`](./tasks/phase-3-qa/P3-T03-edge-cases-resilience.md) — Edge Cases & Resilience
- [x] [`P3-T04`](./tasks/phase-3-qa/P3-T04-ui-contrast-localization-audit.md) — UI/UX, RTL/Responsive & 10-Theme WCAG Contrast Audit
- [x] [`P3-T05`](./tasks/phase-3-qa/P3-T05-performance-n-plus-one-indexes.md) — Performance Audit (N+1 Elimination, Index Verification)
- [x] [`P3-T06`](./tasks/phase-3-qa/P3-T06-e2e-cross-module-regression.md) — Full E2E Cross-Module Regression
- [x] [`P3-T07`](./tasks/phase-3-qa/P3-T07-final-docs-cpanel-zip-gate.md) — Final Documentation, cPanel ZIP Rebuild & Release Gate

- تست رگرسیون E2E کامل روی تمام جریان‌های کاری و تعامل بین ماژول‌ها.
- **ممیزی امنیتی و تست نفوذ RBAC/IDOR:** بررسی عملی عدم دسترسی فروشنده به داده دیگران در تمامی مسیرها (نمایش، ویرایش، جستجو، خروجی، PDF، چاپ، آپلود خصوصی)، قفل ویزارد، رمزنگاری کلیدها، SQLi/XSS/CSRF، Rate Limiting، و محافظت `.htaccess`.
- **تست موارد مرزی (Edge Cases):** حذف کارمند با تقسیم مشتری، کسر موجودی همزمان، چک برگشتی، فایل اکسل خراب، خروجی بزرگ PDF/Excel، قطعی/تایم‌اوت بات بله/تلگرام، سال‌های کبیسه جلالی، نصب در زیرپوشه.
- **ممیزی UI/UX و بومی‌سازی:** بررسی RTL، ریسپانسیو (دسکتاپ/تبلت/موبایل) و کنتراست در هر **۱۰ ترکیب تم**.
- **بهینه‌سازی و مستندسازی نهایی:** پروفایل کوئری‌ها، حذف N+1، بهینه‌سازی ایندکس‌ها، تست شبیه‌سازی بار (۱۰۰ کاربر همزمان)، و نگارش `README.md` کامل و راهنمای نصب روی cPanel بدون ترمینال (همراه با چک‌لیست تست روی MySQL واقعی).

---

## موارد تعویق‌یافته (`DEFERRED`)
- `FR-05` — اتصال AI/LLM (BYOK) و کلیدهای API
- `FR-09` (بخش AI) — تولید گزارش متنی تحلیلی توسط هوش مصنوعی
- `FR-17` (بخش پروکسی) — پشتیبانی HTTP/SOCKS5 Proxy برای تلگرام
- `ENH-02` — انبارداری چندانباره
- `ENH-07` — همگام‌سازی فروشگاه آنلاین (ووکامرس) و آداپتور پیامک
