# وضعیت زنده پروژه (Master Session State)

> **دستورالعمل ادامه کار در سشن‌های جدید:** پیش از شروع هر کاری، ابتدا این فایل (`docs/02_STATUS.md`)، سپس `docs/01_DECISIONS.md` و `docs/00_ARCHITECTURE.md` را مطالعه کنید و تسک فعال را از مسیر `docs/tasks/` باز نمایید.

---

## خلاصه وضعیت فعلی

- **فاز فعلی:** `Phase 2 — Full Feature Implementation` (**تکمیل‌شده — منتظر تأیید گیت فاز ۲**)
- **تسک فعال:** هیچ — تمام `12 / 12` تسک فاز ۲ (`P2-T01` تا `P2-T12`) تکمیل و تست شدند.
- **شاخه گیت (Branch):** `arena/b7893280-crm-gaz`
- **آخرین به‌روزرسانی:** `2026-12-17`
- **موانع (Blockers):** هیچ مانع فنی وجود ندارد.
- **نرخ گزارش‌دهی مصوب:** هر ۳ تا ۴ تسک اتمیک یک گزارش کوتاه فارسی و توقف برای تأیید در پایان هر فاز.

---

## پیشرفت فازها

| فاز | وضعیت | تسک‌های تکمیل‌شده | توضیح |
| :--- | :---: | :---: | :--- |
| **Phase 0** — کشف، معماری و برنامه‌ریزی فاز ۱ | `DONE` | `17 / 17` فایل سند/تسک | تأییدشده توسط کاربر. |
| **Phase 1** — MVP | `DONE` | `13 / 13` | تأییدشده توسط کاربر؛ کامیت `066bda0` روی شاخه فعلی پوش شد. |
| **Phase 2** — استقرار کامل | `DONE (Gate)` | `12 / 12` | تمامی تسک‌ها (`P2-T01`–`P2-T12`) پیاده‌سازی و تست شدند؛ منتظر تأیید کاربر برای شروع فاز ۳. |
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

## وضعیت تسک‌های فاز ۲ (`phase-2-full`)

| شناسه | عنوان | وضعیت | پیش‌نیازها |
| :---: | :--- | :---: | :--- |
| `P2-T01` | Phase 2 Migrations, Seeds, Vendor Bundles & Branding Alignment | `DONE` | `P1-T13` |
| `P2-T02` | Bulk Product Import via Excel/CSV & Template | `DONE` | `P2-T01` |
| `P2-T03` | Product Batches, Expiry Dates & Near-Expiry Alerts | `DONE` | `P2-T01` |
| `P2-T04` | Global Command Palette (`Ctrl+K`) & Advanced Customer Filter | `DONE` | `P2-T01` |
| `P2-T05` | Customer Loyalty Tiers & Gamification | `DONE` | `P2-T01` |
| `P2-T06` | B2B Organization Profiles, Seasonal Tags & Follow-ups | `DONE` | `P2-T01` |
| `P2-T07` | Installment Sales, Sayadi Checks & Private Check Images | `DONE` | `P2-T01` |
| `P2-T08` | Customer Export to Excel & RTL PDF (with Products) | `DONE` | `P2-T01`, `P2-T04` |
| `P2-T09` | Analytics Dashboard & Local `Chart.js` Reports (No AI) | `DONE` | `P2-T01` |
| `P2-T10` | Async MySQL Job Queue & Bale/Telegram Bots (No Proxy) | `DONE` | `P2-T01` |
| `P2-T11` | Internal Announcements (Read Receipts) & Audit Log Viewer | `DONE` | `P2-T01` |
| `P2-T12` | Pure-PHP Backups, cPanel ZIP Packager & Phase 2 Gate | `DONE` | `P2-T02`–`P2-T11` |

---

## نقطه ازسرگیری (Resume Pointer)

1. **فاز ۲ (استقرار کامل قابلیت‌ها) به‌طور کامل به پایان رسید (`12 / 12` تسک `DONE`).**
2. فایل‌های تسک فاز ۳ (`docs/tasks/phase-3-qa/`) مطابق قانون Just-in-Time هنوز ساخته **نشده‌اند**. پس از دریافت تأیید صریح کاربر، ابتدا تسک‌های فاز ۳ (ممیزی امنیتی، QA، موارد مرزی، کنتراست ۱۰ ترکیب تم، بهینه‌سازی و مستندسازی) را تولید و سپس اجرا کنید.
3. ران‌تایم محلی PHP 8.3.33 در مسیر `/home/user/.local/bin/php` (خارج از مخزن) آماده است.
