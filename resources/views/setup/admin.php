<div class="card">
  <h2 class="card-title">مدیر ارشد سیستم</h2>
  <p class="muted small">این حساب کامل‌ترین دسترسی را دارد؛ پس از نصب می‌توانید کارکنان دیگر را با نقش‌های محدودتر تعریف کنید.</p>
  <form method="post" action="<?= e(url('/setup/admin')) ?>">
    <?= \App\Core\Csrf::field() ?>
    <div class="form-grid">
      <div class="field span-2">
        <label for="full_name">نام و نام خانوادگی</label>
        <input class="input" name="full_name" id="full_name" value="<?= e(old('full_name')) ?>" required autocomplete="name" placeholder="مثال: علی رضایی">
      </div>
      <div class="field">
        <label for="username">نام کاربری <span class="muted small">(انگلیسی)</span></label>
        <input class="input" name="username" id="username" value="<?= e(old('username', 'admin')) ?>" required dir="ltr" style="text-align:left" pattern="[a-zA-Z][a-zA-Z0-9_\-]{2,79}" placeholder="admin" autocomplete="username">
      </div>
      <div class="field">
        <label for="phone">موبایل <span class="muted small">(اختیاری)</span></label>
        <input class="input" name="phone" id="phone" value="<?= e(old('phone')) ?>" dir="ltr" style="text-align:left" inputmode="numeric" placeholder="09121234567">
      </div>
      <div class="field">
        <label for="password">رمز عبور <span class="muted small">(حداقل ۸ کاراکتر)</span></label>
        <input class="input" type="password" name="password" id="password" required minlength="8" dir="ltr" style="text-align:left" autocomplete="new-password">
      </div>
      <div class="field">
        <label for="password_confirm">تکرار رمز عبور</label>
        <input class="input" type="password" name="password_confirm" id="password_confirm" required minlength="8" dir="ltr" style="text-align:left" autocomplete="new-password">
      </div>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit">ادامه ← وایت‌لیبل</button>
    </div>
  </form>
</div>
