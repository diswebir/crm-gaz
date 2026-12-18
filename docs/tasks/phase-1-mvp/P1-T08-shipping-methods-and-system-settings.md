---
id: P1-T08
title: Shipping Methods & System Settings
phase: 1
priority: Medium
status: DONE
dependencies: [P1-T04, P1-T05]
persona: Backend Agent
req_ref: [FR-00, FR-15, FR-16]
---

## 🎯 Goal (هدف تسک)
پیاده‌سازی مدیریت روش‌های ارسال (`FR-16`)، صفحه کامل تنظیمات سیستم برای مدیرکل (ویرایش وایت‌لیبل/لوگو، واحد پول، تنظیمات فاکتور و عرض چاپ حرارتی، پالت رنگی و تم پیش‌فرض) و صفحه پروفایل شخصی کاربر (تغییر رمز عبور و تم شخصی).

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- **Shipping Methods (`FR-16`):**
  - `app/Repositories/ShippingMethodRepository.php`: List all non-deleted (ordered by `sort_order ASC, id ASC`), list active, `findById()`, `create()`, `update()`, `softDelete()`.
  - `app/Services/ShippingMethodService.php`: CRUD + validation (name required, `default_fee >= 0`, `sort_order` int, `is_active` bool) + `audit_logs`.
  - `app/Controllers/ShippingMethodController.php`: `GET /shipping-methods`, `POST /shipping-methods`, `POST /shipping-methods/{id}`, `POST /shipping-methods/{id}/toggle`, `POST /shipping-methods/{id}/delete` (all gated by `shipping.manage`).
  - `app/Views/shipping/index.php`: Clean inline/modal CRUD table seeded with the 5 default methods (تحویل حضوری، پیک موتوری، پست پیشتاز، تیپاکس، باربری).
- **System Settings (`FR-00` post-install editing):**
  - `app/Controllers/SettingsController.php`: `GET /settings`, `POST /settings/branding`, `POST /settings/invoice`, `POST /settings/appearance` (all gated by `settings.manage` — `super_admin` only).
  - Tabs in `app/Views/settings/index.php`:
    1. **برندینگ و وایت‌لیبل:** Brand name, tagline, contact phone/email/address, upload/replace/remove light logo, dark logo, favicon (using `Upload` validation; cleans up old branding file safely on replace).
    2. **مالی و فاکتور:** Currency (`IRT` تومان / `IRR` ریال — with clear Persian note explaining existing invoices keep their recorded currency), invoice prefix (`INV`), proforma prefix (`PRF`), default thermal paper width (`80mm` / `58mm`), invoice header & footer text.
    3. **ظاهر و تم:** Default palette (5 themes with visual swatches & live preview) + default mode (`light` / `dark` / `system`).
    4. **وضعیت سیستم (فقط‌خواندنی):** PHP version, DB driver/version, installed extensions status, storage writability, lock status, `BASE_PATH`, Cron Job ready command snippet (for Phase 2).
  - Every settings change is recorded in `audit_logs` (`settings.updated`).
- **User Profile (`FR-15`):**
  - Extend `ProfileController.php`: `GET /profile`, `POST /profile/password` (verifies `current_password`, enforces min 8 chars, updates `password_hash`, logs `auth.password_changed`), `POST /profile/appearance` (updates personal `theme_mode` & optional `theme_palette` override or "پیروی از پیش‌فرض سیستم").
  - `app/Views/profile/index.php`.

## 🚫 Out of Scope (خارج از محدوده)
- No AI settings (`FR-05` deferred) — do NOT render dead AI tabs.
- No Telegram/Bale bot settings UI (Phase 2 `FR-17`).
- No Backup UI (Phase 2 `ENH-06`).

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:**
  - `SettingServiceTest`: Encrypted vs plain `get()`/`set()` round-trip (verifies `is_encrypted = 1` stores ciphertext via `Crypto` and returns plaintext on `get()`).
- **Integration / API & Security Tests:**
  - `ShippingMethodTest`: Create, update fee, deactivate, soft delete; `sales_rep` gets `403`.
  - `SettingsRbacTest`: `super_admin` can update branding, invoice settings (including thermal width `58`/`80`), and appearance; `sales_manager` and `sales_rep` get `403` on all `/settings*` routes.
  - `SettingsValidationTest`: Rejects invalid currency code, invalid thermal width (`120`), invalid theme palette, and fake PHP image upload.
  - `ProfileTest`: Rejects wrong current password; updates password cleanly and logs in with new password; personal theme override persists.
- **UI / E2E / Manual Checks:**
  - Switch palette in Settings, confirm sidebar/buttons update live; replace logo, confirm topbar logo updates via `/media/branding/...`; check shipping methods table in RTL.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [x] مدیرکل و مدیر فروش بتوانند روش‌های ارسال را مدیریت کنند (با ۵ روش پیش‌فرض سیدشده و حذف نرم).
- [x] تنها مدیرکل به `/settings` دسترسی داشته باشد و تمام تنظیمات وایت‌لیبل، ارز، فاکتور و تم پیش‌فرض قابل ویرایش و ثبت در `audit_logs` باشند.
- [x] هر کاربر بتواند رمز عبور خود و ترجیح ظاهری (روشن/تیره/پالت) را در `/profile` تغییر دهد.
- [x] هیچ تب یا دکمه نمایشی/غیرفعال برای AI یا قابلیت‌های فاز ۲ در صفحه تنظیمات نباشد.
- [x] تمام تست‌های جدید و قبلی پاس شوند؛ بدون `// TODO` یا placeholder.
- [x] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روزرسانی شوند.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** `app/Repositories/ShippingMethodRepository.php`, `app/Services/ShippingMethodService.php`, `app/Controllers/{ShippingMethodController,SettingsController}.php`, `app/Views/shipping/index.php`, `app/Views/settings/index.php`, `app/bootstrap.php`, `app/routes.php`, `tests/Integration/ShippingSettingsProfileTest.php` (alongside `ProfileController` & `app/Views/profile/index.php`).
- **Test Results:** `php -l` passed on all modified/created files; `php tests/run.php` -> `58 passed, 0 failed, 58 total | Assertions: 614`.
- **Notes / Risks:** Branding file replacement/removal verifies strict 32-hex filename regex and `realpath` containment inside `storage/uploads/branding` before unlinking. Settings screen exposes only the 4 active MVP tabs (branding, invoice, appearance, system status) with zero AI/Phase 2 placeholder tabs.
