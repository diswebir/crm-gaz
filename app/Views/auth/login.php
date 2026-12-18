<?php
$brandName = (string) ($branding['brand_name'] ?? 'سیستم مدیریت فروش گز');
$tagline = (string) ($branding['brand_tagline'] ?? '');
$logoLight = $branding['logo_light_url'] ?? null;
$logoDark = $branding['logo_dark_url'] ?? null;
?>
<div class="card overflow-hidden">
  <div class="card-body p-6 sm:p-8 space-y-6">
    <div class="flex items-start justify-between gap-3">
      <div class="flex items-center gap-3 min-w-0">
        <?php if ($logoLight || $logoDark): ?>
          <?php if ($logoLight): ?>
            <img src="<?= e($logoLight) ?>" alt="<?= e($brandName) ?>" class="h-11 w-auto max-w-[140px] object-contain <?= $logoDark ? 'dark:hidden' : '' ?>">
          <?php endif; ?>
          <?php if ($logoDark): ?>
            <img src="<?= e($logoDark) ?>" alt="<?= e($brandName) ?>" class="h-11 w-auto max-w-[140px] object-contain <?= $logoLight ? 'hidden dark:block' : '' ?>">
          <?php endif; ?>
        <?php else: ?>
          <div class="w-11 h-11 rounded-2xl bg-primary text-primary-fg flex items-center justify-center font-bold text-lg shrink-0 shadow-soft">
            <?= e(mb_substr($brandName, 0, 1)) ?>
          </div>
        <?php endif; ?>
        <div class="min-w-0">
          <h1 class="text-lg font-bold text-ink truncate"><?= e($brandName) ?></h1>
          <?php if ($tagline !== ''): ?>
            <p class="text-xs text-ink-muted truncate mt-0.5"><?= e($tagline) ?></p>
          <?php else: ?>
            <p class="text-xs text-ink-muted mt-0.5">ورود به پنل مدیریت فروش و مشتریان</p>
          <?php endif; ?>
        </div>
      </div>

      <button
        type="button"
        onclick="window.CrmGaz && window.CrmGaz.toggleDarkMode()"
        class="btn-ghost p-2 shrink-0"
        title="تغییر حالت روشن/تیره"
        aria-label="تغییر حالت روشن/تیره"
      >
        <span class="dark:hidden"><?= icon('moon', 'w-4 h-4') ?></span>
        <span class="hidden dark:inline"><?= icon('sun', 'w-4 h-4') ?></span>
      </button>
    </div>

    <form method="post" action="<?= e(url('/login')) ?>" class="space-y-4">
      <?= csrf_field() ?>

      <div>
        <label class="label" for="identity">نام کاربری یا ایمیل</label>
        <input
          id="identity"
          name="identity"
          type="text"
          dir="ltr"
          required
          autofocus
          autocomplete="username"
          value="<?= e(old('identity')) ?>"
          class="input <?= has_error('identity') ? 'input-error' : '' ?>"
          placeholder="username"
        >
        <?= field_error('identity') ?>
      </div>

      <div x-data="{ show: false }">
        <label class="label" for="password">رمز عبور</label>
        <div class="relative">
          <input
            id="password"
            name="password"
            :type="show ? 'text' : 'password'"
            dir="ltr"
            required
            autocomplete="current-password"
            class="input pl-10 <?= has_error('password') ? 'input-error' : '' ?>"
            placeholder="••••••••"
          >
          <button
            type="button"
            @click="show = !show"
            class="absolute inset-y-0 left-2.5 flex items-center text-ink-muted hover:text-ink"
            :aria-label="show ? 'مخفی کردن رمز عبور' : 'نمایش رمز عبور'"
          >
            <?= icon('eye', 'w-4 h-4') ?>
          </button>
        </div>
        <?= field_error('password') ?>
      </div>

      <button type="submit" class="btn-primary w-full py-3">
        <span>ورود به حساب کاربری</span>
        <?= icon('arrow-left', 'w-4 h-4') ?>
      </button>
    </form>
  </div>
</div>
