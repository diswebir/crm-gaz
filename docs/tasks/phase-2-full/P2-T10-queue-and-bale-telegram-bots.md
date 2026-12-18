---
id: P2-T10
phase: phase-2-full
title: Async MySQL Job Queue & Bale/Telegram Bot Integration
status: DONE
depends_on: [P2-T01]
requirements: [FR-17]
---

# P2-T10 — صف غیرهمزمان MySQL و یکپارچه‌سازی بات بله و تلگرام

## 🎯 هدف (Goal)
پیاده‌سازی صف کارهای غیرهمزمان روی جدول `jobs` در MySQL (اجرا با cPanel Cron Job CLI یا HTTP با توکن امن + دکمه اجرای دستی/Retry) و اتصال **بات بله** (`https://tapi.bale.ai` — اصلی) و **بات تلگرام** (مستقیم + `custom_base_url` اختیاری، **بدون پروکسی**) برای ارسال گزارش خودکار ثبت مشتری جدید.

## 🔧 مشخصات فنی (Technical Spec)
- **Queue:** `app/Repositories/JobRepository.php`, `app/Services/JobQueueService.php` (`dispatch`, `processBatch`, `retry`), `cron/worker.php` (CLI-safe + guarded `GET /cron/worker?token=...` with `RateLimiter` and `$session->release()`).
- **Bot Adapters (`app/Services/Bots/`):**
  - `BotAdapterInterface.php` (`sendMessage(string $token, string $chatId, string $text, array $options = []): array`)
  - `BotHttpClientInterface.php` + `CurlBotHttpClient.php` (no proxy support, strict HTTPS/timeout 10s, injectable mock for tests).
  - `BaleBotAdapter.php` (default `https://tapi.bale.ai`).
  - `TelegramBotAdapter.php` (default `https://api.telegram.org`, optional validated `https://` `custom_base_url`).
  - `BotNotificationService.php` (reads encrypted tokens via `SettingService` + `Crypto` AES-256-GCM, enqueues `bot.send_message` jobs on new customer creation, records `bot_logs`).
- **Controller & Routes:** `BotController` under `/bots` (`bots.manage`): settings page, save encrypted tokens/chat IDs/triggers, test send, retry failed job, run worker batch.
- **Hook:** Dispatch notification after `CustomerService::create()` (never blocks or fails customer creation if bot is unconfigured/down).

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] توکن‌های بات با `AES-256-GCM` در جدول `settings` رمزنگاری شوند و در لاگ‌ها/صفحه به صورت متن ساده افشا نشوند.
- [ ] آداپتور بله (`https://tapi.bale.ai`) و تلگرام (با `custom_base_url` اختیاری و بدون پروکسی) با کلاینت HTTP تست شوند.
- [ ] ثبت مشتری جدید کار `bot.send_message` را در جدول `jobs` قرار دهد و در صورت خطای شبکه با Retry مجدد قابل اجرا باشد.
- [ ] مسیر `/cron/worker` بدون توکن معتبر `403` برگرداند و صفحه `/bots` فقط با مجوز `bots.manage` باز شود.
- [ ] تست‌های صف، رمزنگاری، آداپتور و امنیت پاس شوند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:**
- **Test Results:**
