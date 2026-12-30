---
id: P2
title: FR-17 Bale-first Bot Integration — adapter, jobs queue, drain, admin settings, alerts
phase: 2
priority: High
status: DONE
dependencies: []
persona: Backend Agent
req_ref: [FR-17]
---

## 🎯 Goal (هدف تسک)
اتصال ربات Bale (اولویت) و تلگرام (اختیاری، Base URL سفارشی): اعلان ساخت مشتری جدید برای مدیریت + اختیاری فاکتور/چک؛ صف jobs با retry و drain بدون daemon.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- مهاجرت `0011_jobs.sql`: `jobs(id, type VARCHAR(40), payload JSON, attempts INT DEFAULT 0, max_attempts INT DEFAULT 5, next_attempt_at DATETIME, status ENUM('pending','sent','failed'), last_error TEXT, created_at)`.
- `app/Support/BotClient.php`: Adapter (Bale: `https://tapi.bale.ai/bot<token>/sendMessage`؛ Telegram: `{base_url}/bot<token>/sendMessage`)؛ proxy/base_url قابل تنظیم.
- تنظیمات `/settings/bots` (super_admin): bale_token + telegram_token + chat_ids + toggles (customer_new/invoice_new/check_due) + دکمهٔ «ارسال پیام آزمایشی».
- enqueue نقاط: CustomerController::store (مشتری جدید) و InvoiceController::store (اگر فعال)؛ check-due در T11.
- drain: در `App::run()` هر درخواست ۳ کار pending با next_attempt_at≤now ارسال می‌کند؛ URL کران `/cron/drain?key=<secret>` برای کران واقعی.
- retry: attempts++ و next_attempt_at = now + 2^attempts دقیقه؛ نهایتاً failed پس از max.

## 🚫 Out of Scope (خارج از محدوده)
- موارد خارج از همین تسک؛ به تسک مربوطه مراجعه کنید.

## 🧪 Test Plan (استراتژی تست)
- **Unit:** payload؛ backoff؛ ساخت متن فارسی structured (نام/کانال/فروشنده/زمان/لینک).
- **Integration:** enqueue/drain با mock transport (interface)؛ شکست → retry → failed.
- **UI:** تنظیمات + تست ارسال.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] ثبت مشتری جدید پیام در صف می‌فرستد (با کلید آزمایشی قابل observe); بدون کلید → صف ساخته نمی‌شود و خطا لاگ می‌شود.
- [ ] شکست API → retry زمان‌دار؛ صفحات کرش نمی‌کنند.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
  - `app/Support/BotClient.php` (new): آداپتر بله-اول (`tapi.bale.ai` پیش‌فرض، Base URL سفارشی)، تلگرام فقط با Base URL/پروکسی سفارشی (ADR-011)؛ transport قابل‌تزریق برای تست آفلاین
  - `app/Support/Jobs.php` (new): صف دیتابیسی (0011_jobs) — enqueue/drain با backoff نمایی ۲^n دقیقه، حداکثر ۵ تلاش → failed + audit
  - `app/Support/BotNotifier.php` (new): قالب‌های فارسی (مشتری جدید، فاکتور جدید) — no-op اگر ربات تنظیم نشده باشد
  - `app/Modules/System/CronController.php` (new): `/cron/drain?key=` با `hash_equals` روی `settings.cron_key`؛ خطای 404 برای کلید غلط/تنظیم‌نشده؛ sweep اقساط معوق + drain تا ۲۰ شغل + بکاپ اختیاری (۳ نسخه)
  - `app/Core/App.php`: drain فرصت‌طلبانه در هر درخواست نصب‌شده (۲ شغل؛ هرگز صفحه را نمی‌شکند)
  - `app/Modules/Settings/SettingsController.php`: `bots()` و `botsUpdate()` و `botsTest()` و `botsRegenerateCronKey()` — فقط super_admin
  - `resources/views/settings/bots.php` (new) + کارت لینک در `settings/index.php`
  - مسیرها در `app/routes.php`؛ منوی من (settings) لینک می‌دهد
- **Test Results:** CI سبز — run 52750680621 (هر دو job ✓)، کامیت `059b810`. ادغام: enqueue/drain/retry با mock transport؛ http.sh §7f (کلید غلط 404 / درست 200) و §7g (صفحهٔ بات‌ها برای super_admin).
- **Notes / Risks:**
  - توکن‌ها در settings ذخیره می‌شوند و در UI فقط ۸ کاراکتر آخر دیده می‌شود؛ هیچ توکنی در HTML کامل رندر نمی‌شود.
  - `/cron/drain` عمداً بدون session/CSRF است — خودِ key اعتبارنامه است (۴۸ hex)؛ از نمایش آن در جای عمومی خودداری کنید.
  - بررسی واقعی ارسال در CI انجام نمی‌شود (شبکه)؛ تست‌ها با transport ساختگی کار می‌کنند. برای تست واقعی، «ارسال پیام آزمایشی» در /settings/bots را بزنید.
