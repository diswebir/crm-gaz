<div class="card">
  <h2 class="card-title">① بررسی پیش‌نیازهای سیستم</h2>
  <?php foreach ($checks as $c): ?>
    <div class="health-row">
      <div><b><?= e($c['label']) ?></b><div class="muted small" dir="ltr" style="text-align:right"><?= e($c['detail']) ?></div></div>
      <div class="<?= $c['ok'] ? 'health-ok' : ($c['blocker'] ? 'health-fail' : 'health-warn') ?>"><?= $c['ok'] ? '✓' : ($c['blocker'] ? '✗ لازم' : '! اختیاری') ?></div>
    </div>
  <?php endforeach; ?>

  <?php if ($hasBlockers): ?>
    <div class="alert alert-error" style="margin-top:12px">برخی پیش‌نیازهای «لازم» برآورده نشده‌اند؛ آن‌ها را برطرف کنید و صفحه را تازه‌سازی کنید. برای فعال‌سازی افزونه‌ها از بخش <b>Select PHP Version / MultiPHP INI Editor</b> در cPanel استفاده کنید.</div>
  <?php else: ?>
    <h2 class="card-title" style="margin-top:18px">② اتصال به دیتابیس MySQL</h2>
    <p class="muted small">از قبل یک دیتابیس و کاربر در <b>MySQL® Databases</b> cPanel بسازید (نام دیتابیس معمولاً با پیشوند <code>cpaneluser_</code> ساخته می‌شود) و اطلاعات را اینجا وارد کنید؛ نصب جداول به‌طور خودکار انجام می‌شود.</p>
    <form method="post" action="<?= e(url('/setup/database')) ?>">
      <?= \App\Core\Csrf::field() ?>
      <div class="form-grid">
        <div class="field">
          <label for="db_host">میزبان</label>
          <input class="input" name="db_host" id="db_host" value="<?= e(old('db_host', 'localhost')) ?>" required dir="ltr" style="text-align:left">
        </div>
        <div class="field">
          <label for="db_port">پورت</label>
          <input class="input" name="db_port" id="db_port" value="<?= e(old('db_port', '3306')) ?>" required dir="ltr" style="text-align:left" inputmode="numeric">
        </div>
        <div class="field">
          <label for="db_name">نام دیتابیس</label>
          <input class="input" name="db_name" id="db_name" value="<?= e(old('db_name')) ?>" required dir="ltr" style="text-align:left" placeholder="مثال: cpaneluser_gazcrm">
        </div>
        <div class="field">
          <label for="db_user">کاربر دیتابیس</label>
          <input class="input" name="db_user" id="db_user" value="<?= e(old('db_user')) ?>" required dir="ltr" style="text-align:left" autocomplete="off">
        </div>
        <div class="field span-2">
          <label for="db_pass">رمز عبور دیتابیس</label>
          <input class="input" type="password" name="db_pass" id="db_pass" dir="ltr" style="text-align:left" autocomplete="off">
        </div>
      </div>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit">ادامه نصب (ساخت جداول)</button>
      </div>
    </form>
  <?php endif; ?>
</div>
