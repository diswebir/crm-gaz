/* Applies the visitor's saved theme before first paint (CSP-safe: external file). */
(function () {
  'use strict';
  var root = document.documentElement;
  var def = root.getAttribute('data-default-theme') || 'pistachio/light';
  var stored = null;
  try { stored = localStorage.getItem('crmgaz-theme'); } catch (e) { /* private mode */ }
  var pref = stored || def;
  var parts = String(pref).split('/');
  var palette = parts[0] || 'pistachio';
  var mode = parts[1] || 'light';
  if (mode === 'system') {
    mode = (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
  }
  root.setAttribute('data-palette', palette);
  root.setAttribute('data-mode', mode);
})();
