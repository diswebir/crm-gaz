# معماری سیستم — CRM چندکاناله کارخانه گز

> **نسخه:** 1.0 (فاز ۰) · **وضعیت:** در انتظار تأیید کاربر قبل از کدنویسی فاز ۱
> **Single Source of Truth** برای تصمیمات فنی است. هر تغییر معماری باید در `01_DECISIONS.md` ثبت شود.

---

## ۱) خلاصه‌ی ارزیابی و تصمیم اصلی

**Constraint مطلق:** نصب روی هاست **cPanel اشتراکی با MySQL و بدون ترمینال** (نه Composer، نه npm روی سرور، نه pip، نه Docker).
**مقیاس:** تک‌شعبه، حداکثر ~۱۰۰ کاربر همزمان.
**تصمیم:** استک **Stack A** — PHP 8 «خالص» بدون هیچ وابستگی خارجی (Zero-Dependency)، PDO برای MySQL، MVC سبک اختصاصی.

| گزینه | وضعیت | دلیل |
|---|---|---|
| **Stack A — PHP 8 خالص + PDO MySQL** ✅ | **انتخاب شد** | روی هر cPanel نصب می‌شود؛ آپلود ZIP + phpMyAdmin + ویزارد وب؛ صفر وابستگی؛ مصرف RAM پایین |
| Stack B — Node.js + Express | رد شد | اجرا روی هاست فقط با «Setup Node.js App» (CloudLinux) ممکن است؛ همه‌ی cPanelها ندارند؛ آپلود `node_modules` بدون ترمینال دردسر است |
| Stack C — Laravel + vendor آماده | رد شد | نیاز به Composer/Packagist برای ساخت vendor (در این محیط و روی هاست بدون ترمینال ناممکن)؛ سنگین برای هاست اشتراکی ضعیف |

---

## ۲) استک قطعی (Stack A)

| لایه | انتخاب | جزئیات |
|---|---|---|
| زبان | **PHP ≥ 8.1** (هدف اصلی 8.2/8.3) | بدون Composer؛ همه‌ی کد در ریپو است |
| دیتابیس | **MySQL 5.7 / 8.0** — InnoDB — `utf8mb4` / `utf8mb4_unicode_ci` | دسترسی فقط از طریق **PDO prepared statements** |
| فرانت‌اند | HTML + CSS + Vanilla JS (RTL) — **بدون build step** | قالب‌های PHP نیتیو؛ آیکون‌های inline SVG |
| نمودارها | **SVG تولیدشده در سرور (PHP)** | صفر کتابخانه‌ی خارجی؛ RTL-native |
| فونت | **Vazirmatn** (woff2) — embed محلی | دانلود از GitHub release در زمان توسعه توسط توسعه‌دهنده |
| تقویم | **کتابخانه‌ی جلالی (jalaali) پیاده‌شده‌ی اختصاصی** با تست واحد کامل | ذخیره‌ی timestampها همیشه **UTC / ISO 8601**؛ تبدیل به جلالی در لایه‌ی نمایش (Asia/Tehran) |
| فاکتور PDF | **HTML چاپی سفیدبرچسب (A4 + فیش حرارتی 80mm) → Print → Save as PDF مرورگر** | مرورگرها shaping فارسی را بی‌نقص انجام می‌دهند؛ صفر وابستگی (تصمیم ADR-002) |
| خروجی Excel | **`.xlsx` واقعی با `ZipArchive` داخلی PHP** (SpreadsheetML) + fallback خودکار به **CSV با UTF-8 BOM** | اگر `ext-zip` نبود سیستم خودکار به CSV می‌رود |
| جلسات/احراز | Session خالص PHP + CSRF token + bcrypt (`password_hash`) | بدون JWT؛ بدون وابستگی |
| صف پیام | **DB Queue** (جدول `jobs`) + drain در کران/هنگام لاگین/عملیات + URL کران با توکن محرمانه | بدون daemon؛ مناسب هاست بدون ترمینال (استفاده از فاز ۲) |
| مهاجرت دیتابیس | فایل‌های SQL شماره‌دار در `database/migrations/` + جدول `schema_migrations` + اجرای وب‌محور (ویزارد/پنل مدیریت) | بدون `artisan`؛ قابل اجرا از UI |
| تست | **مینی‌رانر تست اختصاصی** `php tests/run.php` + **GitHub Actions** (PHP 8.2 + سرویس `mysql:8.0`) | شرح کامل در بخش ۹ |
| پشتیبان‌گیری | **دانلود SQL dump خالص PHP** (ساختار + داده) از پنل مدیریت + راهنمای restore با phpMyAdmin | بدون `mysqldump`؛ ENH-06 |

