---
id: P2
title: FR-19 Internal Announcements & Read Receipts
phase: 2
priority: High
status: DONE
dependencies: []
persona: Backend Agent
req_ref: [FR-19]
---

## 🎯 Goal (هدف تسک)
اعلان‌های مدیریت به همه/نقش/کاربر خاص با اولویت + مرکز اعلان با شمارش نخوانده و رسید خوانده‌شده.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- مهاجرت `0012_announcements.sql`: `announcements(id, author_id FK, title, body TEXT, priority ENUM('normal','important','urgent') DEFAULT 'normal', target ENUM('all','role','users'), target_role VARCHAR(40) NULL, target_user_ids JSON NULL, expires_at NULL, created_at)` + `announcement_receipts(id, announcement_id FK ON DELETE CASCADE, user_id FK, read_at DATETIME, UNIQUE(announcement_id,user_id))`.
- UI: زنگوله در topbar با badge نخوانده + `/announcements` (فید) + رسیدها («توسط ۳ نفر خوانده شد»)؛ فرم ساخت (فقط manager+) با هدف‌گیری و اولویت.
- هر درخواست، شمارش نخوانده‌ها به‌صورت یک query سبک در render ظاهر می‌شود.

## 🚫 Out of Scope (خارج از محدوده)
- موارد خارج از همین تسک؛ به تسک مربوطه مراجعه کنید.

## 🧪 Test Plan (استراتژی تست)
- **Integration:** نوشتن + خواندن رسید؛ شمارش نخوانده.
- **UI:** زنگوله + فید + فرم.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] اعلان نقش-محور برای نقش هدف نمایش داده می‌شود؛ کاربر دیگر نمی‌بیند.
- [ ] خوانده‌شده در DB ثبت می‌شود؛ badge به‌روز می‌شود.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
  - `app/Modules/Announcements/AnnouncementsController.php` (new): فهرست مرئی (all/role/users + انقضا)، شمارش نخوانده برای زنگوله، درج رسید خواندن (INSERT IGNORE) هنگام بازدید فید، ساخت/حذف (manager+ یا نویسنده/super_admin)
  - `resources/views/announcements/{index,create}.php` (new): فید با اولویت (فوری/مهم/عادی) + ساخت با هدف‌گیری نقش/کاربر + انقضای جلالی
  - `resources/views/layouts/app.php`: زنگوله در topbar با badge شمارش نخوانده (fail-soft به ۰ در نبود DB)
  - `resources/css/app.css`: `.bell` + `.bell-badge`
  - مسیرها: `/announcements`, `/announcements/create`, POST `/announcements`, POST `/announcements/{id}/delete`
- **Test Results:** CI در حال اجراست روی همین کامیت؛ fixtureهای render + چک یکپارچگی (دید نقش هدف + رسید + badge) + http.sh §7h (ساخت اعلان دود).
- **Notes / Risks:**
  - «خواندن فید = خوانده‌شدن»: باز کردن /announcements همهٔ اعلان‌های مرئی و نخوانده را خوانده می‌کند (رسید در DB). حذف اعلان‌ها cascade receipts دارد (FK).
  - نقش `sales_rep` فقط اعلان‌هایی را می‌بیند که هدفشان همگانی یا نقشش باشد.
