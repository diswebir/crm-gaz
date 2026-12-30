<?php
/** @var array $settings */
/** @var string $baleTokenMasked */
/** @var string $telegramTokenMasked */
/** @var int $pendingJobs */
use App\Core\Csrf;
use App\Support\Jalali;
$bool = static fn(string $k): bool => ($settings[$k] ?? '0') === '1';
$provider = $settings['bot_provider'] ?? 'bale';
$cronKey = trim((string)($settings['cron_key'] ?? ''));
?>
<div class="page-head">
  <h1>ربات اعلان‌ها <span class="muted small">بله اول — تلگرام اختیاری (FR-17 / ENH-04)</span></h1>
  <div class="actions"><a class="btn btn-ghost" href="<?= e(url('/settings')) ?>">بازگشت به تنظیمات</a></div>
</div>

<div class="dashboard-columns">
  <div>
    <form method="post" action="<?= e(url('/settings/bots')) ?>" class="card" style="margin-bottom:var(--space-4)">
      <?= Csrf::field() ?>
      <h2 class="card-title">اتصال به بله / تلگرام</h2>
      <label class="checkbox-row" style="margin:10px 0 14px"><input type="checkbox" name="bot_enabled" value="1"<?= $bool('bot_enabled') ? ' checked' : '' ?>> فعال‌سازی ربات (ارسال پیام اعلان)</label>

      <div class="form-grid">
        <div class="field">
          <label for="bot_provider">ارائه‌دهنده</label>
          <select class="input" name="bot_provider" id="bot_provider">
            <option value="bale"<?= $provider === 'bale' ? ' selected' : '' ?>>بله (bale.ai) — پیشنهاد اصلی</option>
            <option value="telegram"<?= $provider === 'telegram' ? ' selected' : '' ?>>تلگرام (اختیاری، با Base URL/پروکسی)</option>
          </select>
        </div>
        <div class="field">
          <label for="bot_chat_ids">شناسهٔ گفتگوها (chat_id)</label>
          <input class="input" type="text" name="bot_chat_ids" id="bot_chat_ids" dir="ltr" style="text-align:left" value="<?= e($settings['bot_chat_ids'] ?? '') ?>" placeholder="مثال: 123456789,987654321">
          <span class="hint">با کاما جدا کنید؛ برای شمارهٔ کاربر یا گروه مدیریتی.</span>
        </div>

        <div class="field span-2">
          <label for="bale_token">توکن بله</label>
          <input class="input" type="text" name="bale_token" id="bale_token" dir="ltr" style="text-align:left" autocomplete="new-password" value="<?= e($baleTokenMasked) ?>" placeholder="از @BotFather بله بگیرید">
          <span class="hint">مقدار فعلی فقط به‌صورت پنهان‌شده نمایش داده می‌شود؛ برای تغییر، توکن جدید وارد کنید (خالی = بدون تغییر).</span>
        </div>
        <div class="field">
          <label for="bale_base_url">Base URL بله</label>
          <input class="input" type="text" name="bale_base_url" id="bale_base_url" dir="ltr" style="text-align:left" value="<?= e($settings['bale_base_url'] ?? 'https://tapi.bale.ai') ?>">
        </div>

        <div class="field span-2">
          <label for="telegram_token">توکن تلگرام <span class="muted small">(اختیاری)</span></label>
          <input class="input" type="text" name="telegram_token" id="telegram_token" dir="ltr" style="text-align:left" autocomplete="new-password" value="<?= e($telegramTokenMasked) ?>" placeholder="123456:ABC-...">
        </div>
        <div class="field">
          <label for="telegram_base_url">Base URL تلگرام / پروکسی</label>
          <input class="input" type="text" name="telegram_base_url" id="telegram_base_url" dir="ltr" style="text-align:left" value="<?= e($settings['telegram_base_url'] ?? 'https://api.telegram.org') ?>">
        </div>
      </div>

      <h2 class="card-title" style="margin-top:16px">رویدادهای اعلان</h2>
      <label class="checkbox-row"><input type="checkbox" name="bot_notify_customer" value="1"<?= $bool('bot_notify_customer') ? ' checked' : '' ?>> ثبت مشتری جدید</label>
      <label class="checkbox-row"><input type="checkbox" name="bot_notify_invoice" value="1"<?= $bool('bot_notify_invoice') ? ' checked' : '' ?>> صدور فاکتور جدید</label>
      <label class="checkbox-row"><input type="checkbox" name="bot_notify_check_due" value="1"<?= $bool('bot_notify_check_due') ? ' checked' : '' ?>> سررسید نزدیک چک و قسط (روزانه — کران)</label>
      <label class="checkbox-row"><input type="checkbox" name="cron_backup" value="1"<?= $bool('cron_backup') ? ' checked' : '' ?>> بکاپ روزانه از کران (storage/backups — ۳ نسخهٔ آخر)</label>

      <div class="actions" style="margin-top:14px"><button class="btn btn-primary" type="submit">ذخیرهٔ تنظیمات</button></div>
    </form>

    <form method="post" action="<?= e(url('/settings/bots/test')) ?>" class="card">
      <?= Csrf::field() ?>
      <h2 class="card-title">تست اتصال</h2>
      <p class="muted small">یک پیام آزمایشی با تنظیماتِ <b>ذخیره‌شده</b> به همهٔ گفتگوها ارسال می‌کند.</p>
      <button class="btn btn-ghost" type="submit" style="margin-top:8px">📨 ارسال پیام آزمایشی</button>
    </form>
  </div>

  <div>
    <div class="card" style="margin-bottom:var(--space-4)">
      <h2 class="card-title">صف ارسال (jobs)</h2>
      <p class="muted small">پیام‌های خروجی ابتدا در دیتابیس در صف قرار می‌گیرند و بدون نیاز به daemon ارسال می‌شوند: با هر بازدید صفحه (۲ پیام) و با کران (هر بار تا ۲۰ پیام).</p>
      <div class="kpi-card" style="margin-top:10px"><div class="kpi-card__label">پیام‌های در انتظار</div><div class="kpi-card__value"><?= fa_digits($pendingJobs) ?></div></div>
      <p class="muted small" style="margin-top:8px">شکست ارسال → تلاش مجدد با backoff نمایی (۱، ۲، ۴، ۸، ۱۶ دقیقه؛ حداکثر ۵ تلاش) و سپس وضعیت «failed».</p>
    </div>

    <div class="card">
      <h2 class="card-title">کران (cron)</h2>
      <p class="muted small">در cPanel بخش Cron Jobs را باز کنید و این دستور را هر ۵ تا ۱۵ دقیقه قرار دهید:</p>
      <code dir="ltr" style="display:block;direction:ltr;text-align:left;background:#0001;padding:10px;border-radius:8px;margin:8px 0;overflow:auto;font-size:12px">wget -q -O /dev/null "https://YOUR-DOMAIN/cron/drain?key=<?= e($cronKey !== '' ? $cronKey : '…') ?>"</code>
      <div class="muted small" style="line-height:2">
        <div>کلید فعلی: <?php if ($cronKey !== ''): ?><code dir="ltr"><?= e($cronKey) ?></code><?php else: ?><em>تنظیم نشده — کران غیرفعال است</em><?php endif; ?></div>
      </div>
      <form method="post" action="<?= e(url('/settings/bots/cron-key')) ?>" style="margin-top:10px"><?= Csrf::field() ?>
        <button class="btn btn-ghost btn-sm" type="submit" data-confirm="کلید کران بازتولید شود؟ آدرس فعلی بلافاصله بی‌اعتبار می‌شود.">🔄 بازتولید کلید کران</button>
      </form>
      <p class="muted small" style="margin-top:10px">برای بکاپ زمان‌بندی‌شده، تیک «بکاپ روزانه از کران» را در فرم بالا فعال کنید — فایل SQL در <code dir="ltr">storage/backups</code> ذخیره و فقط ۳ نسخهٔ آخر نگه داشته می‌شود.</p>
    </div>
  </div>
</div>