> هیچ‌یک از این موارد روی هاست اجرا یا نصب نمی‌شود جز از طریق: آپلود فایل‌ها + phpMyAdmin + باز کردن ویزارد در مرورگر.

---

## ۳) مدل استقرار روی cPanel (بدون ترمینال)

### ۳.۱ ساختار پیشنهادی (پیش‌فرض پس از آپلود به `public_html/`)
```text
public_html/
└── crm/                        ← کل اپلیکیشن (یا public_html/ مستقیم اگر اپ root سایت باشد)
    ├── index.php               ← Front Controller (تنها نقطه ورود)
    ├── .htaccess               ← ریرایت + امنیت سراسری
    ├── app/                    ← هستهٔ اپ (Core/Modules/Support) — DENY از بیرون
    ├── config/                 ← config.php (ساختهٔ ویزارد) — DENY از بیرون
    ├── database/
    │   └── migrations/         ← فایل‌های SQL شماره‌دار — DENY از بیرون
    ├── resources/              ← views، css، js، fonts
    ├── storage/
    │   ├── logs/               ← لاگ خطا — DENY
    │   ├── uploads/            ← تصاویر/لوگوها (با .htaccess امن) — فقط درخواست‌های مستقیم امن
    │   └── installed.lock      ← قفل ویزارد (محتوا + تاریخ نصب)
    ├── docs/                   ← (اختیاری) این فایل‌ها — DENY
    └── storage/backups/        ← dumpها — DENY
```

### ۳.۲ قواعد امنیتی استقرار
- ریشه‌ی داک‌روت می‌تواند `public_html/crm/` باشد؛ اگر هاست اجازه داد بهتر است فقط محتوای `public/` (همان `index.php + assets`) در docroot باشد و باقی **بالاتر از public_html** قرار گیرد — هر دو الگو پشتیبانی می‌شوند (متغیر `APP_BASE_PATH`).
- `.htaccess` مادر: `Options -Indexes`، deny مستقیم برای `app/`, `config/`, `storage/logs/`, `storage/backups/`, `database/`, `docs/`؛ هدرهای امنیتی (`X-Content-Type-Options`, `Referrer-Policy`, `X-Frame-Options: SAMEORIGIN`, CSP پایه برای خود اپ).
- `config/config.php` پس از نصب توسط ویزارد ساخته می‌شود و حاوی DB credentials و `APP_SECRET` است؛ در `.gitignore` قرار دارد.
- **بازنشانی ویزارد فقط با env flag**: خط `SetEnv CRM_SETUP_RESET 1` در `.htaccess` (Apache) — پس از اتمام دوباره پاک می‌شود.

---

## ۴) ساختار پوشه‌های کد (هنگام فاز ۱)

