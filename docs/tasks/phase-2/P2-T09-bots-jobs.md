---
id: P2
title: FR-17 Bale-first Bot Integration — adapter, jobs queue, drain, admin settings, alerts
phase: 2
priority: High
status: TODO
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
- **Test Results:**
- **Notes / Risks:**
