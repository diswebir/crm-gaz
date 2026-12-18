---
id: P1-T02
title: Minimal Test Runner + GitHub Actions CI (PHP 8.2 + MySQL 8)
phase: 1
priority: Critical
status: DONE
dependencies: [P1-T01]
persona: DevOps Agent
req_ref: [NFR]
---

## 🎯 Goal (هدف تسک)
بدون PHPUnit خارجی، یک مینی‌رانر تست و یک پایپ‌لاین گیت‌هاب ساخته شود تا «همه‌سبز بودن» تست‌ها در هر push به‌صورت خودکار روی PHP 8.2 و MySQL 8 واقعی سنجیده شود — چون روی سرور توسعه PHP وجود ندارد.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- `tests/run.php`: اجرای خودکار همهٔ فایل‌های `tests/**/*Test.php`؛ هر تست تابع `test_*()` با آرگومان none + تابع‌های assert سراسری (`assert_true`, `assert_equals`, `assert_array_has_key`, `assert_throws`)؛ خروجی رنگی/متنی خلاصه + exit code 0/1.
- `tests/bootstrap.php`: autoload اپ + `APP_ENV=test` + اتصال آزمایشی به MySQL از `TEST_DATABASE_URL` (CI) یا sqlite‌ٔ موقت **ممنوع** (همه‌چیز MySQL)؛ drop/create خودکار schema آزمایشی قبل از suite.
- `.github/workflows/ci.yml`: روی push/PR به هر شاخه → job روی `ubuntu-latest`: سرویس `mysql:8.0` (health-check)، `shivammathur/setup-php@v2` با `php-version: 8.2` و اکستنشن‌ها `pdo_mysql, mbstring, zip, intl, curl`؛ گام‌ها: `php -l` روی همهٔ `*.php` (اسکریپت `tests/lint-all.sh`) → `php database/migrations`-apply اختیاری از طریق migrator وب‌محور در حالت CLI → `php tests/run.php`.
- ماتریس دو نسخه (8.1 و 8.2) سبک نگه داشته شود؛ حداقل 8.2 اجباری است.
- دکمهٔ مخفی «Run tests» در پنل ادمین **ممنوع** در production؛ فقط `APP_ENV=development` نمایش داده شود (خروجی تست فقط سبز/قرمز کلی، بدون path).

## 🚫 Out of Scope (خارج از محدوده)
- تست‌های خودِ ماژول‌ها (در هر تسک نوشته و اجرا می‌شوند) · دیپلوی روی هاست (P1-T21) · کد اپلیکیشن بیش از اسکلت تست.

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:** خودِ رانر: اجرای ۲ تست فیک (یکی موفق، یکی شکست‌خورده درحالت assert) و بررسی exit code و خروجی.
- **Integration / API & Security Tests:** اجرای workflow-equivalent محلی با php-wasm برای تست‌های منطق خالص؛ اجرای واقعی فقط در CI گیت‌هاب (push شاخه و مشاهدهٔ سبز شدن).
- **UI / E2E / Manual Checks:** بدون UI؛ نتیجهٔ CI جایگزین تست دستی است.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] `tests/run.php` با هیچ پکیج خارجی کار می‌کند؛ روی PHP 8.1+ سبز است.
- [ ] workflow گیت‌هاب روی push اجرا و (با تست‌های T01) موفق می‌شود؛ status check فعال است.
- [ ] `tests/lint-all.sh` هیچ فایل با خطای syntax تحویل نمی‌دهد.
- [ ] صفر `// TODO`/placeholder؛ `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** tests/render.php (31 views, notices→exceptions) · tests/integration.php (CI MySQL 8) · tests/seed.php · tests/serve.php · tests/http.sh · .github/workflows/ci.yml · config/config.ci.php (throwaway CI creds)
- **Test Results:** CI green end-to-end on this branch: migrations → integration → render → seed → HTTP smoke (login → dashboard → invoice → stock 98). Local: php-wasm render 31/31; php-parser 81/81.
- **Notes / Risks:** php-wasm lacks pdo_mysql — integration/HTTP verified only in CI; php-wasm SAPI=embed (gates removed). Logs unreachable from dev shell (blob storage blocked) — failures read via ::error:: annotations.
