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
$ctype = $val('type', 'individual');
$contactPersons = [];
if ($editing && !empty($customer['contact_persons'])) {
    $decoded = json_decode((string)$customer['contact_persons'], true);
    if (is_array($decoded)) {
        $contactPersons = $decoded;
    }
}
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
        <label for="national_id">کد ملی <span class="muted small">(حقیقی: ۱۰ رقم — سازمانی: شناسهٔ ملی ۱۱ رقمی)</span></label>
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
      <div class="field">
        <label for="type">نوع مشتری</label>
        <select class="input" name="type" id="type">
          <option value="individual" <?= $ctype === 'individual' ? 'selected' : '' ?>>حقیقی</option>
          <option value="organization" <?= $ctype === 'organization' ? 'selected' : '' ?>>حقوقی / سازمانی (B2B)</option>
        </select>
      </div>
      <div class="field org-only" style="display:none">
        <label for="economic_code">کد اقتصادی</label>
        <input class="input" name="economic_code" id="economic_code" value="<?= e($val('economic_code')) ?>" dir="ltr" style="text-align:left" maxlength="50" placeholder="مثلاً 411123456789">
      </div>
      <div class="field org-only" style="display:none">
        <label for="registration_no">شماره ثبت</label>
        <input class="input" name="registration_no" id="registration_no" value="<?= e($val('registration_no')) ?>" dir="ltr" style="text-align:left" maxlength="50">
      </div>
      <div class="field org-only" style="display:none">
        <label for="org_email">ایمیل سازمانی</label>
        <input class="input" type="email" name="org_email" id="org_email" value="<?= e($val('org_email')) ?>" dir="ltr" style="text-align:left" placeholder="info@example.ir">
      </div>
      <div class="field org-only" style="display:none">
        <label for="credit_limit">سقف اعتبار (تومان) <span class="muted small">۰ = بدون سقف</span></label>
        <input class="input" name="credit_limit" id="credit_limit" value="<?= e($val('credit_limit', '0')) ?>" dir="ltr" style="text-align:left" inputmode="numeric" placeholder="مثلاً 500000000">
      </div>
      <div class="field span-2 org-only" style="display:none">
        <label>اشخاص مجاز <span class="muted small">(حداکثر ۱۰ نفر — نام، سمت، موبایل)</span></label>
        <div class="table-wrap">
          <table class="table" id="contacts-table">
            <thead><tr><th>نام</th><th>سمت</th><th>موبایل</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($contactPersons as $cp): ?>
                <tr>
                  <td><input class="input" name="contact_name[]" value="<?= e($cp['name'] ?? '') ?>" placeholder="نام"></td>
                  <td><input class="input" name="contact_role[]" value="<?= e($cp['role'] ?? '') ?>" placeholder="سمت"></td>
                  <td><input class="input" name="contact_phone[]" value="<?= e($cp['phone'] ?? '') ?>" dir="ltr" style="text-align:left" inputmode="numeric" placeholder="0912…"></td>
                  <td><button type="button" class="btn btn-ghost btn-sm remove-contact" title="حذف">✕</button></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <button type="button" class="btn btn-ghost btn-sm" id="add-contact" style="margin-top:6px">+ افزودن شخص مجاز</button>
      </div>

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

<script>
(function () {
  var typeSelect = document.getElementById('type');
  var orgFields = document.querySelectorAll('.org-only');
  function syncOrgFields() {
    var show = typeSelect && typeSelect.value === 'organization';
    orgFields.forEach(function (el) { el.style.display = show ? '' : 'none'; });
  }
  if (typeSelect) {
    typeSelect.addEventListener('change', syncOrgFields);
    syncOrgFields();
  }
  var table = document.getElementById('contacts-table');
  var addBtn = document.getElementById('add-contact');
  if (table && addBtn) {
    var tbody = table.querySelector('tbody');
    function bindRemove(scope) {
      scope.querySelectorAll('.remove-contact').forEach(function (btn) {
        btn.addEventListener('click', function () { btn.closest('tr').remove(); });
      });
    }
    addBtn.addEventListener('click', function () {
      if (tbody.querySelectorAll('tr').length >= 10) { return; }
      var tr = document.createElement('tr');
      tr.innerHTML = '<td><input class="input" name="contact_name[]" placeholder="نام"></td>'
        + '<td><input class="input" name="contact_role[]" placeholder="سمت"></td>'
        + '<td><input class="input" name="contact_phone[]" dir="ltr" style="text-align:left" inputmode="numeric" placeholder="0912…"></td>'
        + '<td><button type="button" class="btn btn-ghost btn-sm remove-contact" title="حذف">✕</button></td>';
      tbody.appendChild(tr);
      bindRemove(tbody);
    });
    bindRemove(tbody);
  }
})();
</script>
