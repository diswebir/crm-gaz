<?php
$activePalette = \App\Core\Themes::sanitizePalette($themePalette ?? null);
$activeMode = \App\Core\Themes::sanitizeMode($themeMode ?? null);
$faviconUrl = $branding['favicon_url'] ?? null;
?>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<?php if ($faviconUrl): ?>
<link rel="icon" href="<?= e($faviconUrl) ?>">
<?php endif; ?>
<script>
(function(){
  try {
    var r = document.documentElement;
    var serverMode = <?= json_encode($activeMode) ?>;
    var serverPalette = <?= json_encode($activePalette) ?>;
    var hasUser = <?= !empty($currentUser) ? 'true' : 'false' ?>;
    var savedMode = !hasUser ? localStorage.getItem('crmgaz_theme_mode') : null;
    var mode = (savedMode === 'light' || savedMode === 'dark' || savedMode === 'system') ? savedMode : serverMode;
    r.setAttribute('data-theme', serverPalette);
    r.setAttribute('data-mode', mode);
    var dark = mode === 'dark' || (mode === 'system' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
    r.classList.toggle('dark', dark);
  } catch (e) {}
})();
</script>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<script defer src="<?= e(asset('js/app.js')) ?>"></script>
<script defer src="<?= e(asset('js/alpine.min.js')) ?>"></script>
