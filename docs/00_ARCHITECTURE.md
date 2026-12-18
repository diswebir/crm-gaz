# ۰۰ — معماری سیستم CRM چندکاناله کارخانه گز

> این فایل **منبع حقیقت** برای تصمیمات معماری است. پیش از ادامه هر کار، این فایل و `01_DECISIONS.md` را بخوانید.
> آخرین به‌روزرسانی: فاز ۰ — در انتظار تأیید دروازه (Gate).

---

## ۱. پشته فناوری نهایی (Tech Stack)

| لایه | انتخاب | نسخه هدف |
|---|---|---|
| زبان | **PHP** | ≥ 8.2 (حداقلِ فریم‌ورک در T01 راستی‌آزمایی و در Wizard اجرا می‌شود) |
| فریم‌ورک | **CodeIgniter 4** (توزیع مستقل رسمی، **بدون Composer**) | 4.7.x (آخرین تگ پایدار) |
| پایگاه‌داده تولید | **MySQL 8 / MariaDB** (هاست cPanel کاربر) | InnoDB، `utf8mb4_unicode_ci` |
| پایگاه‌داده توسعه/تست | SQLite3 (فایل/حافظه — فقط در محیط توسعه) | — |
| قالب‌بندی سرور | Views اختصاصی CI4 + Helper ها | — |
| CSS | **Tailwind CSS** (کامپایل‌شده در محیط توسعه → یک فایل استاتیک) | v4 |
| JS سبک | **Alpine.js** (فایل vendor شده) | آخرین نسخه پایدار |
| نمودار | **Chart.js** (فایل vendor شده) | آخرین نسخه پایدار |
| فونت | **Vazirmatn** (woff2 + ttf، میزبانی‌شده در `public/fonts/`) | v33.x |
| PDF راست‌به‌چپ | **TCPDF 7.x + ArPHP (شکل‌دهی حروف عربی/فارسی)** | از GitHub |
| اکسل | نویسنده/خواننده حداقلی XLSX (ZipArchive + SimpleXML — اکستنشن‌های داخل PHP) | — |
| تقویم جلالي | Helper اختصاصی `Jalali` (الگوریتم ثابت، دارای تست واحد) | — |
| صف/کارها | در فاز ۱ نداریم (بدون حجم کار ناهمزمان)؛ فاز ۲ جدول `jobs` + Cron وب‌محور اضافه می‌کند | — |
| تست | اجرای‌کننده سبک اختصاصی (`tests/run.php`) + تست‌های واحد + تست‌های Feature در سطح HTTP | — |
| استقرار | **یک بسته ZIP از پیش ساخته‌شده** + ویزارد نصب وب‌محور | — |

### چرا CodeIgniter 4 و نه Laravel / Next.js / Python؟ (خلاصه ADR-001)

1. **قید اصلی کاربر:** نصب روی cPanel **بدون دسترسی ترمینال** → همه‌چیز باید از طریق File Manager، phpMyAdmin و مرورگر انجام شود.
2. توزیع CI4 **خودکفاست** (`app/ + system/ + public/`، بدون `vendor/`، بدون `composer install`، بدون `artisan/spark` اجباری) — دقیقاً مدل «دانلود و آپلود».
3. Laravel برای استقرار بدون ترمینال شکننده است (ساخت `vendor/`، `storage:link`، `config:cache`، دسترسی cron به `artisan`).
4. Node/Python روی هاست‌های اشتراکی ایران معمولاً پشتیبانی نمی‌شوند (Setup Node.js App اغلب غیرفعال است).
5. وابستگی‌های صفر = بسته کوچک، امن‌تر، و قابل بازبینی توسط کاربر.

---

## ۲. مدل استقرار روی cPanel (بدون ترمینال)

```text
۱) دانلود crm-gaz-deploy.zip تولیدشده توسط T13
۲) آپلود + Extract در File Manager (مثلاً ~/crm-gaz)
۳) ساخت دیتابیس + کاربر در «MySQL Databases» و افزودن کاربر به دیتابیس
۴) تنظیم Document Root دومین/زیردومین روی ~/crm-gaz/public
   (روش جایگزین در راهنما: انتقال محتوای public/ به public_html + اصلاح ۲ مسیر در index.php)
۵) کپی env → .env و ویرایش آن در File Manager (DB credentials + base URL)
۶) مجوز پوشه writable/ روی 755 (معمولاً از ZIP همان است)
۷) بازدید از سایت → ویزارد نصب (FR-00) خودکار اجرا می‌شود:
   سلامت سیستم → اجرای Migrations → Super Admin → White-Label → ارز → تم → قفل دائمی
۸) (اختیاری) Cron از رابط گرافیکی cPanel — فقط زمانی که فاز ۲ کار زمان‌بندی‌شده اضافه کند
```