```text
crm-gaz/
├── index.php                  # Front controller: load config → autoload → router → response
├── app/
│   ├── Core/                  # App, Router, Request, Response, Session, Database(PDO), View, Csrf, Auth, Rbac
│   ├── Support/               # Jalali.php, PersianText.php, Money.php, Audit.php, Upload.php, Xlsx.php(мініمال)
│   ├── Modules/
│   │   ├── Setup/             # ویزارد نصب (FR-00)
│   │   ├── Auth/              # ورود/خروج/تغییر رمز (FR-08 subset)
│   │   ├── Staff/             # مدیریت کارکنان، نقش‌ها، انتقال مشتری، حذف امن (FR-08)
│   │   ├── Catalog/           # محصولات، قیمت چندسطحی، مشخصات گز، موجودی همزمانی‌امن (FR-01, ENH-01)
│   │   ├── Customers/         # مشتریان + پروفایل ۳۶۰° + تشخیص تکراری (FR-02, FR-03, ENH-03, ENH-08)
│   │   ├── Sales/             # فاکتورها + چاپ A4/فیش + ارسال‌ها (FR-07, FR-16)
│   │   ├── Dashboard/         # داشبورد مدیریت و فروشنده + ویجت‌های میانبر (FR-11)
│   │   ├── Search/            # جستجوی سراسری فیلترشده با RBAC (FR-04-lite)
│   │   ├── Reports/           # گزارش‌های پایه (FR-09 با نمودار SVG؛ گزارش هوش مصنوعی: در فاز ۲)
│   │   ├── Audit/             # مشاهدهٔ لاگ ممیزی (ENH-05)
│   │   └── Backup/            # بکاپ SQL دانلودی (ENH-06)
├── config/                    # config.sample.php (در گیت) · config.php (تولیدی، ignored)
├── database/migrations/       # 0001_core.sql, 0002_seed_roles.sql, ...
├── resources/{views,css,js,fonts,icons}
├── storage/{logs,uploads,backups}
├── tests/                     # مینی‌رانر + Unit/Integration (php tests/run.php)
├── docs/                      # همین فولدر
└── build/build-zip.sh         # ساخت dist/crm-gaz.zip نهایی برای آپلود روی هاست
```

---

## ۵) طراحی دیتابیس (خلاصه ERD)

**اصول:** همه‌ی timestampها `DATETIME` به‌صورت UTC؛ همه‌ی مبالغ `BIGINT` (عدد صحیح ارزی)؛ soft-delete با ستون `deleted_at`؛ `created_at/updated_at` همه‌جا؛ FK با `ON DELETE RESTRICT` (حذف امن دستی است)؛ جدول `audit_logs` بدون UPDATE/DELETE در لایه‌ی اپ.

### جداول فاز ۱
- `settings(key PK, value TEXT, updated_at)` — تنظیمات کلید/مقدار (ارز، VAT پیش‌فرض، پیشوند فاکتور، وایت‌لیبل، قفل ویزارد، پالت/حالت پیش‌فرض).
- `users(id, full_name, username UNIQUE, phone, password_hash, role_id FK, is_active, deleted_at, last_login_at, created_at, updated_at)`
- `roles(id, name ENUM('super_admin','sales_manager','sales_rep'), label_fa, is_system)` + `permissions(id, key UNIQUE, label_fa)` + `role_permissions(role_id, permission_id)` — RBAC دانه‌دانه.
- `customers(id, type ENUM('individual','organization') DEFAULT 'individual', full_name, national_id, phone, phone2, city, address, channel ENUM('in_person','online','b2b'), birth_date DATE NULL (میلادی), assigned_to FK users NULL, created_by FK, loyalty_tier VARCHAR NULL (فاز ۲), shipping_pref, notes_summary?, deleted_at, timestamps)`
- `customer_interactions(id, customer_id FK, user_id FK, type ENUM('call','meeting','note','follow_up'), body, due_at NULL, done_at NULL, created_at)` — ENH-08.
- `products(id, sku UNIQUE, barcode NULL, name, product_type ENUM('loghmeh','ardi','angabini','sugar_free','gift'), nut_type ENUM('pistachio','almond','mixed','none') NULL, nut_percent TINYINT NULL, weight_g INT NULL, packaging VARCHAR, base_price BIGINT, price_online BIGINT, price_wholesale BIGINT, stock INT NOT NULL DEFAULT 0 CHECK(stock>=0), low_stock_threshold INT DEFAULT 10, batch_no VARCHAR NULL, expiry_date DATE NULL, is_active, deleted_at, timestamps)`
- `stock_movements(id, product_id FK, qty INT (signed), type ENUM('purchase','sale','adjustment','cancel_restock'), reference_type, reference_id, note, created_by, created_at)` — دفتریت موجودی append-only.
- `shipping_methods(id, name, fee BIGINT DEFAULT 0, sort_order, is_active)` — FR-16.
- `invoices(id, number VARCHAR UNIQUE (e.g. INV-1404-0001), customer_id FK, salesperson_id FK (immutable attribution), channel ENUM(...), subtotal BIGINT, discount_type, discount_value, discount_amount BIGINT, shipping_cost BIGINT, tax_rate DECIMAL(5,2) (دستی، پیش‌فرض از settings), tax_amount BIGINT, grand_total BIGINT, payment_status ENUM('paid','partial','unpaid'), shipping_method_id FK NULL, tracking_code NULL, delivery_status ENUM('pending','shipped','delivered','returned') DEFAULT 'pending', note, status ENUM('active','cancelled'), cancelled_at, timestamps)`
- `invoice_items(id, invoice_id FK ON DELETE CASCADE, product_id FK, name_snapshot, qty INT, unit_price BIGINT, line_discount_amount BIGINT, line_total BIGINT)`
- `invoice_counters(year SMALLINT, seq INT, PK(year))` — شماره‌گذاری اتمیک در ترنزاکشن.
- `audit_logs(id, user_id FK NULL, action VARCHAR, entity_type, entity_id, meta JSON, ip, created_at)` — ENH-05.
- `schema_migrations(version PK, applied_at)`

