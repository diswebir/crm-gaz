<?php
$brandName = (string) ($branding['brand_name'] ?? 'سیستم مدیریت فروش گز');
$pageTitle = isset($title) && $title !== '' ? $title . ' | ' . $brandName : $brandName;
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" data-theme="<?= e(\App\Core\Themes::sanitizePalette($themePalette ?? null)) ?>" data-mode="<?= e(\App\Core\Themes::sanitizeMode($themeMode ?? null)) ?>">
<head>
  <title><?= e($pageTitle) ?></title>
  <?= $view->partial('partials/theme_head', get_defined_vars()) ?>
</head>
<body class="bg-canvas text-ink min-h-screen flex flex-col items-center justify-center p-4">
  <div class="w-full max-w-md">
    <?= $view->partial('partials/flash', get_defined_vars()) ?>
    <?= $content ?>
  </div>
</body>
</html>
