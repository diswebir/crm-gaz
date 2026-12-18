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
<body x-data="{ sidebarOpen: false }" class="bg-canvas text-ink">
  <div
    x-cloak
    x-show="sidebarOpen"
    x-transition.opacity
    @click="sidebarOpen = false"
    class="fixed inset-0 z-30 bg-black/40 backdrop-blur-[1px] lg:hidden"
  ></div>

  <?= $view->partial('partials/sidebar', get_defined_vars()) ?>

  <div class="lg:pr-64 min-h-screen flex flex-col">
    <?= $view->partial('partials/topbar', get_defined_vars()) ?>

    <main class="flex-1 p-4 lg:p-6 max-w-[1440px] w-full mx-auto">
      <?= $view->partial('partials/flash', get_defined_vars()) ?>
      <?= $content ?>
    </main>
  </div>
</body>
</html>
