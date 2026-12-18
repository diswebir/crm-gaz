<?php
$path = (string) ($currentPath ?? '/');
$brandName = (string) ($branding['brand_name'] ?? 'سیستم مدیریت فروش گز');
$logoLight = $branding['logo_light_url'] ?? null;
$logoDark = $branding['logo_dark_url'] ?? null;
$perms = (array) ($currentPermissions ?? []);
$can = static fn(string $p): bool => in_array($p, $perms, true);
$isActive = static fn(string $prefix): bool => $prefix === '/dashboard'
    ? ($path === '/dashboard' || $path === '/')
    : str_starts_with($path, $prefix);

$navGroups = [
    [
        'title' => 'عملیات فروش',
        'items' => [
            ['label' => 'داشبورد', 'href' => '/dashboard', 'icon' => 'home', 'show' => true],
            ['label' => 'مشتریان', 'href' => '/customers', 'icon' => 'users', 'show' => $can('customers.view_all') || $can('customers.view_own')],
            ['label' => 'پیگیری‌ها و برچسب‌ها', 'href' => '/followups', 'icon' => 'clock', 'show' => $can('customers.view_all') || $can('customers.view_own')],
            ['label' => 'فاکتورها', 'href' => '/invoices', 'icon' => 'file-text', 'show' => $can('invoices.view_all') || $can('invoices.view_own')],
            ['label' => 'اقساط و چک‌ها', 'href' => '/finance/receivables', 'icon' => 'credit-card', 'show' => $can('invoices.view_all') || $can('invoices.view_own')],
            ['label' => 'محصولات و انبار', 'href' => '/products', 'icon' => 'package', 'show' => $can('products.view')],
        ],
    ],
    [
        'title' => 'رشد و گزارش‌ها',
        'items' => [
            ['label' => 'گزارش‌ها و تحلیل', 'href' => '/reports', 'icon' => 'bar-chart', 'show' => $can('invoices.view_all') || $can('invoices.view_own')],
            ['label' => 'باشگاه و لیدربورد', 'href' => '/loyalty', 'icon' => 'award', 'show' => true],
            ['label' => 'اعلانات داخلی', 'href' => '/announcements', 'icon' => 'bell', 'show' => true],
        ],
    ],
    [
        'title' => 'مدیریت سیستم',
        'items' => [
            ['label' => 'کارمندان فروش', 'href' => '/staff', 'icon' => 'shield', 'show' => $can('staff.view')],
            ['label' => 'روش‌های ارسال', 'href' => '/shipping-methods', 'icon' => 'truck', 'show' => $can('shipping.manage')],
            ['label' => 'ربات بله و تلگرام', 'href' => '/integrations/bots', 'icon' => 'send', 'show' => $can('bots.manage')],
            ['label' => 'صف کارها (Queue)', 'href' => '/system/jobs', 'icon' => 'layers', 'show' => $can('settings.manage') || $can('bots.manage')],
            ['label' => 'گزارش ممیزی (Audit)', 'href' => '/system/audit-logs', 'icon' => 'clipboard', 'show' => $can('audit.view')],
            ['label' => 'پشتیبان‌گیری و بازیابی', 'href' => '/system/backups', 'icon' => 'database', 'show' => $can('backups.manage')],
            ['label' => 'تنظیمات سیستم', 'href' => '/settings', 'icon' => 'settings', 'show' => $can('settings.manage')],
        ],
    ],
];
?>
<aside
  class="fixed inset-y-0 right-0 z-40 w-64 bg-surface border-l border-line flex flex-col transition-transform duration-200 lg:translate-x-0"
  :class="sidebarOpen ? 'translate-x-0' : 'translate-x-full lg:translate-x-0'"
  aria-label="منوی اصلی"
>
  <div class="h-16 px-4 flex items-center justify-between border-b border-line shrink-0">
    <a href="<?= e(url('/dashboard')) ?>" class="flex items-center gap-2.5 min-w-0">
      <?php if ($logoLight || $logoDark): ?>
        <?php if ($logoLight): ?>
          <img src="<?= e($logoLight) ?>" alt="<?= e($brandName) ?>" class="h-8 w-auto max-w-[140px] object-contain <?= $logoDark ? 'dark:hidden' : '' ?>">
        <?php endif; ?>
        <?php if ($logoDark): ?>
          <img src="<?= e($logoDark) ?>" alt="<?= e($brandName) ?>" class="h-8 w-auto max-w-[140px] object-contain <?= $logoLight ? 'hidden dark:block' : '' ?>">
        <?php endif; ?>
      <?php else: ?>
        <span class="w-9 h-9 rounded-xl bg-primary text-primary-fg flex items-center justify-center font-bold text-base shrink-0">
          <?= e(mb_substr($brandName, 0, 1)) ?>
        </span>
      <?php endif; ?>
      <span class="font-bold text-sm text-ink truncate"><?= e($brandName) ?></span>
    </a>
    <button type="button" @click="sidebarOpen = false" class="lg:hidden btn-ghost p-1.5" aria-label="بستن منو">
      <?= icon('x', 'w-5 h-5') ?>
    </button>
  </div>

  <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-5">
    <?php foreach ($navGroups as $group): ?>
      <?php $visible = array_filter($group['items'], static fn(array $i): bool => $i['show']); ?>
      <?php if ($visible === []) continue; ?>
      <div>
        <div class="px-3 mb-2 text-[11px] font-semibold tracking-wide text-ink-muted/80"><?= e($group['title']) ?></div>
        <div class="space-y-1">
          <?php foreach ($visible as $item): ?>
            <a href="<?= e(url($item['href'])) ?>" class="<?= $isActive($item['href']) ? 'nav-link-active' : 'nav-link' ?>">
              <?= icon($item['icon'], 'w-[18px] h-[18px] shrink-0') ?>
              <span><?= e($item['label']) ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </nav>

  <?php if (!empty($currentUser)): ?>
  <div class="p-3 border-t border-line shrink-0">
    <a href="<?= e(url('/profile')) ?>" class="flex items-center gap-3 rounded-xl px-2.5 py-2 hover:bg-surface-muted transition-colors">
      <span class="w-9 h-9 rounded-full bg-primary-soft text-primary flex items-center justify-center font-bold text-xs shrink-0">
        <?= e(mb_substr((string) ($currentUser['full_name'] ?? 'ک'), 0, 1)) ?>
      </span>
      <div class="min-w-0 flex-1">
        <div class="text-xs font-semibold text-ink truncate"><?= e($currentUser['full_name'] ?? '') ?></div>
        <div class="text-[11px] text-ink-muted truncate"><?= e($currentUser['role_name_fa'] ?? '') ?></div>
      </div>
    </a>
  </div>
  <?php endif; ?>
</aside>