### جداول فاز ۲ (فقط نام؛ در همین فاز صفر ساخته نمی‌شوند)
`organizations`, `org_contacts`, `installments`, `checks`, `announcements`, `announcement_receipts`, `jobs`, `loyalty_tiers`, `customer_points`, `ai_reports` … (طبق FR-13/14/17/18/19).

### ایندکس‌های حیاتی
`customers(phone)`, `customers(national_id)`, `customers(assigned_to)`, `customers(channel, created_at)`, `products(name)`, `products(sku)`, `invoices(number)`, `invoices(customer_id)`, `invoices(salesperson_id, created_at)`, `stock_movements(product_id, created_at)`, `audit_logs(entity_type, entity_id)`, `customer_interactions(due_at, done_at)`.

---

## ۶) RBAC و جداسازی داده در سطح ردیف (CRITICAL)

### نقش‌ها (سیستم)
| نقش | توضیح |
|---|---|
| `super_admin` | همه‌چیز؛ تنظیمات، ویزارد/بازنشانی، بکاپ، قالب‌ها |
| `sales_manager` | + مشاهده‌ی همه‌ی داده‌ها، گزارش‌ها، انتقال مشتری بین فروشندگان، مدیریت کارکنان (به‌جز super_admin) |
| `sales_rep` | فقط مشتریان **تخصیص‌داده‌شده به خودش** (`customers.assigned_to = خودش`) + فاکتور/تعامل/پیگیری همان‌ها؛ محصولات (خواندنی)؛ داشبورد شخصی |

### مجوزها (نمونه کلیدی؛ لیست کامل در migration 0002)
`staff.view|create|edit|deactivate|delete` · `customers.view_own|view_team|view_all` · `customers.create|edit_own|edit_all|delete` · `customers.transfer` · `products.view|manage` · `invoices.create|view_own|view_all|cancel` · `reports.view` · `audit.view` · `backup.download` · `settings.manage` · `announcements.manage`

### قواعد اعمال (Enforcement در بک‌اند — نه فرانت)
1. **Scope اجباری روی هر query**: تمام خواندن/نوشتن مشتری/فاکتور از `Scope::forCurrentUser($query)` می‌گذرد؛ فروشنده: `assigned_to = :me` (مشتریان) و `salesperson_id = :me` (فاکتورها).
2. **IDOR → 404** (نه 403) برای عدم افشای وجود رکورد؛ در لایه‌ی API.
3. صادرات (Excel/PDF) دقیقاً همان scope را اعمال می‌کند — خروجی هرگز وسیع‌تر از دید کاربر نیست (تست امنیتی منفی دارد).
4. **انتقال مشتری** تک و گروهی: فقط `sales_manager|super_admin`؛ هر انتقال در `audit_logs` با جزئیات؛ مشتریِ تکراری cross-owner فقط با «هشدار اتم-کد» (ENH-03) بدون افشای داده شناسایی می‌شود.
5. **حذف امن کارکن**: اگر کاربرِ هدف مشتری دارد، حذف «سافت/غیرفعال» + الزام انتخاب هدف/هدف‌های جایگزین؛ همه‌ی مشتریان با حفظ `assigned_to` تاریخچه به گیرندگان منتقل می‌شوند؛ `invoices.salesperson_id` **هرگز بازنویسی نمی‌شود**؛ عملیات + شناسه‌های مشتریان منتقل‌شده در `audit_logs`.
6. ویرایش فاکتور: فروشنده فقط فاکتور «خودش» و فقط تا قبل از cancel؛ cancel فقط manager/admin؛ cancel → برگشت موجودی + audit.