- **هیچ دستور CLI در سرور تولید اجرا نمی‌شود.** مهاجرت‌ها توسط ویزارد و از داخل وب اجرا می‌شوند (`MigrationRunner`).
- **PHP:** کاربر نسخه PHP را از «MultiPHP Manager» روی ≥ 8.2 تنظیم می‌کند؛ ویزارد نصب، نسخه و اکستنشن‌های لازم (`pdo_mysql`, `mbstring`, `curl`, `openssl`, `dom`, `xml`, `zip`, `fileinfo`, `gd`) را بررسی و در صورت نقص، فهرست فارسی نشان می‌دهد.
- **HTTPS:** از AutoSSL cPanel استفاده شود؛ برنامه `baseURL` را از `.env` می‌خواند.

---

## ۳. ساختار پوشه‌پروژه

```text
crm-gaz/
├── app/
│   ├── Config/                  # App, Database, Routes, Filters, View, Cache ...
│   ├── Controllers/
│   │   ├── Install/             # Wizard (FR-00)
│   │   ├── Auth/                # Login, Logout, Password
│   │   ├── Admin/               # Dashboard, Staff, Products, Customers, Invoices,
│   │   │                        # Reports, Settings, Shipping, Audit
│   │   ├── Ajax/                # Search, Charts, QuickActions (JSON)
│   │   └── Cron.php             # فقط از فاز ۲
│   ├── Models/                  # UserModel, CustomerModel, ProductModel, InvoiceModel, ...
│   ├── Services/                # InvoiceService, StockService, AuditService, PdfService,
│   │                            # RbacService, SettingsService, JalaliService(منطق)، ...
│   ├── Libraries/               # TcpdfFa (TCPDF + ArPHP + Vazirmatn)
│   ├── Helpers/                 # jalali_helper.php, money_helper.php, fa_helper.php, rbac_helper.php
│   ├── Filters/                 # InstalledFilter, AuthFilter, PermissionFilter
│   └── Views/
│       ├── layout/              # قالب RTL: sidebar, header, flash, modal
│       ├── install/  auth/  admin/{dashboard,staff,products,customers,invoices,...}
│       └── partials/            # جدول‌ها، فرم‌ها، pagination فارسی
├── public/                      # ریشه وب (Document Root)
│   ├── index.php  .htaccess
│   ├── assets/css/app.css       # خروجی کامپایل Tailwind
│   ├── assets/js/app.js         # Alpine + منطق اختصاصی
│   ├── assets/js/charts.js      # مپ داده → Chart.js
│   ├── assets/vendor/           # alpine.min.js, chart.umd.js (vendor شده)
│   ├── fonts/vazirmatn/         # woff2/ttf
│   └── img/                     # لوگوی پیش‌فرض/ فاوآیکون
├── writable/                    # cache, logs, session, uploads (لوگو، ...)
├── tests/
│   ├── run.php                  # اجرای‌کننده سبک (بدون PHPUnit)
│   ├── harness/Requester.php    # شبیه‌سازی Request/Response روی CI4
│   ├── unit/                    # Jalali, Money, NationalId, Shaping, InvoiceNumber, ...
│   └── feature/                 # Wizard, RBAC/IDOR, Products, Customers, Invoices, ...
├── dist/                        # خروجی ساخت بسته استقرار (generated)
├── docs/                        # همین پوشه (منبع حقیقت)
└── tools/                       # اسکریپت‌های توسعه: build-css.sh, build-zip.sh, fetch-deps.sh
```

---

## ۴. مدل پایگاه‌داده (ERD متنی — فاز ۱)

