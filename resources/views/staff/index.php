<?php
/** @var array $staff */
use App\Core\Rbac;
use App\Core\Auth;
$me = Auth::id();
?>
<div class="page-head">
  <h1>کارکنان <span class="muted small">(<?= fa_digits(count($staff)) ?>)</span></h1>
  <div class="actions">
    <?php if (Rbac::can('staff.transfer')): ?><a class="btn btn-ghost" href="<?= e(url('/staff/transfer')) ?>">انتقال مشتری بین فروشندگان</a><?php endif; ?>
    <?php if (Rbac::can('staff.create')): ?><a class="btn btn-primary" href="<?= e(url('/staff/create')) ?>">+ کارمند جدید</a><?php endif; ?>
  </div>
</div>

<div class="table-wrap">
  <table class="table">
    <thead><tr><th>نام</th><th>نام کاربری</th><th>نقش</th><th>موبایل</th><th>مشتریان</th><th>آخرین ورود</th><th>وضعیت</th><th></th></tr></thead>
    <tbody>
      <?php foreach ($staff as $u): ?>
        <tr>
          <td><b><?= e($u['full_name']) ?></b><?php if ((int)$u['id'] === (int)$me): ?> <span class="badge badge-muted">شما</span><?php endif; ?></td>
          <td dir="ltr"><code><?= e($u['username']) ?></code></td>
          <td><?= e($u['role_label']) ?></td>
          <td dir="ltr"><?= e($u['phone'] ?? '—') ?></td>
          <td dir="ltr" style="text-align:center"><?= fa_digits($u['customer_count']) ?></td>
          <td class="muted"><?= $u['last_login_at'] ? e(fa_date($u['last_login_at'], 'datetime')) : 'هرگز' ?></td>
          <td><?= (int)$u['is_active'] === 1 ? '<span class="badge badge-active">فعال</span>' : '<span class="badge badge-inactive">غیرفعال</span>' ?></td>
          <td class="actions-cell">
            <?php if (Rbac::can('staff.edit')): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('/staff/' . $u['id'] . '/edit')) ?>">ویرایش</a><?php endif; ?>
            <?php if ((int)$u['is_active'] === 1 && (int)$u['id'] !== (int)$me && Rbac::can('staff.deactivate')): ?><a class="btn btn-danger btn-sm" href="<?= e(url('/staff/' . $u['id'] . '/reassign')) ?>">غیرفعال‌سازی ایمن</a><?php endif; ?>
            <?php if ((int)$u['is_active'] === 0 && Rbac::can('staff.deactivate')): ?><form method="post" action="<?= e(url('/staff/' . $u['id'] . '/activate')) ?>" style="display:inline"><?= \App\Core\Csrf::field() ?><button class="btn btn-ghost btn-sm" type="submit">فعال‌سازی</button></form><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
