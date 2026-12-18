<div class="space-y-6 max-w-5xl">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-ink">اتصال ربات بله و تلگرام</h1>
      <p class="text-xs text-ink-muted mt-1">ارسال اعلان‌های غیرهمزمان (بدون نیاز به پروکسی؛ پیام‌رسان بله به‌عنوان کانال اصلی توصیه می‌شود).</p>
    </div>
    <a href="<?= e(url('/system/jobs')) ?>" class="btn-secondary text-xs">مشاهده صف کارها</a>
  </div>

  <form method="post" action="<?= e(url('/integrations/bots')) ?>" class="grid grid-cols-1 lg:grid-cols-2 gap-5">
    <?= csrf_field() ?>
    <!-- Bale -->
    <div class="card card-body space-y-3 text-xs">
      <div class="flex items-center justify-between">
        <h2 class="font-bold text-sm text-ink">ربات پیام‌رسان بله (اصلی)</h2>
        <label class="inline-flex items-center gap-1.5 cursor-pointer">
          <input type="checkbox" name="bale_enabled" value="1" <?= !empty($cfg['bale']['enabled']) ? 'checked' : '' ?>>
          <span>فعال</span>
        </label>
      </div>
      <div>
        <label class="label">توکن ربات <?= !empty($cfg['bale']['has_token']) ? '<span class="text-emerald-600">(ذخیره شده — برای تغییر وارد کنید)</span>' : '' ?></label>
        <input name="bale_token" type="password" dir="ltr" autocomplete="new-password" placeholder="123456:ABCDEF..." class="input font-mono text-xs">
      </div>
      <div>
        <label class="label">شناسه چت / کانال (Chat ID)</label>
        <input name="bale_chat_id" dir="ltr" value="<?= e($cfg['bale']['chat_id']) ?>" placeholder="مثال: 109876543" class="input font-mono text-xs">
      </div>
      <div>
        <label class="label">آدرس پایه API (HTTPS)</label>
        <input name="bale_base_url" dir="ltr" value="<?= e($cfg['bale']['base_url']) ?>" class="input font-mono text-xs">
      </div>
    </div>

    <!-- Telegram -->
    <div class="card card-body space-y-3 text-xs">
      <div class="flex items-center justify-between">
        <h2 class="font-bold text-sm text-ink">ربات تلگرام (اتصال مستقیم)</h2>
        <label class="inline-flex items-center gap-1.5 cursor-pointer">
          <input type="checkbox" name="telegram_enabled" value="1" <?= !empty($cfg['telegram']['enabled']) ? 'checked' : '' ?>>
          <span>فعال</span>
        </label>
      </div>
      <div>
        <label class="label">توکن ربات <?= !empty($cfg['telegram']['has_token']) ? '<span class="text-emerald-600">(ذخیره شده — برای تغییر وارد کنید)</span>' : '' ?></label>
        <input name="telegram_token" type="password" dir="ltr" autocomplete="new-password" placeholder="123456:ABCDEF..." class="input font-mono text-xs">
      </div>
      <div>
        <label class="label">شناسه چت / کانال (Chat ID)</label>
        <input name="telegram_chat_id" dir="ltr" value="<?= e($cfg['telegram']['chat_id']) ?>" placeholder="مثال: -100123456789" class="input font-mono text-xs">
      </div>
      <div>
        <label class="label">آدرس پایه API (اختیاری / HTTPS)</label>
        <input name="telegram_base_url" dir="ltr" value="<?= e($cfg['telegram']['base_url']) ?>" class="input font-mono text-xs">
      </div>
    </div>

    <div class="lg:col-span-2 flex justify-end">
      <button type="submit" class="btn-primary text-xs">ذخیره تنظیمات ربات‌ها</button>
    </div>
  </form>

  <div class="card card-body flex flex-wrap items-center justify-between gap-3 text-xs">
    <span class="font-semibold text-ink">ارسال پیام آزمایشی:</span>
    <div class="flex items-center gap-2">
      <form method="post" action="<?= e(url('/integrations/bots/test')) ?>">
        <?= csrf_field() ?><input type="hidden" name="provider" value="bale">
        <button type="submit" class="btn-secondary text-xs"><?= icon('send', 'w-3.5 h-3.5') ?> تست بله</button>
      </form>
      <form method="post" action="<?= e(url('/integrations/bots/test')) ?>">
        <?= csrf_field() ?><input type="hidden" name="provider" value="telegram">
        <button type="submit" class="btn-secondary text-xs"><?= icon('send', 'w-3.5 h-3.5') ?> تست تلگرام</button>
      </form>
    </div>
  </div>

  <div class="card card-body space-y-2 text-xs">
    <div class="font-bold text-ink">دستور Cron Job در cPanel (بدون SSH)</div>
    <code dir="ltr" class="block rounded-xl bg-surface-muted p-3 font-mono text-[11px] overflow-x-auto"><?= e($cronSnippet) ?></code>
  </div>

  <div class="card overflow-hidden">
    <div class="card-header"><h2 class="font-bold text-sm text-ink">گزارش ارسال‌های اخیر ربات</h2></div>
    <div class="overflow-x-auto">
      <table class="data-table text-xs">
        <thead><tr><th>زمان</th><th>سرویس</th><th>رویداد</th><th>گیرنده</th><th>وضعیت</th><th>جزئیات</th></tr></thead>
        <tbody>
          <?php if (empty($logs)): ?>
            <tr><td colspan="6" class="text-center py-6 text-ink-muted">هنوز پیامی ثبت نشده است.</td></tr>
          <?php else: ?>
            <?php foreach ($logs as $l): ?>
              <tr>
                <td class="num text-ink-muted"><?= e(jdate($l['created_at'], 'Y/m/d H:i')) ?></td>
                <td><?= $l['provider'] === 'telegram' ? 'تلگرام' : 'بله' ?></td>
                <td class="font-mono" dir="ltr"><?= e($l['event_type']) ?></td>
                <td class="font-mono" dir="ltr"><?= e($l['chat_id']) ?></td>
                <td><span class="<?= $l['status'] === 'sent' ? 'badge-success' : 'badge-danger' ?>"><?= $l['status'] === 'sent' ? 'ارسال شد' : 'ناموفق' ?></span></td>
                <td class="text-ink-muted max-w-xs truncate"><?= e($l['error_message'] ?: $l['message_preview'] ?: '—') ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
