# معماری سیستم — CRM چندکاناله کارخانه تولید گز (`crm-gaz`)

این سند مرجع واحد فنی (Single Source of Truth) برای معماری، ساختار پوشه‌ها، مدل داده، ماتریس دسترسی (RBAC)، قراردادهای مسیر/API، امنیت و نحوه استقرار روی هاست **cPanel بدون ترمینال** است.

---

## 1. نمای کلی و اصول معماری

سیستم `crm-gaz` یک برنامه وب وایت‌لیبل، ۱۰۰٪ فارسی (`fa-IR`) و RTL برای مدیریت فروش و مشتریان یک کارخانه تولید گز (تک‌شعبه) در سه کانال **حضوری (`in_person`)**، **اینترنتی (`online` — ثبت دستی)** و **سازمانی/عمده (`b2b`)** است.

### اصول کلیدی طراحی
1. **سازگاری کامل با cPanel بدون ترمینال (SSH):**
   - بدون نیاز به Node.js، Python، Docker، Redis، Supervisor، Composer یا `mysqldump` در سرور میزبان.
   - نصب با آپلود یک بسته ZIP، استخراج در `public_html` (یا ساب‌دامین/زیرپوشه) و اجرای **ویزارد نصب تحت وب**.
   - سازگار با هر دو حالت **دامنه/ساب‌دامین مستقل** (`https://crm.example.com`) و **زیرپوشه** (`https://example.com/crm`) از طریق تشخیص خودکار `BASE_PATH`.
2. **استقلال کامل از CDN و اینترنت بین‌الملل (ایران‌سازگار):**
   - تمام دارایی‌های استاتیک (CSS کامپایل‌شده، Alpine.js، Chart.js در فاز ۲، فونت `Vazirmatn` و آیکون‌های SVG) به‌صورت محلی در `assets/` بسته‌بندی می‌شوند.
   - در فاز ۲، ارتباط اصلی اطلاع‌رسانی با **بات بله** (`https://tapi.bale.ai`) است و بات تلگرام با اتصال مستقیم + قابلیت اختیاری `custom_base_url` (بدون پیچیدگی پروکسی) پیاده‌سازی می‌شود.
3. **امنیت در لایه بک‌اند و دیتابیس (Zero Frontend Trust):**
   - ایزولاسیون ردیفی فروشندگان (Row-Level Isolation) در لایه `Repository` و `Policy` اعمال می‌شود؛ دسترسی مستقیم (IDOR) با `403` یا `404` مسدود می‌گردد.
   - تمام کوئری‌ها با `PDO` Prepared Statements (`ATTR_EMULATE_PREPARES => false`) اجرا می‌شوند.
   - کلیدهای حساس (توکن بات‌ها و کلیدهای آینده) با **AES-256-GCM** و کلید `APP_KEY` در دیتابیس رمزنگاری می‌شوند.
4. **آمادگی برای ۱۰۰ کاربر همزمان روی هاست اشتراکی:**
   - معماری سبک PHP بدون سربار بوت‌استرپ هزاران فایل فریم‌ورکی.
   - آزادسازی فوری قفل نشست (`session_write_close()`) در درخواست‌های سنگین یا فقط‌خواندنی (تولید PDF، خروجی اکسل، جستجو، گزارش‌ها، سرو فایل و Cron).
   - تراکنش‌های اتمیک `InnoDB` با قفل سطح ردیف (`SELECT ... FOR UPDATE`) برای کسر/برگشت موجودی و شماره‌گذاری ترتیبی فاکتور.
5. **ذخیره‌سازی استاندارد زمان:**
   - تمامی `TIMESTAMP` / `DATETIME`ها به صورت **UTC** (`YYYY-MM-DD HH:MM:SS`) در دیتابیس ذخیره می‌شوند و تنها در لایه نمایش به **تقویم جلالی (شمسی)** با منطقه زمانی `Asia/Tehran` تبدیل می‌گردند.
   - تاریخ‌های تقویمی بدون ساعت (مثل `birth_date`، `expiry_date`، `due_date`) نیز به‌صورت `DATE` میلادی استاندارد ذخیره شده و در ورودی/خروجی به شمسی تبدیل می‌شوند.
6. **حذف نرم (Soft Delete):**
   - موجودیت‌های حساس (`users`, `customers`, `products`, `invoices`, `shipping_methods`, و در فاز ۲: `organizations`, `checks`, `installments`, `announcements`) دارای ستون `deleted_at DATETIME NULL` هستند و به‌صورت فیزیکی حذف نمی‌شوند.

---

## 2. استک فنی مصوب (Tech Stack)

