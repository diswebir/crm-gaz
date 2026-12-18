<?php
$persistThemeUrl = !empty($currentUser) ? url('/api/v1/preferences/theme') : '';
$searchApiUrl = url('/api/v1/search');
$baseUrl = rtrim(url('/'), '/');
?>
<header
  class="sticky top-0 z-20 h-16 bg-surface/90 backdrop-blur border-b border-line px-4 lg:px-6 flex items-center justify-between gap-3"
  x-data="{
    cmdOpen: false,
    cmdQ: '',
    cmdLoading: false,
    cmdIdx: 0,
    cmdTimer: null,
    cmdItems: [],
    openCmd() {
      this.cmdOpen = true;
      this.cmdIdx = 0;
      this.$nextTick(() => this.$refs.cmdInput && this.$refs.cmdInput.focus());
    },
    closeCmd() { this.cmdOpen = false; },
    onKey(e) {
      if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K' || e.code === 'KeyK')) {
        e.preventDefault();
        this.cmdOpen ? this.closeCmd() : this.openCmd();
      } else if (this.cmdOpen && e.key === 'Escape') {
        this.closeCmd();
      }
    },
    move(dir) {
      if (!this.cmdItems.length) return;
      this.cmdIdx = (this.cmdIdx + dir + this.cmdItems.length) % this.cmdItems.length;
    },
    go() {
      const it = this.cmdItems[this.cmdIdx];
      if (it && it.href) { window.location.href = it.href; }
      else if (this.cmdQ.trim() !== '') { window.location.href = <?= e(json_encode(url('/search'))) ?> + '?q=' + encodeURIComponent(this.cmdQ.trim()); }
    },
    runSearch() {
      clearTimeout(this.cmdTimer);
      const q = this.cmdQ.trim();
      if (q === '') { this.cmdItems = []; this.cmdLoading = false; return; }
      this.cmdLoading = true;
      this.cmdTimer = setTimeout(async () => {
        try {
          const res = await fetch(<?= e(json_encode($searchApiUrl)) ?> + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } });
          if (!res.ok) { this.cmdItems = []; return; }
          const json = await res.json();
          if (!json.ok || !json.data) { this.cmdItems = []; return; }
          const d = json.data;
          const b = <?= e(json_encode($baseUrl)) ?>;
          const list = [];
          (d.customers || []).forEach(c => list.push({ group: 'مشتری', title: c.company_name ? (c.company_name + ' — ' + c.full_name) : c.full_name, sub: c.phone || '', href: b + '/customers/' + c.id }));
          (d.invoices || []).forEach(i => list.push({ group: 'فاکتور', title: i.invoice_number, sub: i.customer_name_snapshot || '', href: b + '/invoices/' + i.id }));
          (d.products || []).forEach(p => list.push({ group: 'محصول', title: p.name, sub: p.sku || '', href: b + '/products/' + p.id }));
          (d.checks || []).forEach(ch => list.push({ group: 'چک', title: 'صیادی ' + ch.sayadi_id, sub: (ch.bank_name || '') + ' — ' + (ch.invoice_number || ''), href: b + '/invoices/' + ch.invoice_id }));
          (d.staff || []).forEach(s => list.push({ group: 'پرسنل', title: s.full_name, sub: s.role_name_fa || '', href: b + '/staff' }));
          this.cmdItems = list;
          this.cmdIdx = 0;
        } finally {
          this.cmdLoading = false;
        }
      }, 220);
    }
  }"
  @keydown.window="onKey($event)"
