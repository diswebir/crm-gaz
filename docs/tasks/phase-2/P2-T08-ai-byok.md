---
id: P2
title: FR-05+FR-09 AI BYOK — encrypted keys, test connection, standard + cached AI sales report
phase: 2
priority: High
status: TODO
dependencies: []
persona: Backend Agent
req_ref: [FR-05]
---

## 🎯 Goal (هدف تسک)
تنظیمات کلیدهای AI (provider-agnostic، OpenAI-compatible، custom Base URL/proxy) با رمزنگاری در حالت ذخیره، تست اتصال، و گزارش تحلیلی فارسی کش‌شدهٔ عملکرد فروش/فروشندگان.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- مهاجرت `0010_ai.sql`: `ai_reports(id, scope ENUM('overall','rep'), scope_id INT NULL, params JSON, content MEDIUMTEXT, model VARCHAR(80), created_at)`.
- تنظیمات: `/settings/ai` (فقط super_admin): provider (openai-compatible/openrouter/anthropic/gemini/named), base_url, model, api_key (AES-256-GCM با کلید مشتق از `app.secret`؛ در UI فقط ۸ کاراکتر آخر)، «تست اتصال» با 1 token minimal call.
- گزارش: `/reports/ai` — دکمهٔ «تحلیل هوشمند فروش (۳۰ روز)» → ساخت پرامپت از آمار واقعی (فروش/تعداد/میانگین/کانال/پرفروش‌ها/رفتار هر rep) → ذخیرهٔ کامل در ai_reports (cache)؛ دکمهٔ «بازسازی».
- پاسخ خطا/آفلاین بودن API: پیام فارسی + بدون کرش؛ در دسترس نبود کلید → CTA به تنظیمات.

## 🚫 Out of Scope (خارج از محدوده)
- موارد خارج از همین تسک؛ به تسک مربوطه مراجعه کنید.

## 🧪 Test Plan (استراتژی تست)
- **Unit:** رمزنگاری/رمزگشایی کلید؛ ساخت پرامپت از آمار.
- **Integration:** cache در ai_reports؛ نرخ‌محدودسازی ساده (آخرین رکورد در ۶۰ ثانیه).
- **UI:** فرم کلید + تست اتصال (با mock در fixture? فقط رندر).

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] کلید هرگز در HTML ظاهر نمی‌شود؛ تست اتصال خطا/موفقیت واضح نشان می‌دهد.
- [ ] گزارش با کلید معتبر فارسی و ماهیتی (نقاط قوت/ضعف/پیشنهاد) تولید و کش می‌شود.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
- **Test Results:**
- **Notes / Risks:**