| لایه | فناوری | توضیح فنی |
| :--- | :--- | :--- |
| **Backend** | **PHP 8.1+ (8.1–8.4)** | معماری ماژولار سبک MVC/Layered با PSR-4 Autoloader اختصاصی (بدون نیاز به Composer روی سرور) |
| **Database** | **MySQL 5.7/8.0+ / MariaDB 10.4+** | موتور `InnoDB`، کاراکترست `utf8mb4`، Collation `utf8mb4_unicode_ci`، درایور `PDO` |
| **Frontend Templates** | **PHP Views (SSR)** | رندر سمت سرور با Escape اجباری توسط هلپر `e()` |
| **CSS & UI** | **Tailwind CSS** (Pre-compiled) + CSS Variables | کامپایل‌شده در زمان توسعه به `assets/css/app.css`؛ ۵ پالت رنگی × ۲ حالت روشن/تیره (۱۰ ترکیب) |
| **Interactivity** | **Alpine.js** (Local bundle) | تعاملات سبک (منوها، مودال‌ها، ردیف‌های فاکتور، تغییر تم، جستجو) بدون SPA سنگین |
| **Charts (Phase 2)** | **Chart.js** (Local bundle) | نمودارهای تحلیلی و داشبورد در فاز ۲ |
| **Font** | **Vazirmatn** (Local) | نسخه `woff2` برای وب و `ttf` برای تعبیه در PDF |
| **RTL Persian PDF** | **mPDF** (Pure PHP) + **`@media print`** | `mPDF` برای تولید فایل `.pdf` دانلودی با شکل‌دهی بومی فارسی/RTL؛ `@media print` برای چاپ سریع A4 و فیش حرارتی `80mm`/`58mm` |
| **Excel (Phase 2)** | **SimpleXLSX / SimpleXLSXGen** (+ CSV UTF-8 BOM) | کتابخانه‌های سبک و تک‌فایل MIT بدون وابستگی سنگین برای ورود/خروج `.xlsx` |
| **Async Queue** | **MySQL `jobs` table** | پردازش از طریق cPanel Cron Job (`cron/worker.php` یا URL با توکن) + اجرای سبک پس از پاسخ (`fastcgi_finish_request()`) + دکمه Retry در پنل ادمین |
| **Testing (Dev)** | **PHPUnit** (یا Test Runner استاندارد سازگار) + HTTP/E2E tests | تست روی MySQL و/یا درایور SQLite ایزوله (صرفاً در `tests/` با مترجم اسکیما) برای بررسی Unit/Integration/RBAC/IDOR |

### افزونه‌های PHP مورد نیاز روی cPanel (بررسی در مرحله ۱ ویزارد نصب)
- **الزامی:** `pdo`, `pdo_mysql`, `mbstring`, `json`, `openssl`, `ctype`, `session`, `fileinfo`
- **الزامی برای PDF/اکسل و تصاویر:** `gd`, `xml`, `zlib`, `zip` (برای `.xlsx` در فاز ۲)
- **توصیه‌شده:** `curl` (برای بات بله/تلگرام در فاز ۲)، `intl`

---

## 3. ساختار پوشه‌ها (Directory Structure)

طراحی با **Front Controller در ریشه** انجام شده تا روی `public_html`، ساب‌دامین و زیرپوشه در cPanel بدون نیاز به تغییر `DocumentRoot` اجرا شود. تمام پوشه‌های حساس با `.htaccess` (و فایل `index.php` خالی/مسدودکننده) محافظت می‌شوند.

