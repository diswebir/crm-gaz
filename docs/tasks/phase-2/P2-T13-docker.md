---
id: P2
title: Docker deployment (optional) — php:8.2-apache + mysql:8 reference
phase: 2
priority: High
status: TODO
dependencies: []
persona: Backend Agent
req_ref: [NFR]
---

## 🎯 Goal (هدف تسک)
تصویر Docker مرجع برای استقرار: php:8.2-apache + pdo_mysql + mysql:8؛ volume برای storage/uploads؛ بدون daemon؛ قابل استفاده در هاست‌های Docker.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- `Dockerfile` (php:8.2-apache, نصب pdo_mysql/zip/mbstring/gd/intl, کپی کد، chown storage/uploads, HEALTHCHECK).
- `docker-compose.yml` (app + db: mysql:8, env DB_*، volume crm-gaz-data).
- README بخش «استقرار Docker (اختیاری)»: env ها، volume، اولین لاگین از طریق ویزارد همان‌طور که روی cPanel.
- آگاهی: ساخته/اجرا نشده در sandbox (بدون docker)؛ فقط مرجع.

## 🚫 Out of Scope (خارج از محدوده)
- موارد خارج از همین تسک؛ به تسک مربوطه مراجعه کنید.

## 🧪 Test Plan (استراتژی تست)
- **CI:** n/a (کتابخانهٔ Docker در GitHub Actions نیست در این فاز).
- **UI:** n/a.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] Dockerfile syntax-valid؛ مستندسازی کامل و صادق (تست‌شده/تست‌نشده مشخص شود).

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
- **Test Results:**
- **Notes / Risks:**
