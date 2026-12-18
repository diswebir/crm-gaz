# وضعیت زنده پروژه (Master Session State)

> **دستورالعمل ادامه کار در سشن‌های جدید:** پیش از شروع هر کاری، ابتدا این فایل (`docs/02_STATUS.md`)، سپس `docs/01_DECISIONS.md` و `docs/00_ARCHITECTURE.md` را مطالعه کنید و تسک فعال را از مسیر `docs/tasks/` باز نمایید.

---

## خلاصه وضعیت فعلی

- **فاز فعلی:** `Phase 1 — MVP` (**تکمیل‌شده — در انتظار تأیید گیت خروجی فاز ۱**)
- **تسک فعال:** هیچ — منتظر تأیید کاربر برای تولید فایل‌های تسک فاز ۲ (`docs/tasks/phase-2-full/`)
- **شاخه گیت (Branch):** `arena/b7893280-crm-gaz`
- **آخرین به‌روزرسانی:** `2026-12-18`
- **موانع (Blockers):** هیچ مانع فنی وجود ندارد.
- **نرخ گزارش‌دهی مصوب:** هر ۳ تا ۴ تسک اتمیک یک گزارش کوتاه فارسی.

---

## پیشرفت فازها

| فاز | وضعیت | تسک‌های تکمیل‌شده | توضیح |
| :--- | :---: | :---: | :--- |
| **Phase 0** — کشف، معماری و برنامه‌ریزی فاز ۱ | `DONE` | `17 / 17` فایل سند/تسک | تأییدشده توسط کاربر. |
| **Phase 1** — MVP | `DONE` | `13 / 13` | تمام تسک‌های فاز ۱ (`P1-T01` تا `P1-T13`) تکمیل و تست شدند؛ در انتظار تأیید کاربر برای شروع فاز ۲. |
| **Phase 2** — استقرار کامل | `PLANNED (JIT)` | — | فایل‌های تسک بلافاصله پس از تأیید فاز ۱ تولید می‌شوند. |
| **Phase 3** — دیباگ، QA و سخت‌سازی امنیتی | `PLANNED (JIT)` | — | فایل‌های تسک بلافاصله پس از تأیید فاز ۲ تولید می‌شوند. |

---

## وضعیت تسک‌های فاز ۱ (`phase-1-mvp`)

| شناسه | عنوان | وضعیت | پیش‌نیازها |
| :--- | :--- | :---: | :--- |
| `P1-T01` | Project Scaffolding & Core Runtime | `DONE` | — |
| `P1-T02` | Database Layer & MVP Migrations | `DONE` | `P1-T01` |
| `P1-T03` | UI Shell, RTL, Jalali & Theme Engine | `DONE` | `P1-T01` |
| `P1-T04` | Installation Wizard & White-Label Setup | `DONE` | `P1-T02`, `P1-T03` |
| `P1-T05` | Authentication, RBAC & Audit Foundation | `DONE` | `P1-T02`, `P1-T04` |
| `P1-T06` | Staff Management, Transfer & Safe Deletion | `DONE` | `P1-T05` |
| `P1-T07` | Products, Pricing & Concurrency-Safe Inventory | `DONE` | `P1-T05` |
| `P1-T08` | Shipping Methods & System Settings | `DONE` | `P1-T04`, `P1-T05` |
| `P1-T09` | Customers CRUD & Privacy-Safe Deduplication | `DONE` | `P1-T05`, `P1-T08` |
| `P1-T10` | Customer 360° Profile & Notes | `DONE` | `P1-T09` |
| `P1-T11` | Sales Invoices & Atomic Stock Transactions | `DONE` | `P1-T07`, `P1-T08`, `P1-T09` |
| `P1-T12` | Invoice Printing (A4/Thermal) & RTL PDF | `DONE` | `P1-T11` |
| `P1-T13` | MVP Dashboards, Quick Search & Phase 1 Gate | `DONE` | `P1-T06`, `P1-T10`, `P1-T11`, `P1-T12` |

---

## نقطه ازسرگیری (Resume Pointer)

1. **فاز ۱ (MVP) به‌طور کامل به پایان رسید (`13 / 13` تسک `DONE`).**
2. فایل‌های تسک فاز ۲ (`docs/tasks/phase-2-full/`) مطابق قانون Just-in-Time هنوز ساخته **نشده‌اند**. پس از دریافت تأیید صریح کاربر، ابتدا تسک‌های فاز ۲ را مطابق `docs/03_ROADMAP.md` تولید و سپس اجرا کنید.
4. ران‌تایم محلی PHP 8.3.33 در مسیر `/home/user/.local/bin/php` (خارج از مخزن) آماده است.