```text
crm-gaz/
├── index.php                      # Front controller (tiny bootstrap forwarding to app/bootstrap.php)
├── .htaccess                      # URL rewrite + deny direct access to sensitive dirs & dotfiles
├── .env.example                   # Optional env template (Docker / advanced hosts)
├── assets/                        # Public static files (100% local, zero CDN)
│   ├── css/
│   │   ├── app.css                # Compiled Tailwind + 5-palette theme CSS variables
│   │   └── print.css              # Dedicated @media print styles (A4 & 80mm/58mm thermal)
│   ├── js/
│   │   ├── alpine.min.js          # Local Alpine.js bundle
│   │   ├── app.js                 # Theme switcher, Jalali helpers, invoice row calc, shortcuts
│   │   └── chart.min.js           # (Phase 2) Local Chart.js bundle
│   └── fonts/
│       └── vazirmatn/             # Vazirmatn woff2 (UI) + ttf (mPDF)
├── app/
│   ├── bootstrap.php              # Autoloader, error handler, config load, container wiring
│   ├── routes.php                 # Central HTTP route definitions & middleware mapping
│   ├── Core/
│   │   ├── Autoloader.php         # Lightweight PSR-4 loader (App\ -> app/)
│   │   ├── App.php                # Simple service container / runtime kernel
│   │   ├── Config.php             # Reads storage/config/app.php & optional .env
│   │   ├── Request.php            # Method, path (BASE_PATH-aware), query, body, files, IP, AJAX check
│   │   ├── Response.php           # HTML, JSON, Redirect, File download, PDF stream, error responses
│   │   ├── Router.php             # Route matching with {param}, named routes, middleware pipeline
│   │   ├── Session.php            # Secure session wrapper + flash messages + release()
│   │   ├── Csrf.php               # Per-session CSRF token generation & constant-time verification
│   │   ├── Crypto.php             # AES-256-GCM encrypt/decrypt using APP_KEY
│   │   ├── Validator.php          # Declarative validator + Iranian rules (national_id, mobile, postal)
│   │   ├── RateLimiter.php        # File/DB-backed sliding window rate limiter
│   │   ├── Logger.php             # Daily rotating structured log writer (storage/logs/)
│   │   ├── View.php               # Template renderer + layouts + e() HTML escape helper
│   │   ├── Database.php           # PDO wrapper, transaction(), lockForUpdate(), driver dialect helper
│   │   ├── Migrator.php           # Tracks & applies SQL migrations in schema_migrations
│   │   ├── Jalali.php             # UTC <-> Jalali conversion, parsing, leap years, Persian duration
│   │   ├── Digits.php             # Persian/Arabic <-> Latin digit conversion & phone normalization
│   │   ├── Money.php              # Toman/Rial formatting & thousand separators
│   │   ├── Upload.php             # Strict MIME/extension/size/magic-bytes upload handler
│   │   └── Exceptions/            # HttpException, ValidationException, AuthorizationException, ...
│   ├── Middleware/
│   │   ├── InstallGuardMiddleware.php   # Forces /install if not installed; blocks /install after lock
│   │   ├── AuthMiddleware.php           # Requires active authenticated user
│   │   ├── GuestMiddleware.php          # Redirects logged-in users away from /login
│   │   ├── CsrfMiddleware.php           # Validates CSRF on POST/PUT/PATCH/DELETE
│   │   ├── PermissionMiddleware.php     # Checks granular permission via AuthorizationService
│   │   ├── SecurityHeadersMiddleware.php# X-Frame-Options, X-Content-Type-Options, Referrer-Policy, CSP
│   │   └── RateLimitMiddleware.php      # Protects login, install, cron endpoints
│   ├── Policies/
│   │   ├── AuthorizationService.php     # Role & permission checks + centralized scope helpers
│   │   ├── CustomerPolicy.php           # Row-level ownership check for customers & notes
│   │   ├── InvoicePolicy.php            # Row-level ownership check for invoices & printing/PDF
│   │   └── StaffPolicy.php              # Hierarchy rules (sales_manager cannot touch super_admin)
│   ├── Repositories/                    # Pure PDO SQL access; enforces soft-delete & RBAC scoping
│   │   ├── UserRepository.php
│   │   ├── RoleRepository.php
│   │   ├── SettingRepository.php
│   │   ├── AuditLogRepository.php
│   │   ├── ShippingMethodRepository.php
│   │   ├── ProductRepository.php
│   │   ├── InventoryMovementRepository.php
│   │   ├── CustomerRepository.php
│   │   ├── CustomerNoteRepository.php
│   │   ├── InvoiceRepository.php
│   │   ├── InvoiceSequenceRepository.php
│   │   └── DashboardRepository.php
│   ├── Services/                        # Business logic & atomic transactions
│   │   ├── InstallService.php
│   │   ├── AuthService.php
│   │   ├── AuditLogger.php
│   │   ├── SettingService.php
│   │   ├── StaffService.php             # CRUD, single/bulk transfer, safe deletion & reassignment
│   │   ├── ProductService.php
│   │   ├── InventoryService.php         # Atomic deduct/restore/adjust with FOR UPDATE lock
│   │   ├── CustomerService.php          # CRUD + privacy-safe duplicate check
│   │   ├── CustomerProfileService.php   # 360° profile aggregation (LTV, duration, history)
│   │   ├── InvoiceService.php           # Proforma/Invoice/Finalize/Cancel + B2B manual tax rules
│   │   ├── InvoicePdfService.php        # mPDF RTL Persian rendering (A4 & thermal)
│   │   └── SearchService.php            # RBAC-scoped quick search
│   ├── Controllers/                     # Thin HTTP handlers (validate -> service -> response)
│   │   ├── InstallController.php
│   │   ├── AuthController.php
│   │   ├── MediaController.php          # Serves branding files (public whitelist) & protected uploads
│   │   ├── DashboardController.php
│   │   ├── SearchController.php
│   │   ├── StaffController.php
│   │   ├── ProductController.php
│   │   ├── ShippingMethodController.php
│   │   ├── CustomerController.php
│   │   ├── InvoiceController.php
│   │   ├── SettingsController.php
│   │   └── ProfileController.php        # User password & theme preference
│   └── Views/                           # Persian RTL templates
│       ├── layouts/                     # app.php, auth.php, install.php, print.php
│       ├── partials/                    # sidebar.php, topbar.php, flash.php, pagination.php, icons.php
│       ├── install/
│       ├── auth/
│       ├── dashboard/
│       ├── staff/
│       ├── products/
│       ├── shipping/
│       ├── customers/
│       ├── invoices/
│       ├── settings/
│       └── errors/                      # 403.php, 404.php, 500.php
├── database/
│   ├── migrations/                      # Canonical MySQL InnoDB SQL files (0001_..., 0002_...)
│   └── seeds/                           # Default roles, permissions, shipping methods
├── cli/
│   └── reset-install.php                # CLI-only wizard unlock tool (requires ALLOW_INSTALL_RESET)
├── cron/
│   └── worker.php                       # CLI/Cron queue processor (Phase 2 active)
├── storage/                             # Writable dir; blocked via .htaccess
│   ├── .htaccess                        # Require all denied / Deny from all
│   ├── config/                          # app.php, installed.lock (created by wizard; gitignored)
│   ├── uploads/
│   │   ├── branding/                    # logos, favicon
│   │   └── private/                     # check images (Phase 2), served via RBAC controller only
│   ├── cache/
│   │   ├── mpdf/                        # mPDF temp dir
│   │   └── ratelimit/                   # File-based rate limiter counters
│   ├── backups/                         # (Phase 2) Pure-PHP SQL backups
│   └── logs/                            # Daily logs
├── vendor/                              # Minimal pre-bundled PHP libs (mPDF in P1-T12; SimpleXLSX in P2)
├── resources/                           # Dev-only frontend sources (not needed on cPanel runtime)
│   └── css/input.css                    # Tailwind source
├── tests/                               # Dev-only automated tests (not needed on cPanel runtime)
│   ├── bootstrap.php
│   ├── TestCase.php
│   ├── SqliteSchemaTranslator.php       # Translates canonical MySQL DDL for isolated SQLite test runs
│   ├── Unit/
│   ├── Integration/
│   └── Security/
├── docs/                                # Single Source of Truth documentation
└── package.json                         # Dev-only Tailwind CSS build script
```

