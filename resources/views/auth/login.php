<div class="card">
  <form method="post" action="<?= e(url('/login')) ?>" autocomplete="on">
    <?= \App\Core\Csrf::field() ?>
    <div class="field" style="margin-bottom:14px">
      <label for="username">نام کاربری</label>
      <input class="input" type="text" id="username" name="username" value="<?= e(old('username')) ?>" required autofocus autocapitalize="off" autocomplete="username" spellcheck="false" placeholder="مثال: admin" dir="ltr" style="text-align:left">
    </div>
    <div class="field" style="margin-bottom:6px">
      <label for="password">رمز عبور</label>
      <input class="input" type="password" id="password" name="password" required autocomplete="current-password" dir="ltr" style="text-align:left">
    </div>
    <button class="btn btn-primary btn-block" type="submit" style="margin-top:16px">ورود به سامانه</button>
  </form>
  <p class="muted small" style="margin:14px 0 0;text-align:center">فقط برای کارکنان مجاز کارخانه — ورود با نام کاربری تعریف‌شده توسط مدیر سیستم انجام می‌شود.</p>
</div>