---

## ۷) قرارداد API و Routing

- الگو: `/{module}/{action}[/{id}]` — مثال: `/sales/invoice/create`, `/customers/profile/123`.
- متدها: فقط `GET` (نمایش) و `POST` (تغییر حالت) — فرم HTML + CSRF؛ هیچ JSON API عمومی در فاز ۱ نیست (همه‌ی پاسخ‌ها HTML جز دانلود خروجی‌ها).
- پاسخ خطا: صفحه‌ی خطای فارسی (404/403/500) با استایل اپ؛ JSON فقط برای endpoints داخلی جستجو (`/search/suggest`).
- تمام صفحات تحت middleware زنجیره‌ای: `web` → `auth` → `rbac:<permission>` → (برای ماژول‌های دارای مالکیت) `owner_scope`.

---

## ۸) امنیت

- **ورود**: rate-limit بر اساس IP+username (۵ تلاش ناموفق → قفل ۱۵ دقیقه، رکورد در جدول/فایل)؛ هشدار در audit.
- **CSRF**: توکن per-session در همه‌ی فرم‌های POST و validate سمت سرور.
- **XSS**: خروجی همیشه `htmlspecialchars` (helper `e()`)؛ CSP: `default-src 'self'` + inline styles محدود (بدون inline JS جز بوت‌استرپ تم بدون FOUC).
- **SQLi**: فقط prepared statements؛ هرگز concatenation.
- **Upload**: اعتبارسنجی MIME واقعی + extension whitelist (jpg,png,webp,svg بدون script برای لوگو؟ — SVG فقط sanitize‌شده؛ عملگری بهتر: فقط raster برای آواتار/لوگو؛ PDF attach ممنوع در فاز ۱) + نام تصادفی + ذخیره خارج از docroot یا زیر `storage/uploads` با `.htaccess` امن (`php_flag engine off` در مسیر آپلود).
- **Headers**: در `.htaccess` ریشه.
- **رمزها**: bcrypt (cost 12)؛ هرگز در لاگ.
- **اسرار**: `config.php` خارج از گیت؛ کلید API ماژول‌های آینده (فاز ۲) رمزنگاری‌شده در دیتابیس — در فاز ۱ هیچ کلید بیرونی نداریم.
- **لاگ**: بدون داده‌ی حساس؛ PII حداقلی (فقط idها).

---

## ۹) استراتژی تست (بدون PHP روی این سرور توسعه)

**واقعیت محیط توسعه:** در این sandbox هیچ باینری PHP وجود ندارد و دسترسی به apt/Packagist محدود است. استراتژی سه‌لایه:

1. **مینی‌رانر تست اختصاصی** (`tests/run.php`): بدون PHPUnit — تابع‌های `test_*()` + assert ساده + خلاصه‌ی سبز/قرمز؛ اجرای مستقیم: `php tests/run.php`. (قابل اجرا روی هر cPanel که PHP داشته باشد — حتی خود شما می‌توانید «Apply migrations» و «Run tests» را از پنل ادمین ببینید؛ دکمهٔ تست فقط در حالت `APP_ENV=development` نمایش داده می‌شود.)
2. **CI معتبر — GitHub Actions** (`.github/workflows/ci.yml` — در P1-T02 ساخته می‌شود): Ubuntu + PHP 8.2 + سرویس **MySQL 8.0** → job روی هر push: `php -l` روی همه‌ی فایل‌ها + اجرای کامل تست‌ها (واحد + یکپارچگی روی MySQL واقعی، شامل تست همزمانی کسر موجودی با دو کانکشن و تست‌های منفی IDOR).
3. **php-wasm (Node) — بازخورد سریع محلی** فقط برای تست منطق خالص (jalaali، کد ملی، ارقام فارسی، فرمول فاکتور) در این sandbox؛ به‌عنوان منبع حقیقتِ CI جایگزین نمی‌شود.

