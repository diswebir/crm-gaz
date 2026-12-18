---
id: P1-T16
title: Shipping Methods Management (FR-16) + Delivery Status & Tracking
phase: 1
priority: Medium
status: DONE
dependencies: [P1-T14]
persona: Backend Agent
req_ref: [FR-16]
---

## 🎯 Goal (هدف تسک)
روش‌های ارسال configurable توسط ادمین (حضوری/پیک/پست/تیپاکس/باربری) ساخته شود و هر فاکتور بتواند روش ارسال + هزینه + کد رهگیری + وضعیت تحویل داشته باشد.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- ماژول `Sales/Shipping`: `/settings/shipping` (فقط `settings.manage`): CRUD روش ارسال: `name` (fa), `fee` (BIGINT تومان، قابل صفر), `sort_order`, `is_active`؛ seed اولیه در migration T04 **انجام شده**: «تحویل حضوری (۰)», «پیک موتوری», «پست پیشتاز», «تیپاکس», «باربری/عمده» — ادمین می‌تواند اضافه/غیرفعال کند.
- در فرم فاکتور (T14): dropdown روش ارسال (فعال‌ها، مرتب بر اساس `sort_order`) + نمایش هزینه + فیلد «کد رهگیری» (اختیاری) + «وضعیت تحویل» (pending/shipped/delivered/returned — پیش‌فرض pending).
- تغییر وضعیت تحویل از صفحهٔ مشاهدهٔ فاکتور برای manager/admin/owner: دکمه‌های سریع «ارسال شد»/«تحویل شد»/«مرجوعی» با ثبت audit + timestamp `delivered_at`.
- در پروفایل مشتری (T13) و لیست فاکتورها: آیکون وضعیت تحویل + tooltip فارسی.
- فیلتر جدید در لیست فاکتورها: وضعیت تحویل (برای گزارش ارسال‌های معوق).

## 🚫 Out of Scope (خارج از محدوده)
- اتصال API به پست/تیپاکس (وجود ندارد؛ فاز ۲+ در صورت نیاز) · محاسبهٔ هزینه خودکار بر اساس وزن · چاپ برچسب آدرس.

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:** اعتبارسنجی فیلدهای روش ارسال (fee ≥ ۰).
- **Integration / API & Security Tests (CI):** rep → `403` روی `/settings/shipping`؛ CRUD روش جدید → در فرم فاکتور فوری ظاهر می‌شود؛ تغییر delivery_status → audit + `delivered_at`؛ فیلتر pending کار می‌کند.
- **UI / E2E / Manual Checks:** فلوی کامل: فاکتور با تیپاکس + کد رهگیری → تغییر به «تحویل شد».

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] روش‌های ارسال seed + CRUD کامل؛ فرم فاکتور آن‌ها را می‌گیرد.
- [ ] وضعیت تحویل + کد رهگیری + audit ثبت می‌شود.
- [ ] صفر `// TODO`/placeholder؛ رگرسیون سبز.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** app/Modules/Sales/ShippingController.php · migration 0005 (shipping_methods seed ×5) · fields: shipping_cost, tracking_code, delivery_status (pending/shipped/delivered/returned)
- **Test Results:** Render shipping/index OK; HTTP smoke posts invoice with shipping_cost=0; delivery/payment status transitions exercised in fixtures.
- **Notes / Risks:** shipping_method_id nullable → free-form cost allowed; fee editable per method; sort_order controls dropdown order.