> قواعد سراسری: شناسه‌ها `BIGINT UNSIGNED AUTO_INCREMENT`؛ زمان‌ها `DATETIME` ذخیره‌شده در **UTC**؛ تاریخ تولد و تاریخ سررسید `DATE` میلادی (نمایش جلالی در لایه نمایش)؛ مبالغ **`BIGINT` معادل ریال**؛ حذف نرم با `deleted_at` برای `users, customers, products, invoices`؛ رشته‌ها `utf8mb4`.

```text
roles (id, name_en UNIQUE, name_fa)
permissions (id, key UNIQUE, description_fa)
role_permission (role_id, permission_id)                # ماتریس دسترسی

users (id, name, username UNIQUE, phone, password_hash, role_id→roles,
       active TINYINT, last_login_at, deleted_at, created_at, updated_at)

settings (key PK, value TEXT(json), updated_at)          # white-label، ارز، تم، قفل ویزارد

tiers (id, name_fa, color, rule_type, rule_value, discount_percent, sort, active)
                                                        # فاز ۱: فقط یک ردیف پیش‌فرض seed؛ موتور قواعد = فاز ۲

customers (id, type ENUM(individual,company), first_name, last_name,
           company_name, org_national_id, economic_code, registration_no, credit_limit,
           national_id, birthdate DATE, email, phone, phone2, address, city, province,
           postal_code, channel ENUM(in_person,online,b2b), assigned_to→users NULL,
           created_by→users, tier_id→tiers NULL, notes TEXT,
           total_spent BIGINT DEFAULT 0, order_count INT DEFAULT 0,
           last_purchase_at DATETIME NULL,
           deleted_at, created_at, updated_at)

products (id, sku UNIQUE, name, category,
          gaz_type, nut_type, nut_percent, weight_grams, batch_no, expiry_date DATE,
          price_retail, price_online, price_wholesale BIGINT,   # ریال
          low_stock_threshold INT, active, deleted_at, created_at, updated_at)

stock_locations (id, code UNIQUE, name_fa, is_default TINYINT)
                # seed: FACTORY(انبار کارخانه), STORE(فروشگاه حضوری), ONLINE(فروشگاه اینترنتی)

product_stock (id, product_id, location_id, qty INT,
               UNIQUE(product_id, location_id), updated_at)

stock_moves (id, product_id, from_location_id NULL, to_location_id NULL, qty,
             reason ENUM(sale,purchase,transfer,adjust,return,invoice_void),
             ref_type, ref_id, user_id, note, created_at)

shipping_methods (id, name_fa, default_fee BIGINT, active, sort)

invoices (id, number UNIQUE,            # قالب: INV-{jalaliYear}-{seq6}
          customer_id→customers, created_by→users, channel,
          location_id→stock_locations,          # محل کسر موجودی
          subtotal, discount, tax_rate_percent DECIMAL(5,2), tax_amount,
          shipping_method_id NULL, shipping_fee, total BIGINT,
          payment_status ENUM(unpaid,partial,paid), paid_amount BIGINT,
          issue_date DATE, issued_at UTC, notes,
          deleted_at, created_at, updated_at)

invoice_items (id, invoice_id, product_id NULL, name_snapshot, sku_snapshot,
               qty, unit_price, discount, line_total)   # اسنپ‌شات نام/قیمت

invoice_counters (jalali_year PK, last_seq INT)          # شماره‌گذاری ترتیبی با قفل

audit_logs (id, user_id NULL, action, entity_type, entity_id,
            summary_fa, before_json, after_json, ip, user_agent, created_at)
```

**ارتباطات:** `customers.assigned_to → users` (جداکننده ردیفی RBAC)؛ `invoices.customer_id` و `invoices.created_by` **پس از انتقال/حذف فروشنده دست‌نخورده می‌مانند** (حفظ انتساب تاریخی).

**اندیس‌های کلیدی:** `customers(assigned_to, deleted_at)`، `customers(channel)`، `customers(total_spent)`، `invoices(customer_id)`، `invoices(created_by, issued_at)`، `invoices(number)` UNIQUE، `product_stock(product_id, location_id)` UNIQUE، `audit_logs(entity_type, entity_id)`.