---

## 4. طراحی دیتابیس و ERD

تمامی جداول با `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci` ساخته می‌شوند.
**مبالغ مالی** به‌صورت `BIGINT` (عدد صحیح، بدون خطای ممیز شناور؛ واحد پایه مطابق ارز سیستم یا همیشه ذخیره به **ریال/واحد پایه** — جهت شفافیت مطلق در ایران و جلوگیری از ابهام تبدیل هنگام تغییر ارز در ویزارد، **مبالغ به واحد پایه تنظیم‌شده سیستم ذخیره می‌شوند** و یک کلید `currency_code` در `settings` و روی هر `invoice` ثبت می‌گردد تا فاکتورهای قدیمی هرگز پس از تغییر تنظیمات ارز تغییر عدد ندهند).

### 4.1 نمودار روابط (ERD — فاز ۱)

```text
roles ──< role_permissions >── permissions
  │
  └──< users ──< audit_logs
         │  ├──< customers (assigned_to) ──< customer_notes
         │  │       │
         │  │       └──< invoices (customer_id, salesperson_id, created_by)
         │  │               │  ├──< invoice_items >── products
         │  │               │  └──> shipping_methods
         │  │               └──< inventory_movements >── products
         │  └──< inventory_movements (created_by)
         └── (self-referencing deleted_by / reassigned_to in audit)

settings (key-value)
invoice_sequences (doc_type, jalali_year, last_number)
jobs (async queue foundation)
schema_migrations (version, applied_at)
```

### 4.2 جداول فاز ۱ (MVP)

