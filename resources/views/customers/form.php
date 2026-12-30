<?php
/** @var array|null $customer */
/** @var array $channelLabels */
/** @var array $assignable */
use App\Core\Csrf;
use App\Support\Jalali;
use App\Core\Rbac;
$editing = $customer !== null;
$action = $editing ? url('/customers/' . $customer['id']) : url('/customers');
$val = function (string $key, $default = '') use ($customer) {
    $o = old($key);
    if ($o !== '') { return $o; }
    if ($customer === null) { return $default; }
    return $customer[$key] ?? $default;
};
$birthJalali = '';
if ($editing && $customer['birth_date']) {
    $info = Jalali::birthInfo($customer['birth_date']);
    $birthJalali = $info['slash'] ?? '';
}
$birthJalali = old('birth_date', $birthJalali);
?>
<div class="page-head">
  <h1><?= $editing ? 'ویرایش مشتری' : 'مشتری جدید' ?></h1>
  <div class="actions"><a class="btn btn-ghost" href="<?= e(url($editing ? '/customers/' . $customer['id'] : '/customers')) ?>">بازگشت</a></div>
</div>

<form method="post" action="<?= e($action) ?>">
  <?= Csrf::field() ?>
  <div class="card" style="max-width:880px">
    <div class="form-grid">
      <div class="field span-2">
        <label for="full_name">نام و نام خانوادگی <span style="color:var(--color-danger)">*</span></label>
        <input class="input" name="full_name" id="full_name" value="<?= e($val('full_name')) ?>" required placeholder="مثال: علی رضایی">
      </div>
      <div class="field">
        <label for="phone">موبایل <span style="color:var(--color-danger)">*</span></label>
        <input class="input" name="phone" id="phone" value="<?= e($val('phone')) ?>" required dir="ltr" style="text-align:left" placeholder="09121234567" inputmode="numeric">
      </div>
      <div class="field">
        <label for="phone2">موبایل دوم <span class="muted small">(اختیاری)</span></label>
        <input class="input" name="phone2" id="phone2" value="<?= e($val('phone2')) ?>" dir="ltr" style="text-align:left" inputmode="numeric">
      </div>
      <div class="field">
        <label for="national_id">کد ملی <span class="muted small">(۱۰ رقم)</span></label>
        <input class="input" name="national_id" id="national_id" value="<?= e($val('national_id')) ?>" dir="ltr" style="text-align:left" inputmode="numeric" maxlength="10">
      </div>
      <div class="field">
        <label for="birth_date">تاریخ تولد <span class="muted small">(جلالی)</span></label>
        <input class="input" name="birth_date" id="birth_date" value="<?= e($birthJalali) ?>" dir="ltr" style="text-align:left" placeholder="1375/05/12" inputmode="numeric">
      </div>
      <div class="field">
        <label for="city">شهر</label>
        <input class="input" name="city" id="city" value="<?= e($val('city')) ?>" placeholder="اصفهان">
      </div>
      <div class="field">
        <label for="channel">کانال فروش</label>
        <select class="input" name="channel" id="channel">
          <?php foreach ($channelLabels as $key => $label): ?><option value="<?= e($key) ?>" <?= $val('channel', 'in_person') === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="field span-2">
        <label for="address">آدرس</label>
        <input class="input" name="address" id="address" value="<?= e($val('address')) ?>" placeholder="خیابان … پلاک …">
      </div>
      <div class="field">
        <label for="shipping_pref">روش ارسال ترجیحی</label>
        <input class="input" name="shipping_pref" id="shipping_pref" value="<?= e($val('shipping_pref')) ?>" placeholder="مثال: تیپاکس">
      </div>
      <?php if ($assignable): ?>
      <div class="field">
        <label for="assigned_to">فروشندهٔ اختصاص‌داده</label>
        <select class="input" name="assigned_to" id="assigned_to">
          <?php foreach ($assignable as $u): ?><option value="<?= (int)$u['id'] ?>" <?= (int)$val('assigned_to', 0) === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['full_name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>
      <div class="field span-2">
        <label for="notes">یادداشت</label>
        <textarea class="input" name="notes" id="notes" rows="2" maxlength="500"><?= e($val('notes')) ?></textarea>
      </div>
      <?php if (!$editing): ?>
      <div class="field span-2">
        <label class="checkbox-row" style="color:var(--color-text-muted)">
          <input type="checkbox" name="duplicate_override" value="1">
          ثبت با آگاهی از تشابه (این موبایل/کد ملی قبلاً ثبت شده) — فقط برای مدیر فروش و مدیر ارشد فعال است
        </label>
      </div>
      <?php endif; ?>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit"><?= $editing ? 'ذخیره تغییرات' : 'ثبت مشتری' ?></button>
      <a class="btn btn-ghost" href="<?= e(url('/customers')) ?>">انصراف</a>
    </div>
  </div>
</form>
