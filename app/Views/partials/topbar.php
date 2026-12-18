<?php
$persistThemeUrl = !empty($currentUser) ? url('/api/v1/preferences/theme') : '';
?>
<header class="sticky top-0 z-20 h-16 bg-surface/90 backdrop-blur border-b border-line px-4 lg:px-6 flex items-center justify-between gap-3">
  <div class="flex items-center gap-3 flex-1 min-w-0">
    <button type="button" @click="sidebarOpen = true" class="lg:hidden btn-ghost p-2" aria-label="باز کردن منو">
      <?= icon('menu', 'w-5 h-5') ?>
    </button>

    <?php if (!empty($currentUser)): ?>
    <form action="<?= e(url('/search')) ?>" method="get" class="relative hidden sm:block w-full max-w-sm">
      <span class="absolute inset-y-0 right-3 flex items-center text-ink-muted pointer-events-none">
        <?= icon('search', 'w-4 h-4') ?>
      </span>
      <input
        type="search"
        name="q"
        value="<?= e((string) ($searchQuery ?? '')) ?>"
        placeholder="جستجوی مشتری، فاکتور یا محصول..."
        class="input pr-9 py-2 text-xs bg-surface-muted/60 border-transparent focus:bg-surface focus:border-primary"
      >
    </form>
    <?php endif; ?>
  </div>

  <div class="flex items-center gap-2 shrink-0">
    <span class="hidden md:inline-flex items-center text-xs text-ink-muted px-2.5 py-1 rounded-lg bg-surface-muted num">
      <?= e(\App\Core\Jalali::format(now_utc(), 'l j F Y')) ?>
    </span>

    <button
      type="button"
      onclick="window.CrmGaz && window.CrmGaz.toggleDarkMode(<?= e(json_encode($persistThemeUrl)) ?>, <?= e(json_encode(csrf_token())) ?>)"
      class="btn-ghost p-2"
      title="تغییر حالت روشن/تیره"
      aria-label="تغییر حالت روشن/تیره"
    >
      <span class="dark:hidden"><?= icon('moon', 'w-4 h-4') ?></span>
      <span class="hidden dark:inline"><?= icon('sun', 'w-4 h-4') ?></span>
    </button>

    <?php if (!empty($currentUser)): ?>
    <form method="post" action="<?= e(url('/logout')) ?>" class="inline">
      <?= csrf_field() ?>
      <button type="submit" class="btn-ghost btn-sm text-ink-muted hover:text-rose-600" title="خروج از حساب">
        <?= icon('log-out', 'w-4 h-4') ?>
        <span class="hidden sm:inline">خروج</span>
      </button>
    </form>
    <?php endif; ?>
  </div>
</header>