| جدول | ستون‌های کلیدی | ایندکس‌ها و قیود مهم |
| :--- | :--- | :--- |
| `schema_migrations` | `version VARCHAR(100) PK`, `applied_at DATETIME` | پیگیری مایگریشن‌های اجراشده |
| `settings` | `setting_key VARCHAR(100) PK`, `setting_value MEDIUMTEXT NULL`, `is_encrypted TINYINT(1) DEFAULT 0`, `updated_at DATETIME` | برندینگ، ارز، تم پیش‌فرض، تنظیمات فاکتور، وضعیت نصب |
| `roles` | `id INT PK AI`, `slug VARCHAR(50) UNIQUE`, `name_fa VARCHAR(100)`, `hierarchy_level INT`, `is_system TINYINT(1)` | `super_admin` (100), `sales_manager` (50), `sales_rep` (10) |
| `permissions` | `id INT PK AI`, `slug VARCHAR(100) UNIQUE`, `name_fa VARCHAR(150)`, `module VARCHAR(50)` | مجوزهای ریزدانه (`customers.view_all`, `customers.view_own`, ...) |
| `role_permissions` | `role_id INT`, `permission_id INT` | `PK (role_id, permission_id)` + FK Cascade |
| `users` | `id BIGINT UNSIGNED PK AI`, `role_id INT FK`, `full_name VARCHAR(150)`, `username VARCHAR(80)`, `email VARCHAR(150) NULL`, `phone VARCHAR(20) NULL`, `password_hash VARCHAR(255)`, `is_active TINYINT(1) DEFAULT 1`, `theme_mode ENUM('system','light','dark') DEFAULT 'system'`, `theme_palette VARCHAR(40) NULL`, `last_login_at DATETIME NULL`, `created_at DATETIME`, `updated_at DATETIME`, `deleted_at DATETIME NULL` | Unique active username/email via generated column or service + index `idx_users_username (username, deleted_at)`, `idx_users_role (role_id)` |
| `audit_logs` | `id BIGINT UNSIGNED PK AI`, `actor_user_id BIGINT UNSIGNED NULL`, `actor_name_snapshot VARCHAR(150) NULL`, `action VARCHAR(80)`, `entity_type VARCHAR(60)`, `entity_id BIGINT UNSIGNED NULL`, `old_values JSON/LONGTEXT NULL`, `new_values JSON/LONGTEXT NULL`, `ip_address VARCHAR(45) NULL`, `user_agent VARCHAR(255) NULL`, `created_at DATETIME` | Append-only (بدون `UPDATE`/`DELETE` در اپلیکیشن). Index `idx_audit_entity (entity_type, entity_id)`, `idx_audit_actor (actor_user_id, created_at)` |
| `shipping_methods` | `id BIGINT UNSIGNED PK AI`, `name VARCHAR(120)`, `code VARCHAR(50) NULL`, `default_fee BIGINT DEFAULT 0`, `is_active TINYINT(1) DEFAULT 1`, `sort_order INT DEFAULT 0`, `created_at DATETIME`, `updated_at DATETIME`, `deleted_at DATETIME NULL` | Index `idx_shipping_active (is_active, sort_order)` |
| `products` | `id BIGINT UNSIGNED PK AI`, `sku VARCHAR(64)`, `name VARCHAR(200)`, `description TEXT NULL`, `unit VARCHAR(40) DEFAULT 'بسته'`, `price_retail BIGINT DEFAULT 0`, `price_online BIGINT DEFAULT 0`, `price_wholesale BIGINT DEFAULT 0`, `stock_qty INT DEFAULT 0`, `low_stock_threshold INT DEFAULT 10`, `gaz_type VARCHAR(50) NULL`, `nut_type VARCHAR(50) NULL`, `nut_percentage TINYINT UNSIGNED NULL`, `weight_grams INT UNSIGNED NULL`, `packaging_type VARCHAR(60) NULL`, `is_active TINYINT(1) DEFAULT 1`, `created_at DATETIME`, `updated_at DATETIME`, `deleted_at DATETIME NULL` | `CHECK (stock_qty >= 0)` (در MySQL 8+ و همزمان اعمال در لایه کد با قفل ردیف). Index `idx_products_sku (sku, deleted_at)`, `idx_products_active (is_active, deleted_at)` |
| `inventory_movements` | `id BIGINT UNSIGNED PK AI`, `product_id BIGINT UNSIGNED FK`, `change_qty INT`, `qty_before INT`, `qty_after INT`, `reason ENUM('initial','restock','invoice_deduct','invoice_cancel','damage','adjustment','import')`, `reference_type VARCHAR(50) NULL`, `reference_id BIGINT UNSIGNED NULL`, `note VARCHAR(255) NULL`, `created_by BIGINT UNSIGNED NULL`, `created_at DATETIME` | Index `idx_inv_mov_product (product_id, created_at)` |
| `customers` | `id BIGINT UNSIGNED PK AI`, `customer_type ENUM('individual','organization') DEFAULT 'individual'`, `full_name VARCHAR(150)`, `company_name VARCHAR(200) NULL`, `channel ENUM('in_person','online','b2b')`, `phone VARCHAR(20)`, `phone_normalized VARCHAR(15)`, `secondary_phone VARCHAR(20) NULL`, `national_id VARCHAR(20) NULL`, `email VARCHAR(150) NULL`, `birth_date DATE NULL`, `province VARCHAR(80) NULL`, `city VARCHAR(80) NULL`, `address TEXT NULL`, `postal_code VARCHAR(15) NULL`, `default_shipping_method_id BIGINT UNSIGNED NULL FK`, `assigned_to BIGINT UNSIGNED NOT NULL FK (users.id)`, `created_by BIGINT UNSIGNED NULL FK (users.id)`, `notes_summary TEXT NULL`, `created_at DATETIME`, `updated_at DATETIME`, `deleted_at DATETIME NULL` | Index `idx_cust_assigned (assigned_to, deleted_at)`, `idx_cust_phone_norm (phone_normalized, deleted_at)`, `idx_cust_national_id (national_id, deleted_at)`, `idx_cust_channel (channel, deleted_at)` |
| `customer_notes` | `id BIGINT UNSIGNED PK AI`, `customer_id BIGINT UNSIGNED FK`, `author_user_id BIGINT UNSIGNED NULL FK`, `author_name_snapshot VARCHAR(150)`, `body TEXT`, `created_at DATETIME`, `updated_at DATETIME`, `deleted_at DATETIME NULL` | Index `idx_cnote_cust (customer_id, created_at)` |
| `invoice_sequences` | `doc_type ENUM('invoice','proforma')`, `jalali_year SMALLINT`, `last_number INT UNSIGNED DEFAULT 0` | `PK (doc_type, jalali_year)` — قفل با `FOR UPDATE` برای جلوگیری از شماره تکراری |
| `invoices` | `id BIGINT UNSIGNED PK AI`, `invoice_number VARCHAR(40) UNIQUE`, `doc_type ENUM('proforma','invoice')`, `status ENUM('draft','finalized','cancelled')`, `payment_status ENUM('unpaid','partial','paid') DEFAULT 'unpaid'`, `paid_amount BIGINT DEFAULT 0`, `customer_id BIGINT UNSIGNED NOT NULL FK`, `customer_name_snapshot VARCHAR(200)`, `customer_type_snapshot ENUM('individual','organization')`, `customer_phone_snapshot VARCHAR(20)`, `salesperson_id BIGINT UNSIGNED NOT NULL FK`, `salesperson_name_snapshot VARCHAR(150)`, `created_by BIGINT UNSIGNED NULL FK`, `channel ENUM('in_person','online','b2b')`, `currency_code VARCHAR(10) DEFAULT 'IRT'`, `subtotal BIGINT DEFAULT 0`, `discount_amount BIGINT DEFAULT 0`, `tax_percent DECIMAL(5,2) DEFAULT 0.00`, `tax_amount BIGINT DEFAULT 0`, `shipping_method_id BIGINT UNSIGNED NULL FK`, `shipping_method_name_snapshot VARCHAR(120) NULL`, `shipping_fee BIGINT DEFAULT 0`, `tracking_code VARCHAR(100) NULL`, `delivery_status ENUM('pending','preparing','shipped','delivered','returned') DEFAULT 'pending'`, `grand_total BIGINT DEFAULT 0`, `notes TEXT NULL`, `issued_at DATETIME`, `finalized_at DATETIME NULL`, `cancelled_at DATETIME NULL`, `cancel_reason VARCHAR(255) NULL`, `created_at DATETIME`, `updated_at DATETIME`, `deleted_at DATETIME NULL` | Index `idx_inv_customer (customer_id, deleted_at)`, `idx_inv_salesperson (salesperson_id, status, issued_at)`, `idx_inv_status (doc_type, status, deleted_at)`, `idx_inv_issued (issued_at)` |
| `invoice_items` | `id BIGINT UNSIGNED PK AI`, `invoice_id BIGINT UNSIGNED FK Cascade`, `product_id BIGINT UNSIGNED NULL FK`, `product_sku_snapshot VARCHAR(64)`, `product_name_snapshot VARCHAR(200)`, `product_unit_snapshot VARCHAR(40)`, `quantity INT UNSIGNED`, `unit_price BIGINT`, `discount_amount BIGINT DEFAULT 0`, `line_total BIGINT`, `sort_order INT DEFAULT 0` | Index `idx_inv_item_invoice (invoice_id)`, `idx_inv_item_product (product_id)` |
| `jobs` | `id BIGINT UNSIGNED PK AI`, `queue VARCHAR(50) DEFAULT 'default'`, `job_type VARCHAR(100)`, `payload LONGTEXT`, `status ENUM('pending','processing','completed','failed') DEFAULT 'pending'`, `attempts TINYINT UNSIGNED DEFAULT 0`, `max_attempts TINYINT UNSIGNED DEFAULT 5`, `available_at DATETIME`, `started_at DATETIME NULL`, `completed_at DATETIME NULL`, `last_error TEXT NULL`, `created_at DATETIME` | زیرساخت صف غیرهمزمان برای بات بله/تلگرام در فاز ۲. Index `idx_jobs_poll (status, queue, available_at)` |

