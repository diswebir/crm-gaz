<div class="space-y-6">
  <div>
    <h1 class="text-xl font-bold text-ink">اعلانات و پیام‌های داخلی</h1>
    <p class="text-xs text-ink-muted mt-1">اطلاعیه‌های مدیریتی و پیام‌های تیمی</p>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    <div class="lg:col-span-<?= $canManage ? '2' : '3' ?> space-y-3">
      <?php if (empty($items)): ?>
        <div class="card card-body text-center py-10 text-sm text-ink-muted">هیچ اعلانی برای شما وجود ندارد.</div>
      <?php else: ?>
        <?php foreach ($items as $a): ?>
          <?php
          $isUnread = empty($a['read_at']);
          $border = match ($a['priority']) {
              'urgent' => 'border-r-4 border-r-rose-500',
              'important' => 'border-r-4 border-r-amber-500',
              default => 'border-r-4 border-r-primary',
          };
          ?>
          <div class="card card-body space-y-2 <?= $border ?> <?= $isUnread ? 'bg-primary-soft/20' : '' ?>">
            <div class="flex items-start justify-between gap-3">
              <div>
                <div class="flex items-center gap-2">
                  <h2 class="font-bold text-sm text-ink"><?= e($a['title']) ?></h2>
                  <?php if ($isUnread): ?><span class="badge-primary text-[10px]">جدید</span><?php endif; ?>
                  <?php if ($a['priority'] === 'urgent'): ?><span class="badge-danger text-[10px]">فوری</span><?php endif; ?>
                  <?php if ($a['priority'] === 'important'): ?><span class="badge-warning text-[10px]">مهم</span><?php endif; ?>
                </div>
                <div class="text-[11px] text-ink-muted mt-0.5 num"><?= e($a['author_name_snapshot']) ?> · <?= e(jdate($a['created_at'], 'Y/m/d H:i')) ?></div>
              </div>
              <div class="flex items-center gap-1.5 shrink-0">
                <?php if ($isUnread): ?>
                  <form method="post" action="<?= e(url('/announcements/' . (int) $a['id'] . '/read')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn-secondary py-1 px-2 text-[11px]">خواندم</button>
                  </form>
                <?php endif; ?>
                <?php if ($canManage): ?>
                  <form method="post" action="<?= e(url('/announcements/' . (int) $a['id'] . '/delete')) ?>" onsubmit="return confirm('حذف این اعلان؟');">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn-ghost p-1 text-rose-600"><?= icon('trash', 'w-3.5 h-3.5') ?></button>
                  </form>
                <?php endif; ?>
              </div>
            </div>
            <div class="text-xs text-ink leading-relaxed whitespace-pre-line"><?= e($a['body']) ?></div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <?php if ($canManage): ?>
      <form method="post" action="<?= e(url('/announcements')) ?>" class="card card-body space-y-3 text-xs self-start" x-data="{ target: 'all' }">
        <?= csrf_field() ?>
        <h2 class="font-bold text-sm text-ink">ارسال اعلان جدید</h2>
        <div><label class="label">عنوان *</label><input name="title" required class="input text-xs"></div>
        <div><label class="label">متن پیام *</label><textarea name="body" rows="4" required class="input text-xs"></textarea></div>
        <div class="grid grid-cols-2 gap-2">
          <div>
            <label class="label">اولویت</label>
            <select name="priority" class="select text-xs">
              <?php foreach ($priorities as $pk => $pl): ?><option value="<?= e($pk) ?>"><?= e($pl) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="label">مخاطب</label>
            <select name="target_type" x-model="target" class="select text-xs">
              <option value="all">همه کاربران</option>
              <option value="role">نقش خاص</option>
              <option value="user">کاربر خاص</option>
            </select>
          </div>
        </div>
        <div x-show="target === 'role'" x-cloak>
          <label class="label">انتخاب نقش</label>
          <select name="target_role_id" class="select text-xs">
            <?php foreach ($roles as $r): ?><option value="<?= (int) $r['id'] ?>"><?= e($r['name_fa']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div x-show="target === 'user'" x-cloak>
          <label class="label">انتخاب کاربر</label>
          <select name="target_user_id" class="select text-xs">
            <?php foreach ($staffList as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['full_name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div><label class="label">تاریخ انقضا (شمسی، اختیاری)</label><input name="expires_date" dir="ltr" placeholder="1405/12/29" class="input text-xs num"></div>
        <button type="submit" class="btn-primary w-full text-xs">انتشار اعلان</button>
      </form>
    <?php endif; ?>
  </div>
</div>
