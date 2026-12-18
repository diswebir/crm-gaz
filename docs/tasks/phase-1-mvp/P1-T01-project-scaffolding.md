---
id: P1-T01
title: پروژه‌سازی، ابزارهای توسعه و Test Harness
phase: 1
priority: Critical
status: TODO
dependencies: []
persona: Architect
req_ref: [NFR]
---

## 🎯 Goal (هدف تسک)
ساختار پروژه CodeIgniter 4 را با تمام پیکربندی‌های پایه (RTL، UTC، مسیرها، فیلترها، کش/لاگ فایلی) بالا بیاوریم و یک Test Harness مستقل (بدون PHPUnit) آماده کنیم تا بقیه تسک‌ها بتوانند «تست اول» را اجرا و رگرسیون بگیرند.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- دریافت بسته رسمی `codeigniter4/framework` (آخرین تگ پایدار از `codeload.github.com`) و استخراج در ریشه پروژه؛ ثبت نسخه دقیق در `docs/01_DECISIONS.md`.
- راستی‌آزمایی حداقل نسخه PHP مورد نیاز فریم‌ورک (از `composer.json` داخل بسته) و ثبت آن؛ ساخت `tools/check-env.php` که نسخه PHP و اکستنشن‌ها (`pdo_mysql`, `mbstring`, `curl`, `openssl`, `dom`, `xml`, `zip`, `fileinfo`, `gd`) را چک می‌کند (منبع مشترک با ویزارد نصب).
- پیکربندی:
  - `app/Config/App.php`: `baseURL` از `.env`، `indexPage`، `forceGlobalSecureRequests` (در صورت HTTPS).
  - `app/Config/Database.php`: گروه‌های `default` (MySQL از `.env`) و `tests` (SQLite فایلی/حافظه‌ای).
  - `app/Config/Boot/*.php`: `date_default_timezone_set('UTC')`؛ `mb_internal_encoding('UTF-8')`.
  - `app/Config/Cache.php` و `Session`: درایورهای **file** (سازگار با هاست اشتراکی).
  - `app/Config/Filter.php`: ثبت فیلترهای `installed`, `auth`, `permission` (بدون رفتار — پیاده‌سازی در T04/T05؛ فقط سیم‌کشی و تست بارگذاری).
  - `app/Config/Routes.php`: گروه‌های `/install`, `/auth`, `/admin`, `/ajax` با placeholder نه (هیچ route اضافه نشود تا تسک‌های بعدی).
- ساخت پوشه‌ها: `app/{Controllers/{Install,Auth,Admin,Ajax}, Models, Services, Libraries, Helpers, Filters, Views/{layout,partials}}`, `tests/{unit,feature,harness}`, `tools/`, `dist/`.
- **وابستگی‌های vendor شده در همین تسک:**
  - `public/assets/vendor/alpine.min.js` و `chart.umd.js` از `registry.npmjs.org`.
  - `public/fonts/vazirmatn/` (فایل‌های woff2/ttf از مخزن `rastikerdar/vazirmatn`).
  - `app/Libraries/tcpdf/` (بسته `tecnickcom/TCPDF`) و `app/Libraries/arphp/` (مخزن `khaled-alshamaa/Ar-php`) — فقط در اینجا fetch می‌شوند؛ اتصال PDF در T11.
  - اسکریپت `tools/fetch-deps.sh` برای تکرارپذیری (curl + unzip).
- **Tailwind:** `package.json` فقط در محیط توسعه؛ `tools/build-css.sh` خروجی `public/assets/css/app.css` را می‌سازد (شامل پریفیکس RTL و متغیرهای تم — هماهنگ با T03). `.gitignore` شامل `node_modules/`, `dist/`, `writable/{cache,logs,session}/*`.
- **Test Harness:**
  - `tests/run.php`: کشف و اجرای `tests/unit/*Test.php` و `tests/feature/*Test.php`؛ خروجی خوانا (✓/✗ به‌همراه شکست‌ها)؛ exit code غیرصفر در صورت شکست.
  - `tests/harness/Expect.php`: assertion های سبک (`expect($x)->toBe(...)`, `toContain`, `toThrow`, `assertTrue/False/Null`، شمارنده‌ها).
  - `tests/harness/Requester.php`: بوت CI4، تنظیم `$_SERVER/$_GET/$_POST`، اجرای `$codeigniter->run($routes)`، بازگرداندن `Response` (وضعیت، هدر، بدنه) + پاک‌سازی DB گروه `tests` بین تست‌ها.
  - یک تست نمونه سالم در هر دو پوشه برای اثبات کارکرد هارنس.
- فایل `.env.example` (نام‌ها: `baseURL`, `database.default.*`, `app.forceGlobalSecureRequests`) + راهنمای کوتاه English در `tools/README.md`.

## 🚫 Out of Scope (خارج از محدوده)
- هیچ مهاجرت، مدل، کنترلر، ویو یا منطق کسب‌وکار (به T02–T04).
- پیاده‌سازی فیلترهای واقعی auth/permission/installed (فقط سیم‌کشی).
- PDF (اتصال در T11)، ایجاد بسته استقرار (T13).

## 🧪 Test Plan (استراتژی تست)
- **Unit:** `tests/unit/EnvCheckTest.php` — اجرای `tools/check-env.php` روی PHP فعلی باید موفق شود؛ فهرست اکستنشن‌های موجود true و غیرموجود false.
- **Unit:** `tests/unit/HarnessSmokeTest.php` — assertion های موفق و شکست‌خورده (شکستِ عمدی در زیرمجموعه جداگانه، انتظار exit≠0).
- **Integration:** `tests/unit/BootTest.php` — اجرای `Requester` با یک route آزمایشی موقت تعریف‌شده در خود تست؛ انتظار 200 و بدنه خالی/پیش‌فرض؛ پاک‌سازی route پس از تست.
- **دستی:** `bash tools/build-css.sh` باید `public/assets/css/app.css` با حجم > 5KB بسازد.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] `php tests/run.php` (از طریق `npx php-wasm-cli`) با exit code صفر و خروجی «همه سبز».
- [ ] ساختار پوشه‌ها مطابق بخش ۳ `00_ARCHITECTURE.md`.
- [ ] `tools/fetch-deps.sh` بی‌خطا دوباره اجرا می‌شود (idempotent).
- [ ] هیچ `// TODO` یا placeholder در فایل‌های تحویلی.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز شدند (T01 → IN_PROGRESS/DONE).

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
- **Test Results:**
- **Notes / Risks:**
