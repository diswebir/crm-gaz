<?php
/** @var array|null $staff */
/** @var array $roles  role_key => label */
/** @var string $action  'store' | 'update' */
use App\Core\Csrf;
$editing = $staff !== null;
$actionUrl = $editing ? url('/staff/' . $staff['id']) : url('/staff');
$val = fn(string $key, $default = '') => old($key, $editing ? ($staff[$key] ?? $default) : $default);
?>
<div class="page-head">
  <h1><?= $editing ? 'ویرایش کارمند' : 'کارمند جدید' ?></h1>
  <div class="actions"><a class="btn btn-ghost" href="<?= e(url('/staff')) ?>">بازگشت</a></div>
</div>

<form method="post" action="<?= e($actionUrl) ?>">
  <?= Csrf::field() ?>
  <div class="card" style="max-width:560px">
    <div class="form-grid" style="grid-template-columns:1fr">
      <div class="field">
        <label for="full_name">نام و نام خانوادگی <span style="color:var(--color-danger)">*</span></label>
        <input class="input" name="full_name" id="full_name" value="<?= e($val('full_name')) ?>" required autocomplete="name">
      </div>
      <div class="field">
        <label for="username">نام کاربری <span class="muted small">(انگلیسی — بدون فاصله)</span></label>
        <input class="input" name="username" id="username" value="<?= e($val('username')) ?>" dir="ltr" style="text-align:left" required pattern="[a-zA-Z][a-zA-Z0-9_\-]{2,79}" autocomplete="off" <?= $editing ? 'readonly' : '' ?>>
      </div>
      <div class="field">
        <label for="phone">موبایل</label>
        <input class="input" name="phone" id="phone" value="<?= e($val('phone')) ?>" dir="ltr" style="text-align:left" inputmode="numeric" placeholder="09121234567">
      </div>
      <div class="field">
        <label for="role">نقش</label>
        <select class="input" name="role" id="role">
          <?php foreach ($roles as $key => $label): ?><option value="<?= e($key) ?>" <?= $val('role', 'sales_rep') === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
      </div>
      <?php if (!$editing): ?>
      <div class="field">
        <label for="password">رمز عبور اولیه <span class="muted small">(حداقل ۸ کاراکتر — اختیاری؛ خالی بگذارید تا رمز موقت ساخته و یک‌بار نمایش داده شود)</span></label>
        <input class="input" type="password" name="password" id="password" minlength="8" dir="ltr" style="text-align:left" autocomplete="new-password">
      </div>
      <?php endif; ?>
      <?php if ($editing): ?>
      <div class="field">
        <label class="checkbox-row"><input type="checkbox" name="is_active" value="1" <?= (int)$val('is_active', '1') === 1 ? 'checked' : '' ?>> حساب فعال است</label>
        <span class="hint">برای غیرفعال‌سازی همراه با تخصیص مجدد مشتریان از دکمهٔ «غیرفعال‌سازی ایمن» در فهرست کارکنان استفاده کنید.</span>
      </div>
      <?php endif; ?>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit"><?= $editing ? 'ذخیره تغییرات' : 'ایجاد کارمند' ?></button>
      <a class="btn btn-ghost" href="<?= e(url('/staff')) ?>">انصراف</a>
    </div>
  </div>
</form>
