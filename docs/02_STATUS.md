# وضعیت زنده پروژه (Master Session State)

> **دستورالعمل ادامه کار در سشن‌های جدید:** پیش از شروع هر کاری، ابتدا این فایل (`docs/02_STATUS.md`)، سپس `docs/01_DECISIONS.md` و `docs/00_ARCHITECTURE.md` را مطالعه کنید و تسک فعال را از مسیر `docs/tasks/` باز نمایید.

---

## خلاصه وضعیت فعلی

- **فاز فعلی:** `Phase 0 — Discovery, Architecture & Phase 1 Planning` (**تکمیل‌شده — در انتظار تأیید کاربر برای شروع کدنویسی فاز ۱**)
- **تسک فعال:** `NONE` *(تسک بعدی پس از تأیید: `P1-T01`)*
- **شاخه گیت (Branch):** `arena/b7893280-crm-gaz`
- **آخرین به‌روزرسانی:** `2026-12-17`
- **موانع (Blockers):** هیچ مانع فنی وجود ندارد؛ تنها **گیت تأیید صریح کاربر (Phase 0 Gate)** برای شروع پیاده‌سازی فاز ۱ باقی است.
- **نرخ گزارش‌دهی مصوب:** هر ۳ تا ۴ تسک اتمیک یک گزارش کوتاه فارسی.

---

## پیشرفت فازها

| فاز | وضعیت | تسک‌های تکمیل‌شده | توضیح |
| :--- | :---: | :---: | :--- |
| **Phase 0** — کشف، معماری و برنامه‌ریزی فاز ۱ | `AWAITING_APPROVAL` | `17 / 17` فایل سند/تسک | `00_ARCHITECTURE`, `01_DECISIONS`, `02_STATUS`, `03_ROADMAP` + ۱۳ تسک `phase-1-mvp` ساخته شدند. هیچ کد اپلیکیشنی نوشته نشده است. |
| **Phase 1** — MVP | `NOT_STARTED` | `0 / 13` | پس از تأیید فاز ۰ از `P1-T01` شروع می‌شود. |
| **Phase 2** — استقرار کامل | `PLANNED (JIT)` | — | فایل‌های تسک بلافاصله پس از تأیید فاز ۱ تولید می‌شوند. |
| **Phase 3** — دیباگ، QA و سخت‌سازی امنیتی | `PLANNED (JIT)` | — | فایل‌های تسک بلافاصله پس از تأیید فاز ۲ تولید می‌شوند. |

---

## وضعیت تسک‌های فاز ۱ (`phase-1-mvp`)

| شناسه | عنوان | وضعیت | پیش‌نیازها |
| :--- | :--- | :---: | :--- |
| `P1-T01` | Project Scaffolding & Core Runtime | `TODO` | — |
| `P1-T02` | Database Layer & MVP Migrations | `TODO` | `P1-T01` |
| `P1-T03` | UI Shell, RTL, Jalali & Theme Engine | `TODO` | `P1-T01` |
| `P1-T04` | Installation Wizard & White-Label Setup | `TODO` | `P1-T02`, `P1-T03` |
| `P1-T05` | Authentication, RBAC & Audit Foundation | `TODO` | `P1-T02`, `P1-T04` |
| `P1-T06` | Staff Management, Transfer & Safe Deletion | `TODO` | `P1-T05` |
| `P1-T07` | Products, Pricing & Concurrency-Safe Inventory | `TODO` | `P1-T05` |
| `P1-T08` | Shipping Methods & System Settings | `TODO` | `P1-T04`, `P1-T05` |
| `P1-T09` | Customers CRUD & Privacy-Safe Deduplication | `TODO` | `P1-T05`, `P1-T08` |
| `P1-T10` | Customer 360° Profile & Notes | `TODO` | `P1-T09` |
| `P1-T11` | Sales Invoices & Atomic Stock Transactions | `TODO` | `P1-T07`, `P1-T08`, `P1-T09` |
| `P1-T12` | Invoice Printing (A4/Thermal) & RTL PDF | `TODO` | `P1-T11` |
| `P1-T13` | MVP Dashboards, Quick Search & Phase 1 Gate | `TODO` | `P1-T06`, `P1-T10`, `P1-T11`, `P1-T12` |

---

## نقطه ازسرگیری (Resume Pointer)

1. منتظر تأیید کاربر روی مستندات فاز ۰ و لیست ۱۳ تسک فاز ۱ بمانید.
2. پس از دریافت تأیید صریح، وضعیت فاز فعلی را به `Phase 1 — MVP` تغییر دهید و **دسته اول (`P1-T01` تا `P1-T03`)** را به‌صورت اتمیک و test-first اجرا کنید.
3. پیش از شروع `P1-T01`، در محیط sandbox وجود/دریافت runtime PHP (مانند `frankenphp` یا `static-php` از GitHub) را جهت اجرای تست‌ها و پیش‌نمایش زنده بررسی و آماده کنید (خارج از repo / در پوشه exclude‌شده تا وارد git نشود).