> **نکته سازگاری MySQL 5.7:** به‌دلیل محدودیت‌های `JSON` و `CHECK` در برخی نسخه‌های قدیمی MySQL/MariaDB cPanel، ستون‌های `old_values`/`new_values` به‌صورت `LONGTEXT` (دارای JSON معتبر) و شرط عدم منفی‌شدن موجودی هم به‌صورت اتمیک در لایه کد (`InventoryService` با `FOR UPDATE`) و هم `UPDATE products SET stock_qty = stock_qty - ? WHERE id = ? AND stock_qty >= ?` تضمین می‌شود.

### 4.3 جداول برنامه‌ریزی‌شده برای فاز ۲ (مرجع جهت عدم تداخل)
- `organizations` (پروفایل تکمیلی سازمانی: شناسه ملی، کد اقتصادی، شماره ثبت، سقف اعتبار، رابطین مجاز) — `FR-13`
- `product_batches` (شماره بچ/لات و تاریخ انقضا) — `ENH-01`
- `loyalty_tiers` (سطوح وفاداری، قوانین و درصد تخفیف) — `FR-06`
- `installment_plans`, `installments` (اقساط) و `checks` (چک‌های صیادی و تصویر) — `FR-14`
- `announcements`, `announcement_reads` (اعلانات مدیریت و رسید خوانده‌شدن) — `FR-19`
- `customer_tags`, `customer_tag_pivot` (برچسب‌های فصلی) — `ENH-04`
- `customer_followups`, `reminders` (پیگیری‌ها و یادآورها) — `ENH-04`, `ENH-08`
- `bot_channels` / تنظیمات رمزنگاری‌شده بله و تلگرام — `FR-17`

---

## 5. ماتریس دسترسی (RBAC Matrix)

