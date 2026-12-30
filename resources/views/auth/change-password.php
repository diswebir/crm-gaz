<div class="page-head"><h1>تغییر رمز عبور</h1></div>
<div class="card" style="max-width:520px">
  <form method="post" action="<?= e(url('/change-password')) ?>">
    <?= \App\Core\Csrf::field() ?>
    <div class="form-grid">
      <div class="field span-2">
        <label for="current_password">رمز عبور فعلی</label>
        <input class="input" type="password" id="current_password" name="current_password" required autocomplete="current-password" dir="ltr" style="text-align:left">
      </div>
      <div class="field span-2">
        <label for="new_password">رمز عبور جدید <span class="muted small">(حداقل ۸ کاراکتر)</span></label>
        <input class="input" type="password" id="new_password" name="new_password" required minlength="8" autocomplete="new-password" dir="ltr" style="text-align:left">
      </div>
      <div class="field span-2">
        <label for="confirm_password">تکرار رمز عبور جدید</label>
        <input class="input" type="password" id="confirm_password" name="confirm_password" required minlength="8" autocomplete="new-password" dir="ltr" style="text-align:left">
      </div>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit">ذخیره رمز جدید</button>
    </div>
  </form>
</div>
