<div class="space-y-6">
  <div>
    <h2 class="text-lg font-bold text-ink">مرحله ۱: بررسی پیش‌نیازهای سرور و اتصال دیتابیس</h2>
    <p class="text-xs text-ink-muted mt-1">ابتدا سازگاری هاست cPanel بررسی می‌شود و سپس اطلاعات دیتابیس MySQL را وارد کنید.</p>
  </div>

  <!-- Server Requirements -->
  <div class="rounded-xl border border-line bg-surface-muted/40 p-4 space-y-3">
    <div class="flex items-center justify-between text-xs">
      <span class="font-semibold text-ink">نسخه PHP (حداقل ۸.۱)</span>
      <span class="<?= $envCheck['php_ok'] ? 'badge-success' : 'badge-danger' ?> num" dir="ltr">
        <?= e($envCheck['php_version']) ?>
      </span>
    </div>

    <div>
      <div class="text-xs font-semibold text-ink mb-2">افزونه‌های الزامی PHP</div>
      <div class="flex flex-wrap gap-1.5">
        <?php foreach ($envCheck['required_extensions'] as $ext => $ok): ?>
          <span class="<?= $ok ? 'badge-success' : 'badge-danger' ?>" dir="ltr"><?= e($ext) ?></span>
        <?php endforeach; ?>
      </div>
    </div>

    <div>
      <div class="text-xs font-semibold text-ink mb-2">افزونه‌های پیشنهادی (برای اکسل، بات و...)</div>
      <div class="flex flex-wrap gap-1.5">
        <?php foreach ($envCheck['recommended_extensions'] as $ext => $ok): ?>
          <span class="<?= $ok ? 'badge-info' : 'badge-warning' ?>" dir="ltr"><?= e($ext) ?></span>
        <?php endforeach; ?>
      </div>
    </div>

    <div>
      <div class="text-xs font-semibold text-ink mb-2">دسترسی نوشتن پوشه‌ها</div>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 text-xs">
        <?php foreach ($envCheck['writable_dirs'] as $rel => $ok): ?>
          <div class="flex items-center justify-between rounded-lg bg-surface px-3 py-1.5 border border-line">
            <span class="text-ink-muted truncate" dir="ltr"><?= e($rel) ?></span>
            <span class="<?= $ok ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600' ?> font-medium">
              <?= $ok ? 'قابل نوشتن' : 'خطا' ?>
            </span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="flex items-center justify-between text-xs pt-1 border-t border-line">
      <span class="text-ink-muted">فایل‌های امنیتی <code dir="ltr">.htaccess</code></span>
      <span class="<?= $envCheck['htaccess_ok'] ? 'badge-success' : 'badge-warning' ?>">
        <?= $envCheck['htaccess_ok'] ? 'موجود و فعال' : 'ناقص — بررسی کنید' ?>
      </span>
    </div>
  </div>

  <?php if (!empty($hasEnvFile)): ?>
  <div class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-xs text-sky-900 dark:border-sky-900/60 dark:bg-sky-950/60 dark:text-sky-200">
    فایل <code dir="ltr">.env</code> شناسایی شد و مقادیر آن به‌عنوان پیش‌فرض بارگذاری شده‌اند.
  </div>
  <?php endif; ?>

  <form method="post" action="<?= e(url('/install/step/1')) ?>" class="space-y-4">
    <?= csrf_field() ?>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
      <div class="sm:col-span-2">
        <label class="label" for="db_host">آدرس سرور MySQL (Host)</label>
        <input id="db_host" name="host" type="text" dir="ltr" required value="<?= e(old('host', $dbForm['host'])) ?>" class="input <?= has_error('host') ? 'input-error' : '' ?>" placeholder="localhost">
        <?= field_error('host') ?>
      </div>
      <div>
        <label class="label" for="db_port">پورت</label>
        <input id="db_port" name="port" type="text" dir="ltr" required value="<?= e(old('port', $dbForm['port'])) ?>" class="input num <?= has_error('port') ? 'input-error' : '' ?>" placeholder="3306">
        <?= field_error('port') ?>
      </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div>
        <label class="label" for="db_name">نام دیتابیس</label>
        <input id="db_name" name="database" type="text" dir="ltr" required value="<?= e(old('database', $dbForm['database'])) ?>" class="input <?= has_error('database') ? 'input-error' : '' ?>" placeholder="cpaneluser_crmgaz">
        <?= field_error('database') ?>
      </div>
      <div>
        <label class="label" for="db_user">نام کاربری دیتابیس</label>
        <input id="db_user" name="username" type="text" dir="ltr" required value="<?= e(old('username', $dbForm['username'])) ?>" class="input <?= has_error('username') ? 'input-error' : '' ?>" placeholder="cpaneluser_dbuser">
        <?= field_error('username') ?>
      </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div>
        <label class="label" for="db_pass">رمز عبور دیتابیس</label>
        <input id="db_pass" name="password" type="password" dir="ltr" autocomplete="off" class="input" placeholder="<?= !empty($dbForm['has_saved_password']) ? '•••••••• (ذخیره شده — برای تغییر وارد کنید)' : '' ?>">
      </div>
      <div>
        <label class="label" for="base_path">مسیر نصب (اختیاری — برای زیرپوشه)</label>
        <input id="base_path" name="base_path" type="text" dir="ltr" value="<?= e(old('base_path', $basePath)) ?>" class="input" placeholder="خالی برای ساب‌دامین یا /crm">
      </div>
    </div>

    <div class="flex items-center justify-end pt-3 border-t border-line">
      <button type="submit" class="btn-primary" <?= !$envCheck['passed'] ? 'disabled' : '' ?>>
        <span>تست اتصال و مرحله بعد</span>
        <?= icon('arrow-left', 'w-4 h-4') ?>
      </button>
    </div>
  </form>
</div>
