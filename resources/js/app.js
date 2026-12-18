/* CRM گز — vanilla JS: theme, sidebar, global search (Ctrl+K), invoice preview */
(function () {
  'use strict';

  var THEME_KEY = 'crmgaz-theme';

  function applyTheme(pref) {
    // pref: 'default' | 'light' | 'dark' | '<palette>' | '<palette>/<mode>'
    var root = document.documentElement;
    var palette = root.getAttribute('data-palette') || 'pistachio';
    var mode = root.getAttribute('data-mode') || 'light';
    if (pref && pref !== 'default') {
      if (pref.indexOf('/') > 0) {
        var parts = pref.split('/');
        palette = parts[0]; mode = parts[1];
      } else if (pref === 'light' || pref === 'dark') {
        mode = pref;
      } else {
        palette = pref;
      }
    } else if (pref === 'default') {
      var def = root.getAttribute('data-default-theme') || 'pistachio/light';
      var d = def.split('/');
      palette = d[0]; mode = d[1] || 'light';
      if (mode === 'system') {
        mode = (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
      }
    }
    root.setAttribute('data-palette', palette);
    root.setAttribute('data-mode', mode);
    try { localStorage.setItem(THEME_KEY, palette + '/' + mode); } catch (e) { /* private mode */ }
    document.querySelectorAll('[data-mode-toggle]').forEach(function (btn) {
      btn.setAttribute('aria-pressed', btn.getAttribute('data-mode-toggle') === mode ? 'true' : 'false');
    });
  }

  function persistThemePref(pref) {
    try {
      fetch(APP_BASE + '/preferences/theme', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
          'X-CSRF-Token': CSRF_TOKEN
        },
        body: 'theme_pref=' + encodeURIComponent(pref) + '&_token=' + encodeURIComponent(CSRF_TOKEN)
      });
    } catch (e) { /* offline ok — localStorage is primary */ }
  }

  function meta(name, fallback) {
    var m = document.querySelector('meta[name="' + name + '"]');
    return m ? (m.getAttribute('content') || fallback || '') : (fallback || '');
  }
  var CSRF_TOKEN = meta('csrf-token', '');
  var APP_BASE = meta('app-base', '');

  // Theme toggles (light/dark buttons in topbar)
  document.querySelectorAll('[data-set-mode]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var mode = btn.getAttribute('data-set-mode');
      var palette = document.documentElement.getAttribute('data-palette');
      applyTheme(palette + '/' + mode);
      persistThemePref(palette + '/' + mode);
    });
  });

  // Mobile sidebar
  var toggle = document.querySelector('.menu-toggle');
  var backdrop = document.querySelector('.sidebar-backdrop');
  if (toggle) toggle.addEventListener('click', function () { document.body.classList.toggle('sidebar-open'); });
  if (backdrop) backdrop.addEventListener('click', function () { document.body.classList.remove('sidebar-open'); });

  // Confirm dialogs
  document.querySelectorAll('[data-confirm]').forEach(function (el) {
    el.addEventListener('click', function (ev) {
      var msg = el.getAttribute('data-confirm') || 'مطمئن هستید؟';
      if (!window.confirm(msg)) { ev.preventDefault(); ev.stopPropagation(); }
    });
  });

  // ===== Global search (Ctrl/Cmd+K) =====
  var input = document.getElementById('global-search');
  var box = document.getElementById('search-results');
  var debounce = null;

  function closeResults() { if (box) { box.classList.remove('open'); box.innerHTML = ''; } }

  function renderResults(items) {
    if (!box) return;
    box.innerHTML = '';
    if (!items.length) {
      var empty = document.createElement('div');
      empty.className = 'search-item';
      empty.innerHTML = '<b>نتیجه‌ای یافت نشد</b>';
      box.appendChild(empty);
    } else {
      items.forEach(function (item) {
        var a = document.createElement('a');
        a.className = 'search-item';
        a.href = APP_BASE + item.url;
        var spanType = document.createElement('span');
        spanType.className = 'search-type';
        spanType.textContent = item.type === 'customer' ? 'مشتری' : item.type === 'product' ? 'محصول' : 'فاکتور';
        var b = document.createElement('b'); b.textContent = item.label;
        var small = document.createElement('small'); small.textContent = item.sub || '';
        a.appendChild(spanType); a.appendChild(b); a.appendChild(small);
        box.appendChild(a);
      });
    }
    box.classList.add('open');
  }

  function doSearch(q) {
    fetch(APP_BASE + '/search/suggest?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (data) { renderResults((data && data.results) || []); })
      .catch(closeResults);
  }

  if (input) {
    input.addEventListener('input', function () {
      var q = input.value.trim();
      clearTimeout(debounce);
      if (q.length < 2) { closeResults(); return; }
      debounce = setTimeout(function () { doSearch(q); }, 160);
    });
    input.addEventListener('focus', function () { if (input.value.trim().length >= 2) doSearch(input.value.trim()); });
    document.addEventListener('keydown', function (e) {
      var mod = e.ctrlKey || e.metaKey;
      if (mod && (e.key === 'k' || e.key === 'K')) {
        e.preventDefault();
        input.focus(); input.select();
      } else if (e.key === 'Escape') {
        closeResults(); input.blur();
      }
    });
    document.addEventListener('click', function (e) {
      if (box && !box.contains(e.target) && e.target !== input) closeResults();
    });
  }

  // Apply stored theme on load (same logic as inline boot script)
  try {
    var stored = localStorage.getItem(THEME_KEY);
    if (stored) applyTheme(stored);
  } catch (e) { /* ignore */ }
})();

/* Select-all checkboxes in transfer tables */
document.querySelectorAll('.check-all').forEach(function (box) {
  box.addEventListener('change', function () {
    var name = box.getAttribute('data-target');
    document.querySelectorAll('input[name="' + name + '"]').forEach(function (c) { c.checked = box.checked; });
  });
});
