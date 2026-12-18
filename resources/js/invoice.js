/* Invoice creation: add/remove item rows + live totals preview (server recomputes authoritatively). */
(function () {
  'use strict';
  var table = document.getElementById('items-table');
  if (!table) return;

  var tbody = table.querySelector('tbody');
  var template = document.getElementById('item-row-template');
  var addBtn = document.getElementById('add-item-row');
  var index = tbody.querySelectorAll('tr').length;

  function faNum(n) {
    return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '٬').replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[+d]; });
  }
  function parseNum(v) {
    var map = { '۰':'0','۱':'1','۲':'2','۳':'3','۴':'4','۵':'5','۶':'6','۷':'7','۸':'8','۹':'9','٬':'',',':'',' ':'' };
    var out = String(v || '').replace(/[۰-۹٬, ]/g, function (ch) { return map[ch] !== undefined ? map[ch] : ch; });
    var n = parseInt(out, 10);
    return isNaN(n) ? 0 : n;
  }

  function rowPrice(row) {
    var sel = row.querySelector('.product-select');
    var tier = row.querySelector('.tier-select').value;
    var opt = sel.options[sel.selectedIndex];
    if (!opt || !opt.value) return 0;
    return parseNum(opt.getAttribute('data-price-' + tier) || '0');
  }

  function recalc() {
    var subtotal = 0;
    tbody.querySelectorAll('tr').forEach(function (row) {
      var qty = parseNum(row.querySelector('.qty-input').value);
      var price = rowPrice(row);
      var lineDiscount = parseNum(row.querySelector('.line-discount-input').value);
      var lineTotal = Math.max(0, qty * price - lineDiscount);
      row.querySelector('.line-total').textContent = faNum(lineTotal) + ' تومان';
      row.querySelector('.unit-price-view').textContent = faNum(price) + ' تومان';
      subtotal += qty * price;
    });
    var discountType = document.getElementById('discount_type').value;
    var discountValue = parseNum(document.getElementById('discount_value').value);
    var discountAmount = 0;
    if (discountType === 'percent') discountAmount = Math.round(subtotal * Math.min(100, discountValue) / 100);
    else if (discountType === 'amount') discountAmount = Math.min(subtotal, discountValue);
    var afterDiscount = subtotal - discountAmount;
    var shipping = parseNum(document.getElementById('shipping_cost').value);
    var taxRate = parseFloat(String(document.getElementById('tax_rate').value).replace('٫', '.')) || 0;
    var tax = Math.round(afterDiscount * taxRate / 100);
    var grand = afterDiscount + shipping + tax;
    document.getElementById('total-subtotal').textContent = faNum(subtotal) + ' تومان';
    document.getElementById('total-discount').textContent = faNum(discountAmount) + ' تومان';
    document.getElementById('total-tax').textContent = faNum(tax) + ' تومان';
    document.getElementById('total-grand').textContent = faNum(grand) + ' تومان';
  }

  function bindRow(row) {
    row.querySelectorAll('select, input').forEach(function (el) {
      el.addEventListener('input', recalc);
      el.addEventListener('change', recalc);
    });
    var rm = row.querySelector('.remove-row');
    if (rm) rm.addEventListener('click', function () {
      if (tbody.querySelectorAll('tr').length > 1) { row.remove(); recalc(); }
    });
  }

  if (addBtn && template) {
    addBtn.addEventListener('click', function () {
      var html = template.innerHTML.replace(/__INDEX__/g, String(index++));
      var wrap = document.createElement('template');
      wrap.innerHTML = html.trim();
      var row = wrap.content.firstElementChild;
      tbody.appendChild(row);
      bindRow(row);
      recalc();
    });
  }

  ['discount_type', 'discount_value', 'shipping_cost', 'tax_rate'].forEach(function (id) {
    var el = document.getElementById(id);
    if (el) { el.addEventListener('input', recalc); el.addEventListener('change', recalc); }
  });

  // Shipping method auto-fills the shipping cost (unless user typed one)
  var methodSelect = document.getElementById('shipping_method_id');
  if (methodSelect) {
    methodSelect.addEventListener('change', function () {
      var opt = methodSelect.options[methodSelect.selectedIndex];
      var fee = opt ? opt.getAttribute('data-fee') : '';
      if (fee !== null && fee !== '') document.getElementById('shipping_cost').value = fee;
      recalc();
    });
  }

  // Payment status toggles paid_amount input
  var payment = document.getElementById('payment_status');
  var paidWrap = document.getElementById('paid-amount-wrap');
  if (payment && paidWrap) {
    var syncPaidVisibility = function () { paidWrap.style.display = payment.value === 'partial' ? '' : 'none'; };
    payment.addEventListener('change', syncPaidVisibility);
    syncPaidVisibility();
  }

  tbody.querySelectorAll('tr').forEach(bindRow);
  recalc();
})();