| عملیات / مجوز (`permission.slug`) | `super_admin` (مدیرکل) | `sales_manager` (مدیر فروش) | `sales_rep` (کارشناس فروش) |
| :--- | :---: | :---: | :---: |
| `dashboard.view_all` (آمار کل کارخانه) | ✅ | ✅ | ❌ |
| `dashboard.view_own` (آمار شخصی) | ✅ | ✅ | ✅ |
| `customers.view_all` | ✅ | ✅ | ❌ |
| `customers.view_own` | ✅ | ✅ | ✅ (فقط `assigned_to = me`) |
| `customers.create` | ✅ | ✅ | ✅ (خودکار `assigned_to = me`) |
| `customers.edit_all` | ✅ | ✅ | ❌ |
| `customers.edit_own` | ✅ | ✅ | ✅ (فقط مشتریان خودش) |
| `customers.delete` | ✅ | ✅ | ❌ |
| `customers.transfer` | ✅ | ✅ | ❌ |
| `customers.export` (فاز ۲) | ✅ (همه) | ✅ (همه) | ⚠️ (طبق تنظیم، فقط مشتریان خودش) |
| `invoices.view_all` | ✅ | ✅ | ❌ |
| `invoices.view_own` | ✅ | ✅ | ✅ (فقط `salesperson_id = me`) |
| `invoices.create` | ✅ | ✅ | ✅ (فقط برای مشتریان خودش) |
| `invoices.edit_all` / `cancel_all` | ✅ | ✅ | ❌ |
| `invoices.edit_own` (فقط پیش‌فاکتور/وضعیت) | ✅ | ✅ | ✅ (پیش‌فاکتورهای خودش) |
| `invoices.cancel_own` | ✅ | ✅ | ❌ (ابطال فقط مدیر) |
| `products.view` | ✅ | ✅ | ✅ |
| `products.manage` (CRUD + تغییر قیمت/موجودی) | ✅ | ✅ | ❌ |
| `shipping.manage` | ✅ | ✅ | ❌ |
| `staff.view` | ✅ | ✅ | ❌ |
| `staff.manage` (ایجاد/ویرایش/غیرفعالسازی) | ✅ | ⚠️ (فقط نقش پایین‌تر) | ❌ |
| `staff.delete` (با انتقال اجباری مشتری) | ✅ | ❌ | ❌ |
| `settings.manage` (برندینگ/ارز/فاکتور/تم پیش‌فرض) | ✅ | ❌ | ❌ |
| `audit.view` (مشاهده لاگ ممیزی) | ✅ | ✅ (محدود به فروش) | ❌ |
| `announcements.manage` (فاز ۲) | ✅ | ✅ | ❌ |
| `backups.manage` (فاز ۲) | ✅ | ❌ | ❌ |
| `bots.manage` (فاز ۲) | ✅ | ❌ | ❌ |

### قاعده ضد-IDOR و انتقال کارمند
- در تمام کوئری‌های `CustomerRepository` و `InvoiceRepository` پارامتر `$scope = $authz->customerScope($user)` الزامی است (`null` برای مدیران، یا `['assigned_to' => $user['id']]` برای فروشنده).
- هنگام تلاش فروشنده A برای دسترسی به مشتری/فاکتور فروشنده B از طریق دستکاری ID در URL یا POST، سرور **۴۰۳** (یا **۴۰۴** برای جلوگیری از افشای وجود رکورد) برمی‌گرداند. برای محافظت بیشتر، **۴۰۳** برای مسیرهای مدیریتی و **۴۰۴** برای رکوردهای خارج از دامنه (یا پیام یکسان «مورد یافت نشد یا دسترسی ندارید») استفاده می‌شود.
- هنگام **انتقال مشتری** از فروشنده A به B: `customers.assigned_to` تغییر می‌کند و در `audit_logs` ثبت می‌شود؛ اما `invoices.salesperson_id` فاکتورهای قبلی **دست‌نخورده** باقی می‌ماند تا آمار فروش تاریخی فروشنده A حفظ شود.

---

## 6. قراردادهای مسیرها و API (Routes & Conventions)

- تمام فرم‌های وب از `GET` (نمایش) و `POST` (تغییر وضعیت با توکن CSRF و در صورت نیاز `_method`) استفاده می‌کنند.
- الگوی **PRG (Post-Redirect-Get)** برای تمام عملیات فرم جهت جلوگیری از ارسال مجدد.
- اندپوینت‌های JSON (برای جستجوی سریع، تغییر تم، بررسی تکراری و AJAX) با پیشوند `/api/v1/...` (یا هدر `Accept: application/json`) و فرمت پاسخ یکسان:
  ```json
  // Success
  { "ok": true, "data": { ... }, "message": "..." }
  // Error
  { "ok": false, "error": { "code": "VALIDATION_ERROR", "message": "...", "fields": { ... } } }
  ```
- تمامی مسیرهای داخلی با هلپر `url('/customers/1')` ساخته می‌شوند تا `BASE_PATH` (در صورت نصب در زیرپوشه) به‌طور خودکار لحاظ شود.

---

## 7. سیستم تم و پالت‌های رنگی (`FR-15` & `FR-18`)

مبتنی بر CSS Custom Properties (`--color-primary`, `--color-primary-hover`, `--color-primary-soft`, `--color-accent`, `--color-bg`, `--color-surface`, `--color-surface-muted`, `--color-border`, `--color-text`, `--color-text-muted`) با ویژگی‌های `data-theme="pistachio|saffron|turquoise|slate|charcoal"` و کلاس `dark` روی تگ `<html>`:

1. **`pistachio` — سبز پسته‌ای (Pistachio Emerald)** *(پیشنهاد پیش‌فرض — الهام از پسته گز)*
2. **`saffron` — طلایی زعفرانی (Saffron Gold)**
3. **`turquoise` — فیروزه‌ای اصفهان (Isfahan Turquoise)**
4. **`slate` — سرمه‌ای کلاسیک (Royal Slate)**
5. **`charcoal` — زغالی مینیمال (Minimal Charcoal)**

- یک اسکریپت کوچک inline در `<head>` پیش از رندر صفحه، `data-theme` و کلاس `dark` را از اولویت کاربر (دیتابیس/کوکی/`localStorage`/سیستم) تنظیم می‌کند تا **هیچ پرش رنگی (FOUC / Flicker)** رخ ندهد.

---

## 8. معماری امنیتی و استقرار cPanel

