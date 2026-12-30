/* Print page: wire the print button (CSP-safe: no inline handlers). */
(function () {
  'use strict';
  var btn = document.getElementById('btn-print');
  if (btn) btn.addEventListener('click', function () { window.print(); });
  if (/[?&]autoprint=1(&|$)/.test(window.location.search)) {
    window.addEventListener('load', function () { window.print(); });
  }
})();
