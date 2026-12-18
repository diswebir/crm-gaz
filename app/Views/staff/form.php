<?php
$isEdit = $member !== null;
$action = $isEdit ? url('/staff/' . (int) $member['id']) : url('/staff');
$selectedRole = (int) old('role_id', $isEdit ? (int) $member['role_id'] : 0);
$isActive = (int) old('is_active', $isEdit ? (int) $member['is_active'] : 1);
$isSelf = $isEdit && (int) $member['id'] === (int) ($currentUser['id'] ?? 0);
?>
<div class="space-y-5 max-w-2xl">
  <div class="flex items-center justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-ink"><?= $isEdit ? 'ویرایش کارمند' : 'افزودن کارمند جدید' ?></h1>
      <p class="text-xs text-ink-muted mt-1"><?= $isEdit ? e($member['full_name']) : 'مشخصات و نقش کارشناس جدید را وارد کنید.' ?></p>
    </div>
    <a href="<?= e(url('/staff')) ?>" class="btn-secondary">بازگشت</a>
  </div>

  <form method="post" action="<?= e($action) ?>" class="card card-body space-y-4">
    <?= csrf_field() ?>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div>
        <label class="label" for="full_name">نام و نام خانوادگی *</label>
        <input id="full_name" name="full_name" type="text" required value="<?= e(old('full_name', $member['full_name'] ?? '')) ?>" class="input <?= has_error('full_name') ? 'input-error' : '' ?>">
        <?= field_error('full_name') ?>
      </div>
      <div>
        <label class="label" for="username">نام کاربری (انگلیسی) *</label>
        <input id="username" name="username" type="text" dir="ltr" required value="<?= e(old('username', $member['username'] ?? '')) ?>" class="input <?= has_error('username') ? 'input-error' : '' ?>">
        <?= field_error('username') ?>
      </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div>
        <label class="label" for="email">ایمیل (اختیاری)</label>
        <input id="email" name="email" type="email" dir="ltr" value="<?= e(old('email', $member['email'] ?? '')) ?>" class="input <?= has_error('email') ? 'input-error' : '' ?>">
        <?= field_error('email') ?>
      </div>
      <div>
        <label class="label" for="phone">شماره موبایل (اختیاری)</label>
        <input id="phone" name="phone" type="tel" dir="ltr" value="<?= e(old('phone', $member['phone'] ?? '')) ?>" class="input num <?= has_error('phone') ? 'input-error' : '' ?>" placeholder="09123456789">
        <?= field_error('phone') ?>
      </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div>
        <label class="label" for="role_id">نقش کاربری *</label>
        <select id="role_id" name="role_id" class="select <?= has_error('role_id') ? 'input-error' : '' ?>" <?= $isSelf ? 'disabled' : '' ?>>
          <?php foreach ($roles as $r): ?>
            <option value="<?= e((string) $r['id']) ?>" <?= $selectedRole === (int) $r['id'] ? 'selected' : '' ?>><?= e($r['name_fa']) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if ($isSelf): ?>
          <input type="hidden" name="role_id" value="<?= e((string) $member['role_id']) ?>">
        <?php endif; ?>
        <?= field_error('role_id') ?>
      </div>
      <div>
        <label class="label" for="is_active">وضعیت حساب</label>
        <select id="is_active" name="is_active" class="select" <?= $isSelf ? 'disabled' : '' ?>>
          <option value="1" <?= $isActive === 1 ? 'selected' : '' ?>>فعال</option>
          <option value="0" <?= $isActive === 0 ? 'selected' : '' ?>>غیرفعال</option>
        </select>
        <?php if ($isSelf): ?>
          <input type="hidden" name="is_active" value="1">
        <?php endif; ?>
      </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2 border-t border-line">
      <div>
        <label class="label" for="password"><?= $isEdit ? 'رمز عبور جدید (اختیاری)' : 'رمز عبور (حداقل ۸ کاراکتر) *' ?></label>
        <input id="password" name="password" type="password" dir="ltr" <?= $isEdit ? '' : 'required' ?> minlength="8" autocomplete="new-password" class="input <?= has_error('password') ? 'input-error' : '' ?>">
        <?= field_error('password') ?>
      </div>
      <div>
        <label class="label" for="password_confirmation">تکرار رمز عبور</label>
        <input id="password_confirmation" name="password_confirmation" type="password" dir="ltr" <?= $isEdit ? '' : 'required' ?> minlength="8" autocomplete="new-password" class="input">
      </div>
    </div>

    <div class="flex items-center justify-end gap-2 pt-3 border-t border-line">
      <a href="<?= e(url('/staff')) ?>" class="btn-secondary">انصراف</a>
      <button type="submit" class="btn-primary"><?= $isEdit ? 'ذخیره تغییرات' : 'ایجاد کارمند' ?></button>
    </div>
  </form>
</div>
