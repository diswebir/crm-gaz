<?php
/** @var string $content */
$settings = $settings ?? \App\Support\Settings::all();
$appName = ($settings['brand_name'] ?? '') !== '' ? $settings['brand_name'] : ($appName ?? 'CRM گز');
$logoLight = $settings['brand_logo_light'] ?? '';
?>
<!DOCTYPE html>
<html lang="fa-IR" dir="rtl" data-palette="<?= e($settings['default_theme'] ?? 'pistachio') ?>" data-mode="<?= e(($settings['default_mode'] ?? 'light') === 'dark' ? 'dark' : 'light') ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ورود — <?= e($appName) ?></title>
<?php if (!empty($settings['brand_favicon'])): ?><link rel="icon" href="<?= e(url('/' . $settings['brand_favicon'])) ?>"><?php endif; ?>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="auth-body">
<div class="auth-card">
  <div class="auth-logo">
    <?php if ($logoLight): ?><img src="<?= e(url('/' . $logoLight)) ?>" alt="<?= e($appName) ?>"><?php endif; ?>
    <h1><?= e($appName) ?></h1>
    <?php if (!empty($settings['brand_tagline'])): ?><p><?= e($settings['brand_tagline']) ?></p><?php endif; ?>
  </div>
  <?php if (!empty($flashSuccess)): ?><div class="alert alert-success" role="status"><?= e($flashSuccess) ?></div><?php endif; ?>
  <?php if (!empty($flashError)): ?><div class="alert alert-error" role="alert"><?= e($flashError) ?></div><?php endif; ?>
  <?= $content ?>
</div>
</body>
</html>
