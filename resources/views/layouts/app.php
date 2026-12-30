<?php
/** @var string $content */
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Rbac;

$currentUser = $currentUser ?? Auth::user();
$settings = $settings ?? \App\Support\Settings::all();
$appName = $settings['brand_name'] !== '' ? $settings['brand_name'] : ($appName ?? 'CRM گز');
$userPref = $currentUser['theme_pref'] ?? null;
$defaultPref = ($settings['default_theme'] ?? 'pistachio') . '/' . ($settings['default_mode'] ?? 'light');
$activePref = $userPref && $userPref !== 'default' ? $userPref : $defaultPref;
$prefParts = explode('/', $activePref);
$bootPalette = preg_replace('/[^a-z]/', '', $prefParts[0] ?: 'pistachio');
$bootMode = $prefParts[1] ?? 'light';
$active = trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/');
$isActive = static fn(string $p): bool => $p === '' ? ($active === '' || $active === 'dashboard') : str_starts_with($active, $p);
$can = static fn(string $perm): bool => Rbac::can($perm);
$logoLight = $settings['brand_logo_light'] ?? '';
$logoDark = $settings['brand_logo_dark'] ?? '';
?>
<!DOCTYPE html>
<html lang="fa-IR" dir="rtl" data-palette="<?= e($bootPalette) ?>" data-mode="<?= e($bootMode) ?>" data-default-theme="<?= e($defaultPref) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($appName) ?></title>
<?php if (!empty($settings['brand_favicon'])): ?><link rel="icon" href="<?= e(url('/' . $settings['brand_favicon'])) ?>"><?php endif; ?>
<meta name="csrf-token" content="<?= e(\App\Core\Csrf::token()) ?>">
<meta name="app-base" content="<?= e(rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/')) ?>">
<script src="<?= e(asset('js/boot.js')) ?>"></script>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</head>
<body>
<div class="sidebar-backdrop"></div>

<aside class="sidebar" aria-label="منوی اصلی">
  <div class="brand">
    <?php if ($logoLight || $logoDark): ?>
      <?php if ($logoLight): ?><img src="<?= e(url('/' . $logoLight)) ?>" alt="<?= e($appName) ?>" class="logo logo-light"><?php endif; ?>
      <?php if ($logoDark): ?><img src="<?= e(url('/' . $logoDark)) ?>" alt="<?= e($appName) ?>" class="logo logo-dark"><?php endif; ?>
    <?php else: ?>
      <div class="avatar" style="width:42px;height:42px;font-size:1rem"><?= e(mb_substr($appName, 0, 1)) ?></div>
    <?php endif; ?>
    <div>
      <div class="brand-name"><?= e($appName) ?></div>
      <?php if (!empty($settings['brand_tagline'])): ?><div class="brand-tag"><?= e($settings['brand_tagline']) ?></div><?php endif; ?>
    </div>
  </div>

  <nav style="display:flex;flex-direction:column;gap:2px">
    <a class="nav-link<?= $isActive('dashboard') || $active === '' ? ' active' : '' ?>" href="<?= e(url('/dashboard')) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>داشبورد</a>

    <?php if ($can('customers.view_own') || $can('customers.view_all')): ?>
    <a class="nav-link<?= $isActive('customers') ? ' active' : '' ?>" href="<?= e(url('/customers')) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3.2"/><path d="M3.5 19c.8-3.4 3-5 5.5-5s4.7 1.6 5.5 5"/><circle cx="17" cy="9" r="2.4"/><path d="M15.5 14.2c2.3.3 3.9 2 4.3 4.8"/></svg>مشتریان</a>
    <?php endif; ?>

    <?php if ($can('products.view')): ?>
    <a class="nav-link<?= $isActive('products') ? ' active' : '' ?>" href="<?= e(url('/products')) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8.2 12 3 3 8.2v7.6L12 21l9-5.2z"/><path d="M3.3 8.3 12 13.4l8.7-5.1M12 13.4V21"/></svg>محصولات</a>
    <?php endif; ?>

    <?php if ($can('invoices.create')): ?>
    <a class="nav-link<?= $isActive('sales') ? ' active' : '' ?>" href="<?= e(url('/sales/invoices')) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2h9l5 5v15a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V3a1 1 0 0 1 1-1z"/><path d="M9 12h6M9 16h6M9 8h3"/></svg>فاکتورها</a>

    <?php if ($can('finance.manage')): ?>
    <a class="nav-link<?= $isActive('finance') ? ' active' : '' ?>" href="<?= e(url('/finance/checks')) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10h18M3 10a2 2 0 0 0-2 2v5h22v-5a2 2 0 0 0-2-2M3 10V7a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v3"/><path d="M17 14h.01M7 14h2"/></svg>اقساط و چک</a>
    <?php endif; ?>
    <?php endif; ?>

    <?php if ($can('reports.view')): ?>
    <a class="nav-link<?= $isActive('reports') ? ' active' : '' ?>" href="<?= e(url('/reports')) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19V5"/><path d="M4 19h16"/><rect x="7.5" y="11" width="3" height="5" rx="0.6"/><rect x="12.5" y="7" width="3" height="9" rx="0.6"/><rect x="17.5" y="13" width="3" height="3" rx="0.6"/></svg>گزارش‌ها</a>
    <?php endif; ?>

    <?php if ($can('staff.view')): ?>
    <a class="nav-link<?= $isActive('staff') && !str_contains($active, 'transfer') ? ' active' : '' ?>" href="<?= e(url('/staff')) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="7" r="3.5"/><path d="M5 21c1-4.5 3.5-6.8 7-6.8s6 2.3 7 6.8"/></svg>کارکنان</a>
    <?php endif; ?>

    <?php if ($can('staff.transfer')): ?>
    <a class="nav-link<?= str_contains($active, 'transfer') ? ' active' : '' ?>" href="<?= e(url('/staff/transfer')) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M7 16V4m0 0L4 7m3-3 3 3"/><path d="M17 8v12m0 0 3-3m-3 3-3-3"/></svg>انتقال مشتری</a>
    <?php endif; ?>

    <?php if ($can('audit.view')): ?>
    <a class="nav-link<?= $isActive('audit') ? ' active' : '' ?>" href="<?= e(url('/audit')) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16M4 12h16M4 18h10"/></svg>لاگ ممیزی</a>
    <?php endif; ?>

    <?php if ($can('settings.manage')): ?>
    <a class="nav-link<?= $isActive('settings') ? ' active' : '' ?>" href="<?= e(url('/settings')) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3.2"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.2a1.7 1.7 0 0 0-1-1.4 1.7 1.7 0 0 0-1.9.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.9 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.2a1.7 1.7 0 0 0 1.4-1 1.7 1.7 0 0 0-.3-1.9l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.9.3h.1a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.2a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.9-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.9v.1a1.7 1.7 0 0 0 1.5 1h.2a2 2 0 1 1 0 4h-.2a1.7 1.7 0 0 0-1.5 1z"/></svg>تنظیمات</a>
    <?php endif; ?>

    <?php if ($can('backup.download')): ?>
    <a class="nav-link<?= $isActive('backup') ? ' active' : '' ?>" href="<?= e(url('/backup')) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12m0 0 4-4m-4 4-4-4"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>بکاپ</a>
    <?php endif; ?>
  </nav>

  <div class="sidebar-foot">
    <form method="post" action="<?= e(url('/logout')) ?>">
      <?= \App\Core\Csrf::field() ?>
      <button type="submit" class="nav-link" style="width:100%;border:0;background:none;cursor:pointer;font-family:inherit;text-align:right"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/></svg>خروج</button>
    </form>
  </div>
