<?php
$canManage = in_array('staff.manage', (array) ($currentPermissions ?? []), true);
$canDelete = in_array('staff.delete', (array) ($currentPermissions ?? []), true);
$meId = (int) ($currentUser['id'] ?? 0);
$myLevel = (int) ($currentUser['hierarchy_level'] ?? 0);
$isSuper = ($currentUser['role_slug'] ?? '') === 'super_admin';
?>
<div class="space-y-5">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-ink">مدیریت کارمندان</h1>
      <p class="text-xs text-ink-muted mt-1 num">مجموع <?= e(fa($result['total'])) ?> کارمند فعال و غیرفعال</p>
    </div>
    <?php if ($canManage): ?>
      <a href="<?= e(url('/staff/create')) ?>" class="btn-primary self-start sm:self-auto">
        <?= icon('plus', 'w-4 h-4') ?>
        <span>افزودن کارمند</span>
      </a>
    <?php endif; ?>
  </div>

  <!-- Filters -->
  <form method="get" action="<?= e(url('/staff')) ?>" class="card card-body py-3.5">
    <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
      <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="جستجو نام، نام کاربری، موبایل..." class="input sm:col-span-2">
      <select name="role" class="select">
        <option value="">همه نقش‌ها</option>
        <?php foreach ($roles as $r): ?>
          <option value="<?= e($r['slug']) ?>" <?= $filters['role'] === $r['slug'] ? 'selected' : '' ?>><?= e($r['name_fa']) ?></option>
        <?php endforeach; ?>
      </select>
      <div class="flex gap-2">
        <select name="status" class="select flex-1">
          <option value="">همه وضعیت‌ها</option>
          <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>فعال</option>
          <option value="inactive" <?= $filters['status'] === 'inactive' ? 'selected' : '' ?>>غیرفعال</option>
        </select>
        <button type="submit" class="btn-secondary shrink-0">فیلتر</button>
      </div>
    </div>
  </form>

  <!-- Table -->
  <div class="card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="data-table">
        <thead>
          <tr>
            <th>نام و نام خانوادگی</th>
            <th>نام کاربری</th>
            <th>نقش</th>
            <th>موبایل</th>
            <th>مشتریان</th>
            <th>فاکتور نهایی</th>
            <th>وضعیت</th>
            <th>آخرین ورود</th>
            <th class="text-left">عملیات</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($result['items'])): ?>
            <tr>
              <td colspan="9" class="text-center py-10 text-ink-muted text-sm">هیچ کارمندی با این فیلتر یافت نشد.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($result['items'] as $u): ?>
              <?php
              $uid = (int) $u['id'];
              $canTouch = $canManage && ($isSuper || (int) $u['hierarchy_level'] < $myLevel);
              $isActive = (int) $u['is_active'] === 1;
              ?>
              <tr>
                <td>
                  <div class="font-semibold text-ink"><?= e($u['full_name']) ?></div>
                  <?php if (!empty($u['email'])): ?>
                    <div class="text-xs text-ink-muted" dir="ltr"><?= e($u['email']) ?></div>
                  <?php endif; ?>
                </td>
                <td dir="ltr" class="text-xs text-ink-muted"><?= e($u['username']) ?></td>
                <td>
                  <span class="<?= $u['role_slug'] === 'super_admin' ? 'badge-primary' : ($u['role_slug'] === 'sales_manager' ? 'badge-info' : 'badge-neutral') ?>">
                    <?= e($u['role_name_fa']) ?>
                  </span>
                </td>
                <td dir="ltr" class="num text-xs"><?= e(!empty($u['phone']) ? fa($u['phone']) : '—') ?></td>
                <td class="num font-medium"><?= e(fa((int) $u['customer_count'])) ?></td>
                <td class="num font-medium"><?= e(fa((int) $u['invoice_count'])) ?></td>
                <td>
                  <span class="<?= $isActive ? 'badge-success' : 'badge-danger' ?>">
                    <?= $isActive ? 'فعال' : 'غیرفعال' ?>
                  </span>
                </td>
                <td class="num text-xs text-ink-muted">
                  <?= !empty($u['last_login_at']) ? e(jdate($u['last_login_at'], 'Y/m/d H:i')) : 'هنوز وارد نشده' ?>
                </td>
                <td class="text-left">
                  <div class="flex items-center justify-end gap-1.5">
                    <?php if ($canTouch): ?>
                      <a href="<?= e(url('/staff/' . $uid . '/edit')) ?>" class="btn-ghost px-2 py-1 text-xs" title="ویرایش">ویرایش</a>
                    <?php endif; ?>
                    <?php if ($canTouch && $uid !== $meId): ?>
                      <form method="post" action="<?= e(url('/staff/' . $uid . '/toggle-active')) ?>" class="inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="is_active" value="<?= $isActive ? '0' : '1' ?>">
                        <button type="submit" class="btn-ghost px-2 py-1 text-xs <?= $isActive ? 'text-amber-700 dark:text-amber-400' : 'text-emerald-700 dark:text-emerald-400' ?>">
                          <?= $isActive ? 'غیرفعال' : 'فعال' ?>
                        </button>
                      </form>
                    <?php endif; ?>
                    <?php if ($canDelete && $isSuper && $uid !== $meId): ?>
                      <a href="<?= e(url('/staff/' . $uid . '/delete')) ?>" class="btn-ghost px-2 py-1 text-xs text-rose-600 dark:text-rose-400">حذف</a>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php
  $pagination = [
      'page' => $result['page'],
      'last_page' => $result['last_page'],
      'total' => $result['total'],
      'base_url' => url('/staff'),
      'query' => array_filter($filters),
  ];
  require __DIR__ . '/../partials/pagination.php';
  ?>
</div>
