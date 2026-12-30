<?php
/** @var array $customers */
/** @var array $products */
/** @var array $shipping */
/** @var int $preselected */
/** @var string $taxDefault */
/** @var array $channelLabels */
use App\Core\Csrf;
?>
<div class="page-head">
  <h1>فاکتور جدید</h1>
  <div class="actions"><a class="btn btn-ghost" href="<?= e(url('/sales/invoices')) ?>">بازگشت</a></div>
</div>

<?php if (!$customers): ?>
  <div class="card"><p class="muted">هنوز مشتری‌ای ثبت نشده است؛ برای صدور فاکتور ابتدا مشتری را ثبت کنید.</p><a class="btn btn-primary" href="<?= e(url('/customers/create')) ?>">+ ثبت مشتری</a></div>
<?php else: ?>
<form method="post" action="<?= e(url('/sales/invoices')) ?>" id="invoice-form">
  <?= Csrf::field() ?>
  <div class="dashboard-columns">
    <div>
      <div class="card" style="margin-bottom:var(--space-4)">
        <h2 class="card-title">مشتری و کانال</h2>
        <div class="form-grid">
          <div class="field span-2">
            <label for="customer_id">انتخاب مشتری</label>
            <select class="input" name="customer_id" id="customer_id" required>
              <option value="">— انتخاب کنید —</option>
              <?php foreach ($customers as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= (int)$preselected === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['full_name']) ?> — <?= e($c['phone']) ?></option>
              <?php endforeach; ?>
            </select>
            <span class="hint">مشتریِ جدید را از صفحهٔ «مشتریان» با دکمهٔ «+ مشتری جدید» یا «افزودن سریع» بسازید.</span>
          </div>
          <div class="field span-2" id="credit-wrap" style="display:none">
            <div class="alert alert-error" id="credit-alert" style="margin:0"></div>
            <input type="hidden" name="credit_override" id="credit-override" value="0">
          </div>
          <div class="field span-2" id="loyalty-wrap" style="display:none">
            <div class="alert alert-success" style="margin:0;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
              <span>🎖️ این مشتری در لول «<b id="loyalty-tier-name"></b>» است <span class="small">(تخفیف لول: <b id="loyalty-discount-pct"></b>٪)</span></span>
              <label style="display:flex;align-items:center;gap:6px;font-weight:700;cursor:pointer"><input type="checkbox" id="apply-loyalty-discount" value="1"> اعمال تخفیف لول</label>
            </div>
            <input type="hidden" name="loyalty_discount_applied" id="loyalty-discount-applied" value="0">
          </div>
          <div class="field">
            <label for="channel">کانال فروش</label>
            <select class="input" name="channel" id="channel">
              <?php foreach ($channelLabels as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="payment_status">وضعیت پرداخت</label>
            <select class="input" name="payment_status" id="payment_status">
              <option value="paid">پرداخت‌شده (نقدی)</option>
              <option value="partial">بخشی پرداخت شده</option>
              <option value="unpaid">پرداخت‌نشده (نسیه)</option>
            </select>
          </div>
          <div class="field" id="paid-amount-wrap" style="display:none">
            <label for="paid_amount">مبلغ پرداخت‌شده</label>
            <input class="input" name="paid_amount" id="paid_amount" inputmode="numeric" value="0" dir="ltr" style="text-align:left">
          </div>
        </div>
      </div>

      <div class="card">
        <div class="flex-between" style="margin-bottom:var(--space-2)">
          <h2 class="card-title" style="margin:0">اقلام فاکتور</h2>
          <button type="button" class="btn btn-ghost btn-sm" id="add-item-row">+ افزودن قلم</button>
        </div>
        <div class="table-wrap">
          <table class="table" id="items-table">
            <thead><tr><th>محصول</th><th>قیمت‌گذاری</th><th>تعداد</th><th>بهای واحد</th><th>تخفیف (تومان)</th><th>مبلغ کل</th><th></th></tr></thead>
            <tbody>
              <tr>
                <td>
                  <select class="input product-select" name="items[0][product_id]" required>
                    <option value="">— انتخاب محصول —</option>
                    <?php foreach ($products as $p): ?>
                      <option value="<?= (int)$p['id'] ?>" data-price-retail="<?= (int)$p['base_price'] ?>" data-price-online="<?= (int)$p['price_online'] ?>" data-price-wholesale="<?= (int)$p['price_wholesale'] ?>"><?= e($p['name']) ?> (موجودی: <?= fa_digits($p['stock']) ?>)</option>
                    <?php endforeach; ?>
                  </select>
                </td>
                <td>
                  <select class="input tier-select" name="items[0][tier]">
                    <option value="retail">خرده حضوری</option>
                    <option value="online">اینترنتی</option>
                    <option value="wholesale">سازمانی / عمده</option>
                  </select>
                </td>
                <td><input class="input qty-input" name="items[0][qty]" type="number" min="1" value="1" required dir="ltr" style="text-align:left;width:80px"></td>
                <td class="unit-price-view muted" dir="ltr">۰ تومان</td>
                <td><input class="input line-discount-input" name="items[0][line_discount]" inputmode="numeric" value="0" dir="ltr" style="text-align:left;width:110px"></td>
                <td class="line-total nowrap">۰ تومان</td>
                <td><button type="button" class="btn btn-ghost btn-sm remove-row" title="حذف قلم">✕</button></td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="card" style="margin-top:var(--space-4)">
        <h2 class="card-title">یادداشت فاکتور</h2>
        <textarea class="input" name="note" rows="2" maxlength="500" placeholder="مثال: بسته‌بندی ویژه هدیه / تحویل تا شنبه"></textarea>
      </div>
    </div>

    <div>
      <div class="card" style="margin-bottom:var(--space-4)">
        <h2 class="card-title">جمع‌بندی</h2>
        <div class="form-grid" style="grid-template-columns:1fr">
          <div class="field">
            <label for="discount_type">تخفیف کل فاکتور</label>
            <div style="display:flex;gap:8px">
              <select class="input" name="discount_type" id="discount_type" style="width:110px">
                <option value="">بدون تخفیف</option>
                <option value="percent">درصدی</option>
                <option value="amount">مبلغی</option>
              </select>
              <input class="input" name="discount_value" id="discount_value" inputmode="decimal" value="0" dir="ltr" style="text-align:left">
            </div>
          </div>
          <div class="field">
            <label for="shipping_method_id">روش ارسال</label>
            <select class="input" name="shipping_method_id" id="shipping_method_id">
              <option value="" data-fee="0">بدون ارسال (تحویل حضوری)</option>
              <?php foreach ($shipping as $s): ?><option value="<?= (int)$s['id'] ?>" data-fee="<?= (int)$s['fee'] ?>"><?= e($s['name']) ?><?= (int)$s['fee'] > 0 ? ' — ' . fa_money((int)$s['fee']) : '' ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="shipping_cost">هزینه ارسال (تومان)</label>
            <input class="input" name="shipping_cost" id="shipping_cost" inputmode="numeric" value="0" dir="ltr" style="text-align:left">
          </div>
          <div class="field">
            <label for="tax_rate">درصد مالیات ارزش افزوده (VAT) <span class="muted small">— سازمانی با تصمیم شما</span></label>
            <input class="input" name="tax_rate" id="tax_rate" inputmode="decimal" value="<?= e($taxDefault) ?>" dir="ltr" style="text-align:left">
            <span class="hint">برای فروش سازمانی می‌توانید این درصد را برای این فاکتور تغییر دهید؛ پیش‌فرض از تنظیمات می‌آید.</span>
          </div>
        </div>
        <dl style="margin:var(--space-3) 0 0">
          <div class="totals-row"><dt>جمع اقلام</dt><dd id="total-subtotal">۰ تومان</dd></div>
          <div class="totals-row"><dt>تخفیف</dt><dd id="total-discount">۰ تومان</dd></div>
          <div class="totals-row"><dt>مالیات</dt><dd id="total-tax">۰ تومان</dd></div>
          <div class="totals-row grand"><dt>مبلغ قابل پرداخت</dt><dd id="total-grand">۰ تومان</dd></div>
        </dl>
        <button class="btn btn-primary btn-block" type="submit" style="margin-top:var(--space-3)">✓ ثبت و صدور فاکتور</button>
      </div>
    </div>
  </div>
</form>

<template id="item-row-template">
  <tr>
    <td>
      <select class="input product-select" name="items[__INDEX__][product_id]" required>
        <option value="">— انتخاب محصول —</option>
        <?php foreach ($products as $p): ?>
          <option value="<?= (int)$p['id'] ?>" data-price-retail="<?= (int)$p['base_price'] ?>" data-price-online="<?= (int)$p['price_online'] ?>" data-price-wholesale="<?= (int)$p['price_wholesale'] ?>"><?= e($p['name']) ?> (موجودی: <?= fa_digits($p['stock']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </td>
    <td>
      <select class="input tier-select" name="items[__INDEX__][tier]">
        <option value="retail">خرده حضوری</option>
        <option value="online">اینترنتی</option>
        <option value="wholesale">سازمانی / عمده</option>
      </select>
    </td>
    <td><input class="input qty-input" name="items[__INDEX__][qty]" type="number" min="1" value="1" required dir="ltr" style="text-align:left;width:80px"></td>
    <td class="unit-price-view muted" dir="ltr">۰ تومان</td>
    <td><input class="input line-discount-input" name="items[__INDEX__][line_discount]" inputmode="numeric" value="0" dir="ltr" style="text-align:left;width:110px"></td>
    <td class="line-total nowrap">۰ تومان</td>
    <td><button type="button" class="btn btn-ghost btn-sm remove-row" title="حذف قلم">✕</button></td>
  </tr>
</template>
<script>
(function () {
  var select = document.getElementById('customer_id');
  var wrap = document.getElementById('loyalty-wrap');
  if (!select || !wrap) return;
  var nameEl = document.getElementById('loyalty-tier-name');
  var pctEl = document.getElementById('loyalty-discount-pct');
  var applyBox = document.getElementById('apply-loyalty-discount');
  var appliedFlag = document.getElementById('loyalty-discount-applied');
  var discountType = document.getElementById('discount_type');
  var discountValue = document.getElementById('discount_value');
  var currentPct = null;
  var creditWrap = document.getElementById('credit-wrap');
  var creditAlert = document.getElementById('credit-alert');
  var creditOverride = document.getElementById('credit-override');
  function fmtToman(n) {
    return Number(n || 0).toLocaleString('fa-IR') + ' تومان';
  }

  function fireRecalc() {
    ['input', 'change'].forEach(function (evt) {
      discountType.dispatchEvent(new Event(evt, { bubbles: true }));
      discountValue.dispatchEvent(new Event(evt, { bubbles: true }));
    });
  }
  function resetDiscount() {
    discountType.value = '';
    discountValue.value = '0';
    fireRecalc();
  }
  function loadLoyalty() {
    var id = select.value;
    currentPct = null;
    wrap.style.display = 'none';
    appliedFlag.value = '0';
    applyBox.checked = false;
    if (creditWrap) { creditWrap.style.display = 'none'; creditOverride.value = '0'; }
    if (!id) { resetDiscount(); return; }
    fetch((document.querySelector('meta[name="app-base"]').content || '') + '/customers/' + encodeURIComponent(id) + '/loyalty', { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (data) {
        if (!data || !data.ok) { resetDiscount(); return; }
        // B2B credit check (advisory; manager approves by ticking the override box)
        if (data.type === 'organization' && data.credit_limit > 0 && creditWrap && creditAlert) {
          var outstanding = data.credit_outstanding || 0;
          var limit = data.credit_limit;
          var remaining = limit - outstanding;
          creditWrap.style.display = '';
          if (remaining < 0) {
            creditAlert.innerHTML = '⚠ این سازمان <b>' + fmtToman(-remaining) + '</b> از سقف اعتبار عبور کرده است (سقف: ' + fmtToman(limit) + '). ثبت فاکتور نیازمند تأیید مدیر است. <label style="display:block;margin-top:6px"><input type="checkbox" id="credit-approve"> با تأیید مدیر انجام شود</label>';
            creditOverride.value = '0';
            var approve = creditAlert.querySelector('#credit-approve');
            approve.addEventListener('change', function () { creditOverride.value = approve.checked ? '1' : '0'; });
          } else {
            creditAlert.style.background = 'var(--color-surface-2)';
            creditAlert.style.color = 'var(--color-text)';
            creditAlert.style.borderColor = 'var(--color-border)';
            creditAlert.textContent = 'اعتبار سازمان: ' + fmtToman(remaining) + ' از ' + fmtToman(limit) + ' باقی‌مانده است.';
            creditOverride.value = '0';
          }
        } else if (creditWrap) {
          creditWrap.style.display = 'none';
          creditOverride.value = '0';
        }
        if (data.tier === null) { resetDiscount(); return; }
        nameEl.textContent = data.tier;
        pctEl.textContent = data.discount_pct !== null ? String(data.discount_pct) : '—';
        if (data.discount_pct !== null) {
          currentPct = data.discount_pct;
          wrap.style.display = '';
        } else {
          wrap.style.display = ''; // tier known but no discount configured
          applyBox.disabled = true;
        }
      })
      .catch(function () { /* loyalty info is advisory; stay silent */ });
  }
  select.addEventListener('change', function () { applyBox.disabled = false; loadLoyalty(); });
  applyBox.addEventListener('change', function () {
    if (applyBox.checked && currentPct !== null) {
      discountType.value = 'percent';
      discountValue.value = String(currentPct);
      appliedFlag.value = '1';
    } else {
      appliedFlag.value = '0';
      resetDiscount();
    }
    fireRecalc();
  });
  if (select.value) { loadLoyalty(); }
})();
</script>
<script src="<?= e(asset('js/invoice.js')) ?>" defer></script>
<?php endif; ?>