</aside>

<header class="topbar">
  <button class="icon-btn menu-toggle" aria-label="منو">
    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
  </button>
  <div class="search-wrap" role="search">
    <input id="global-search" class="search-input" type="text" autocomplete="off" placeholder="جستجوی مشتری، محصول، فاکتور…" aria-label="جستجوی سراسری">
    <span class="search-kbd">Ctrl K</span>
    <div id="search-results" class="search-results" role="listbox"></div>
  </div>
  <div class="grow"></div>
  <?php
  $announcementUnread = 0;
  try { $announcementUnread = \App\Modules\Announcements\AnnouncementsController::unreadCount(); } catch (\Throwable) {}
  ?>
  <a class="icon-btn bell" href="<?= e(url('/announcements')) ?>" aria-label="اعلان‌ها" title="اعلان‌های داخلی" style="position:relative">
    <svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>
    <?php if ($announcementUnread > 0): ?><span class="bell-badge"><?= fa_digits($announcementUnread) ?></span><?php endif; ?>
  </a>
  <button class="icon-btn" data-set-mode="light" aria-label="حالت روشن" title="حالت روشن"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="12" r="4.5"/><path d="M12 2v2.5M12 19.5V22M2 12h2.5M19.5 12H22M4.6 4.6l1.8 1.8M17.6 17.6l1.8 1.8M4.6 19.4l1.8-1.8M17.6 6.4l1.8-1.8"/></svg></button>
  <button class="icon-btn" data-set-mode="dark" aria-label="حالت تاریک" title="حالت تاریک"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 13.2A8.5 8.5 0 0 1 10.8 3a7 7 0 1 0 10.2 10.2z"/></svg></button>
  <?php if ($currentUser): ?>
  <div class="user-chip" title="<?= e($currentUser['role_label'] ?? '') ?>">
    <span class="avatar"><?= e(mb_substr($currentUser['full_name'], 0, 1)) ?></span>
    <span class="small" style="font-weight:600"><?= e($currentUser['full_name']) ?></span>
  </div>
  <?php endif; ?>
</header>

<main class="main" id="main-content">
  <?php if (!empty($flashSuccess)): ?><div class="alert alert-success" role="status"><?= e($flashSuccess) ?></div><?php endif; ?>
  <?php if (!empty($flashError)): ?><div class="alert alert-error" role="alert"><?= e($flashError) ?></div><?php endif; ?>
  <?= $content ?>
</main>
</body>
</html>