**کسر همزمان موجودی (بدون قفل ردیفی پیچیده، قابل حمل روی MySQL و SQLite):**
```sql
UPDATE product_stock SET qty = qty - :qty
WHERE product_id = :pid AND location_id = :lid AND qty >= :qty;
-- تعداد ردیف‌هایتأثیریافته = 0  →  rollback با پیام «موجودی کافی نیست»
```
این الگو روی MySQL با قفل ردیفی داخلی و در تراکنش ایمن است و در تست، با دو اتصال PDO همزمان (SQLite) راستی‌آزمایی می‌شود.

---

## ۵. ماتریس RBAC (فاز ۱)

نقش‌ها: `super_admin`، `sales_manager`، `sales_rep` (تک‌نقش برای هر کاربر در فاز ۱).

| دسترسی | super_admin | sales_manager | sales_rep |
|---|---|---|---|
| تنظیمات سیستم / ویزارد | ✅ (ویزارد فقط با env flag) | ❌ | ❌ |
| مدیریت کارکنان و نقش‌ها | ✅ | مشاهده تیم | ❌ |
| محصولات (مشاهده/ویرایش) | ✅ همه | ✅ همه | 👁 فقط مشاهده |
| موجودی (مشاهده/اعمال) | ✅ | ✅ | 👁 فقط مشاهده |
| مشتریان — مشاهده | همه | تیم خود | **فقط مشتریان خود (ردیفی)** |
| مشتریان — ایجاد/ویرایش | ✅ | ✅ | ✅ ایجاد→انتساب خودکار به خود؛ ویرایش فقط خودی |
| انتقال مشتری | ✅ | ✅ (داخل تیم) | ❌ |
| فاکتور — ایجاد/مشاهده | ✅ همه | تیم | فقط مشتریان خود |
| فاکتور — ویرایش/لغو | ✅ | تیم (تا قبل از پرداخت) | فاکتورهای خود تا قبل از پرداخت؛ حذف فقط super_admin |
| داشبورد و گزارش‌ها | کامل | تیم | شخصی |
| روش‌های ارسال | ✅ | ✅ | ❌ |
| لاگ ممیزی | ✅ | 👁 فقط مشاهده | ❌ |

**قواعد اجرای ردیفی (سطح Backend/DB):**
- هر کوئری لیستی مشتری/فاکتور از طریق `RbacService::scopeCustomers($query, $user)` فیلتر می‌شود؛ **هرگز** فقط در UI مخفی نمی‌شود.
- دسترسی غیرمجاز به شناسه دیگری → **404** (جلوگیری از نشت وجود رکورد/IDOR).
- خروجی‌ها (اکسل/PDF فاز ۲) همان scope را اعمال می‌کنند.

---

## ۶. قراردادها (Conventions)

- **مسیرها:** صفحات در `app/Config/Routes.php` زیر `/admin/*` (نیازمند `AuthFilter + PermissionFilter`)؛ endpoint های JSON زیر `/ajax/*`؛ ویزارد `/install/*` (فقط تا زمان قفل).
- **پاسخ JSON:** `{ "status": "ok"|"error", "data": ..., "message": "پیام فارسی" }` + کدهای HTTP: 400/401/403/404/422/429/500.
- **CSRF:** فیلتر CI4 برای همه فرم‌ها؛ درخواست‌های AJAX هدر `X-Requested-With` و توکن CSRF.
- **تاریخ/ساعت:** ذخیره UTC (تبدیل در نمایش با `Jalali` + `date_default_timezone_set('UTC')`)؛ ورودی‌های کاربر جلالی هستند و در لایه داده به میلادی تبدیل می‌شوند.
- **پول:** ذخیره همیشه در **ریال (`BIGINT`)**؛ نمایش/ورودی با تنظیم `currency` (toman ⇒ ÷10) و جداکننده هزارگان فارسی فقط از طریق `money_in()/money_out()/fa_money()` — استفاده مستقیم از `number_format` ممنوع.
- **حذف نرم:** فقط از `deleted_at`؛ فرم‌های «حذف» در واقع غیرفعال/پاک‌سازی نرم هستند.
- **پیام‌ها:** همه خطاهای کاربرپسند فارسی؛ لاگ‌های فنی انگلیسی.
- **کامنت‌ها، نام متغیرها، کامیت‌های git:** انگلیسی.

---

## ۷. لوله PDF فارسی RTL

