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

  // ===== Global search (Ctrl/Cmd+K) — full palette with keyboard navigation =====
  var input = document.getElementById('global-search');
  var box = document.getElementById('search-results');
  var debounce = null;
  var activeIndex = -1;
  var TYPE_LABELS = { customer: 'مشتری', organization: 'سازمان', product: 'محصول', invoice: 'فاکتور', check: 'چک', staff: 'کارمند' };

  function closeResults() {
    if (box) { box.classList.remove('open'); box.innerHTML = ''; }
    activeIndex = -1;
  }

  function activeItems() {
    return box ? Array.prototype.slice.call(box.querySelectorAll('a.search-item')) : [];
  }

  function setActive(next) {
    var items = activeItems();
    if (!items.length) { activeIndex = -1; return; }
    activeIndex = (next + items.length) % items.length;
    items.forEach(function (el, i) {
      if (i === activeIndex) {
        el.classList.add('active');
        el.setAttribute('aria-selected', 'true');
        if (el.scrollIntoView) el.scrollIntoView({ block: 'nearest' });
      } else {
        el.classList.remove('active');
        el.removeAttribute('aria-selected');
      }
    });
  }

  function renderResults(items) {
    if (!box) return;
    box.innerHTML = '';
    activeIndex = -1;
    if (!items.length) {
      var empty = document.createElement('div');
      empty.className = 'search-item search-item-static';
      var emptyB = document.createElement('b');
      emptyB.textContent = 'نتیجه‌ای یافت نشد';
      empty.appendChild(emptyB);
      box.appendChild(empty);
    } else {
      items.forEach(function (item) {
        var a = document.createElement('a');
        a.className = 'search-item';
        a.href = APP_BASE + item.url;
        a.setAttribute('role', 'option');
        var spanType = document.createElement('span');
        spanType.className = 'search-type search-type-' + (item.type || 'other');
        spanType.textContent = TYPE_LABELS[item.type] || 'آیتم';
        var b = document.createElement('b'); b.textContent = item.label;
        var small = document.createElement('small'); small.textContent = item.sub || '';
        a.appendChild(spanType); a.appendChild(b); a.appendChild(small);
        a.addEventListener('mousemove', function () {
          var items = activeItems();
          var idx = items.indexOf(a);
          if (idx !== -1 && idx !== activeIndex) setActive(idx);
        });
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
    input.addEventListener('keydown', function (e) {
      var open = box && box.classList.contains('open');
      if (e.key === 'ArrowDown' && open) { e.preventDefault(); setActive(activeIndex + 1); }
      else if (e.key === 'ArrowUp' && open) { e.preventDefault(); setActive(activeIndex - 1); }
      else if (e.key === 'Enter' && open) {
        var items = activeItems();
        if (activeIndex >= 0 && items[activeIndex]) {
          e.preventDefault();
          window.location.href = items[activeIndex].href;
        } else if (input.value.trim().length >= 2 && items.length) {
          e.preventDefault();
          window.location.href = items[0].href;
        }
      }
    });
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