1. **ویزارد نصب و قفل دائمی:**
   - اگر `storage/config/installed.lock` وجود نداشته باشد، تمام مسیرها (جز `/install*` و `/assets/*`) به `/install` هدایت می‌شوند.
   - فایل تنظیمات تولیدشده (`storage/config/app.php`) با ساختار `<?php return [...];` نوشته می‌شود؛ بنابراین حتی در صورت عدم پشتیبانی سرور از `.htaccess`، محتوای آن به‌صورت متن ساده چاپ نمی‌شود.
   - قفل شامل فایل `storage/config/installed.lock` + رکورد `settings.app_installed = '1'` است.
   - باز کردن قفل تنها با اجرای `ALLOW_INSTALL_RESET=true php cli/reset-install.php` (یا حذف دستی فایل قفل توسط مالک هاست در File Manager + پاک‌سازی دیتابیس) ممکن است.
2. **محافظت فایل‌ها و آپلودها:**
   - آپلودها فقط پس از بررسی پسوند مجاز، `finfo_file` (MIME واقعی)، `getimagesize` (برای تصاویر) و سقف حجم (مثلاً 2MB برای لوگو، 5MB برای تصویر چک در فاز ۲) با نام تصادفی `bin2hex(random_bytes(16)).ext` در `storage/uploads/` ذخیره می‌شوند.
   - فایل‌های برندینگ از طریق `/media/branding/{filename}` (با Regex سخت‌گیرانه ضد Path Traversal و هدر `X-Content-Type-Options: nosniff`) سرو می‌شوند؛ فایل‌های خصوصی (تصویر چک در فاز ۲) فقط پس از احراز هویت و بررسی Policy سرو می‌شوند.
3. **چاپ و PDF فارسی RTL:**
   - نمای چاپی `/invoices/{id}/print?format=a4|thermal` برای پرینت مستقیم و فوری از مرورگر.
   - دانلود PDF `/invoices/{id}/pdf?format=a4|thermal` با `mPDF` (`mode => 'utf-8'`, `autoScriptToLang => true`, `autoLangToFont => true`, فونت `Vazirmatn` TTF و `SetDirectionality('rtl')`).
4. **ملاحظات مالیات سازمانی و فاکتور:**
   - اگر `customer.customer_type === 'individual'` باشد، بک‌اند **همواره** `tax_percent = 0` و `tax_amount = 0` اعمال می‌کند (حتی اگر مقدار دیگری در درخواست POST ارسال شود).
   - اگر `customer.customer_type === 'organization'` باشد، کاربر می‌تواند `tax_percent` را دستی بین `0` تا `100` (تا ۲ رقم اعشار) وارد کند:
     - `taxable_base = max(0, subtotal - discount_amount)`
     - `tax_amount = (int) round($taxable_base * ($tax_percent / 100))`
     - `grand_total = $taxable_base + $tax_amount + $shipping_fee`
5. **محاسبه همزمانی موجودی:**
   - هنگام صدور فاکتور قطعی یا تبدیل پیش‌فاکتور به فاکتور: آیتم‌ها بر اساس `product_id ASC` مرتب می‌شوند (برای جلوگیری از **Deadlock**)، تراکنش باز می‌شود، ردیف محصولات با `SELECT ... FOR UPDATE` قفل می‌شود، کفایت موجودی بررسی و با `UPDATE ... WHERE stock_qty >= ?` کسر می‌گردد و رکورد `inventory_movements` ثبت می‌شود.

---

## 9. استراتژی تست (Test Strategy)

- **Unit Tests (`tests/Unit/`):** `Jalali` (شامل سال‌های کبیسه مثل ۱۴۰۳)، `Digits`، `Validator` (کد ملی معتبر/نامعتبر، موبایل، کد پستی)، `Money`، `Crypto` (AES-256-GCM)، محاسبات مالی فاکتور و مالیات سازمانی، `Csrf`.
- **Integration Tests (`tests/Integration/`):** `Migrator`، `InstallService`، `AuthService`، `StaffService` (انتقال مشتری، مسدودیت حذف دارای مشتری، تقسیم مشتریان بین چند فروشنده، حفظ `salesperson_id` در فاکتورهای قبلی)، `InventoryService` (کسر/برگشت/عدم منفی‌شدن)، `CustomerService` (تشخیص تکراری)، `InvoiceService` (پیش‌فاکتور → قطعی → ابطال + شماره‌گذاری ترتیبی)، تولید PDF با `mPDF` (خروجی معتبر `%PDF-`).
- **Security / RBAC Tests (`tests/Security/`):** تست‌های منفی IDOR (فروشنده A به مشتری، یادداشت، فاکتور، چاپ، PDF و جستجوی فروشنده B ← ۴۰۳/۴۰۴)، تلاش برای ساخت فاکتور برای مشتری فروشنده دیگر ← ۴۰۳، تلاش برای ارسال مالیات غیرصفر روی فاکتور حقیقی ← ۴۲۲ یا اجبار به ۰، تلاش برای دستکاری `super_admin` توسط `sales_manager` ← ۴۰۳، عدم افشای اطلاعات مشتری تکراری برای فروشنده دیگر، قفل ویزارد نصب، رد درخواست بدون CSRF، رد آپلود فایل PHP با پسوند جعلی.