```text
قالب HTML (CI View، فونت Vazirmatn، تاریخ جلالی، مبالغ فارسی)
   → ArPHP: شکل‌دهی حروف (Joining) + BiDi
   → TCPDF (SetRTL، حاشیه A4 یا عرض 80mm حرارتی)
   → هدر/فوتر/لوگو از White-Label تنظیمات
   → خروجی: دانلود PDF یا نمایش در مرورگر (Print)
```

- فونت TTF وزیرمتن یک‌بار در محیط توسعه با ابزار TCPDF به فرمت فونت آن تبدیل و در مخزن تحویل داده می‌شود (نیازی به اجرا روی سرور نیست).
- قالب‌ها: **A4 رسمی** (فاکتور سازمانی/عمده) و **فیش حرارتی 80mm** (فروش حضوری).
- تست: واحد روی خروجی شکل‌دهی ArPHP (کدپوینت‌های فرم میانی/پیوسته) + ساختاری (`%PDF`، تعداد صفحه، اندازه) + چک‌لیست بصری دستی کاربر در دروازه فاز ۱.

---

## ۸. امنیت (سیاست‌های سراسری)

- رمزها: `password_hash()` (argon2id در صورت در دسترس بودن، وگرنه bcrypt).
- محدودسازی نرخ ورود: Throttler داخلی CI4 (تلاش ناموفق → قفل موقت با پیام فارسی).
- جلوگیری از SQLi: فقط Query Builder/PreparedStatement CI4.
- XSS: خروجی‌گیری `esc()` در تمام ویوها + CSP پایه در `.htaccess`.
- قفل ویزارد: تنظیم `installed_at` در `settings` + فیلتر `InstalledFilter`؛ بازنشانی **فقط** با `WIZARD_RESET=1` در `.env` (معادل دسترسی ترمینال/مالک سرور).
- لاگ ممیزی (ENH-05): ثبت انتقال مشتری، حذف/غیرفعال‌سازی کارمند، ایجاد/ویرایش/لغو فاکتور، تغییر قیمت، تغییرات تنظیمات — هر کدام با `before/after`.
- آپلود فایل (لوگو در فاز ۱): فقط تصویر، بررسی MIME واقعی، نام‌گذاری تصادفی، ذخیره در `writable/uploads` خارج از ریشه وب.

---

## ۹. تست و کیفیت

| سطح | ابزار | پوشش |
|---|---|---|
| Unit | `tests/run.php` + `tests/unit/*` | Jalali، Money، کد ملی (چک‌سام)، شماره‌گذاری فاکتور، محاسبات مالیات/تخفیف، شکل‌دهی ArPHP، scope های RBAC |
| Feature/Integration | `tests/harness/Requester.php` (شبیه‌سازی HTTP روی CI4 + SQLite) | کل گردش‌کار: ویزارد، لاگین، CRUD ها، فاکتور + کسر موجودی (دو اتصال همزمان)، IDOR (پاسخ 404)، قفل ویزارد |
| E2E دستی | چک‌لیست دروازه فاز | RTL، تاریخ جلالی، ۵ تم × ۲ حالت، چاپ A4/حرارتی، ریسپانسیو |
| رگرسیون | `tests/run.php` (همه تست‌ها) | قبل از هر `DONE` |

**محدودیت صادقانه محیط توسعه:** بدون مرورگر و بدون سرور MySQL در sandbox ⇒ تست بصری و راستی‌آزمایی نهایی MySQL در دروازه توسط کاربر (یا محیط cPanel) انجام می‌شود؛ کد دیتابیس در دو رانر MySQL/SQLite نگه داشته می‌شود و کسر همزمان با دو اتصال واقعی PDO تست می‌شود.

---

## ۱۰. عملکرد برای ~۱۰۰ کاربر همزمان

- معماری مونولیت PHP-FPM + MySQL روی هاست اشتراکی برای این مقیاس کافی است؛ Bottle اضافه نیست.
- صفحه‌بندی در همه لیست‌ها (پیش‌فرض ۲۵)، جلوگیری از N+1 (eager loading)، ایندکس‌های بخش ۴.
- `total_spent/order_count/last_purchase_at` در `customers` نرمال‌شده و داخل تراکنش فاکتور به‌روز می‌شوند (سرعت فیلترها و داشبورد).
- کش فایلی CI4 برای تنظیمات و منو (بارگذاری مجدد در صورت تغییر `settings`).