>
  <div class="flex items-center gap-3 flex-1 min-w-0">
    <button type="button" @click="sidebarOpen = true" class="lg:hidden btn-ghost p-2" aria-label="باز کردن منو">
      <?= icon('menu', 'w-5 h-5') ?>
    </button>

    <?php if (!empty($currentUser)): ?>
      <button
        type="button"
        @click="openCmd()"
        class="hidden sm:flex items-center justify-between gap-3 w-full max-w-sm rounded-xl border border-line bg-surface-muted/60 hover:bg-surface-muted px-3 py-2 text-xs text-ink-muted transition-colors"
      >
        <span class="flex items-center gap-2 truncate">
          <?= icon('search', 'w-4 h-4 shrink-0') ?>
          <span class="truncate">جستجوی سراسری (مشتری، فاکتور، محصول، چک...)</span>
        </span>
        <kbd dir="ltr" class="hidden md:inline-flex items-center rounded-md border border-line bg-surface px-1.5 py-0.5 text-[10px] font-mono text-ink-muted shrink-0">Ctrl K</kbd>
      </button>
      <button type="button" @click="openCmd()" class="sm:hidden btn-ghost p-2" aria-label="جستجو">
        <?= icon('search', 'w-4 h-4') ?>
      </button>
    <?php endif; ?>
  </div>

  <div class="flex items-center gap-2 shrink-0">
    <span class="hidden md:inline-flex items-center text-xs text-ink-muted px-2.5 py-1 rounded-lg bg-surface-muted num">
      <?= e(\App\Core\Jalali::format(now_utc(), 'l j F Y')) ?>
    </span>

    <?php if (!empty($currentUser)): ?>
      <a
        href="<?= e(url('/announcements')) ?>"
        class="btn-ghost p-2 relative"
        title="اعلانات داخلی"
        aria-label="اعلانات داخلی"
        x-data="{ unread: 0 }"
        x-init="fetch(<?= e(json_encode(url('/api/v1/announcements/unread-count'))) ?>).then(r => r.ok ? r.json() : null).then(j => { if (j && j.ok) unread = j.data.count; }).catch(() => {})"
      >
        <?= icon('bell', 'w-4 h-4') ?>
        <span x-show="unread > 0" x-cloak x-text="unread > 9 ? '9+' : unread" class="absolute -top-0.5 -left-0.5 min-w-[16px] h-4 px-1 rounded-full bg-rose-500 text-white text-[10px] font-bold flex items-center justify-center num"></span>
      </a>
    <?php endif; ?>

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

  <?php if (!empty($currentUser)): ?>
  <!-- Global Command Palette Modal (Ctrl+K / Cmd+K) -->
  <div x-show="cmdOpen" x-cloak class="fixed inset-0 z-50 flex items-start justify-center bg-black/50 p-4 pt-16 sm:pt-24" @click.self="closeCmd()">
    <div class="card w-full max-w-xl overflow-hidden shadow-2xl">
      <div class="flex items-center gap-2 px-4 py-3 border-b border-line">
        <?= icon('search', 'w-4 h-4 text-ink-muted shrink-0') ?>
        <input
          x-ref="cmdInput"
          type="search"
          x-model="cmdQ"
          @input="runSearch()"
          @keydown.arrow-down.prevent="move(1)"
          @keydown.arrow-up.prevent="move(-1)"
          @keydown.enter.prevent="go()"
          placeholder="نام مشتری، موبایل، شماره فاکتور، کد کالا، شناسه صیادی..."
          class="flex-1 bg-transparent text-sm text-ink placeholder:text-ink-muted focus:outline-none"
        >
        <button type="button" @click="closeCmd()" class="btn-ghost p-1 text-ink-muted" aria-label="بستن"><?= icon('x', 'w-4 h-4') ?></button>
      </div>
      <div class="max-h-80 overflow-y-auto divide-y divide-line">
        <template x-if="cmdLoading">
          <div class="p-6 text-center text-xs text-ink-muted">در حال جستجو...</div>
        </template>
        <template x-if="!cmdLoading && cmdQ.trim() === ''">
          <div class="p-6 text-center text-xs text-ink-muted">عبارتی وارد کنید تا با رعایت سطح دسترسی شما جستجو شود.</div>
        </template>
        <template x-if="!cmdLoading && cmdQ.trim() !== '' && cmdItems.length === 0">
          <div class="p-6 text-center text-xs text-ink-muted">نتیجه‌ای یافت نشد. برای مشاهده صفحه جستجو Enter بزنید.</div>
        </template>
        <template x-for="(it, i) in cmdItems" :key="i">
          <a
            :href="it.href"
            @mouseenter="cmdIdx = i"
            class="flex items-center justify-between gap-3 px-4 py-2.5 text-xs transition-colors"
            :class="i === cmdIdx ? 'bg-primary-soft/60 text-ink' : 'hover:bg-surface-muted text-ink'"
          >
            <div class="min-w-0">
              <div class="font-semibold truncate" x-text="it.title"></div>
              <div class="text-[11px] text-ink-muted truncate" x-text="it.sub"></div>
            </div>
            <span class="badge-neutral shrink-0 text-[10px]" x-text="it.group"></span>
          </a>
        </template>
      </div>
      <div class="px-4 py-2 border-t border-line bg-surface-muted/50 flex items-center justify-between text-[11px] text-ink-muted">
        <span>حرکت با ↑↓ · انتخاب با Enter · بستن با Esc</span>
        <a :href="<?= e(json_encode(url('/search'))) ?> + '?q=' + encodeURIComponent(cmdQ.trim())" class="text-primary hover:underline">صفحه کامل جستجو</a>
      </div>
    </div>
  </div>
  <?php endif; ?>
</header>