**پوشش اجباری هر تسک:** تست‌های تعریف‌شده در Test Plan تسک + اجرای رگرسیون کامل قبل از DONE.
**قانون صفر**: هیچ `// TODO`/placeholder/mock در تسک‌های تکمیل‌شده مجاز نیست.

---

## ۱۰) استانداردها و قرارداد کد

- نام‌گذاری کلاس‌ها PascalCase، فایل‌ها = نام کلاس + `.php` (PSR-4 سبک دستی با `spl_autoload_register` و prefix `App\`).
- تاریخ جلالی فقط از `Support\Jalali`؛ ارقام فارسی فقط از `Support\PersianText`؛ مبلغ فقط از `Support\Money`.
- حذف فیزیکی ممنوع برای `users/customers/products/invoices` — `deleted_at`.
- زمان نمایش: همیشه با helper `jalali_datetime($utc)` — تبدیل UTC→Asia/Tehran در لحظه‌ی نمایش.
- لاگ خطا: `storage/logs/app-YYYY-MM-DD.log` (JSON-lines)، بدون PII.
- هر PR/تسک DONE یعنی: تست‌ها سبز + `php -l` تمیز + مستندات (`02_STATUS.md`, `03_ROADMAP.md`, تسک) به‌روز.

---

## ۱۱) دامنه‌ی فازهای بعدی (خلاصه)

- **فاز ۲:** ایمپورت Excel محصولات (قالب نمونه + گزارش خطای ردیفی)، FR-04 جستجوی Ctrl+K کامل، FR-10 فیلتر پیشرفته، FR-06 سطوح وفاداری، FR-12 خروجی Excel/PDF مشتریان (+محصولات خریداری‌شده)، FR-13 B2B، FR-14 اقساط/چک صیادی، FR-05/FR-09 (فقط «گزارش استاندارد»؛ AI اختیاری و فاز ۳+)، FR-17 ربات (اولویت بله `tapi.bale.ai`؛ تلگرام با Base URL سفارشی اختیاری)، FR-18 پولیش ۵ پالت کامل، FR-19 اعلان‌ها با رسید خوانده‌شده، ENHهای مصوب، Docker/deploy (اختیاری).
- **فاز ۳:** E2E رگرسیون، ممیزی امنیتی RBAC/IDOR و پنتست فعال، edge cases (کسر موجودی همزمان، چک برگشتی، فایل Excel خراب، سال کبیسه جلالی، export بزرگ)، ممیزی UI/RTL/کنتراست ۵ تم×۲ حالت، بهینه‌سازی N+1 و ایندکس، نهایی‌سازی README/راهنمای مدیریت.

---

## ۱۲) ریسک‌ها و کاهش

| ریسک | کاهش |
|---|---|
| عدم وجود ext-zip روی هاست | fallback خودکار به CSV با BOM برای خروجی‌ها؛ ویزارد هشدار می‌دهد |
| فیلتر/قطعی تلگرام | فاز ۱: فقط اعلان داخلی؛ فاز ۲: بله اول، تلگرام فقط با Base URL سفارشی |
| اختلاف نسخه PHP هاست | هدف توسعه 8.1+؛ ویزارد نسخه را چک و پیام فارسی روشن می‌دهد |
| آپلود فایل‌های هسته توسط کاربر نهایی | README نصب مرحله‌ای + چک‌لیست نصب در خروجی نهایی |
| فراموشکاری در sync مستندات | قانون سخت در پروتکل تسک: به‌روزرسانی `02_STATUS.md/03_ROADMAP.md` اجباری است |
