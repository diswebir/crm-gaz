<?php
/** @var array $customers */
/** @var array $cities */
/** @var string $q */
/** @var string $channel */
/** @var string $city */
/** @var string $dateFrom */
/** @var string $dateTo */
/** @var int $page */
/** @var int $pages */
/** @var int $total */
/** @var array $channelLabels */
/** @var array $tiers */
/** @var array $products */
/** @var string $tier */
/** @var string $type */
/** @var string $minSpend */
/** @var string $maxSpend */
/** @var string $minOrders */
/** @var string $birthMonth */
/** @var string $lastFrom */
/** @var string $lastTo */
/** @var string $productId */
use App\Core\Rbac;
use App\Core\Csrf;
use App\Core\Auth;
$user = Auth::user();
$viewAll = Rbac::can('customers.view_all') || Rbac::can('customers.view_own');
$exportQuery = http_build_query(array_filter(['q' => $q, 'channel' => $channel, 'city' => $city, 'type' => $type, 'tier' => $tier, 'min_spend' => $minSpend, 'max_spend' => $maxSpend, 'min_orders' => $minOrders, 'birth_month' => $birthMonth, 'last_from' => $lastFrom, 'last_to' => $lastTo, 'product_id' => $productId, 'date_from' => $dateFrom, 'date_to' => $dateTo], static fn($v) => $v !== '' && $v !== null));
?>
<div class="page-head">
  <h1>مشتریان <span class="muted small">(<?= fa_digits($total) ?> نفر)</span></h1>
  <div class="actions">
    <a class="btn btn-ghost" href="<?= e(url('/customers/export.xlsx?' . $exportQuery)) ?>">⬇ Excel</a>
    <a class="btn btn-ghost" href="<?= e(url('/customers/export.pdf?' . $exportQuery)) ?>" target="_blank" rel="noopener">🖨 PDF</a>
    <a class="btn btn-primary" href="<?= e(url('/customers/create')) ?>">+ مشتری جدید</a>
  </div>
</div>

<form class="filters" method="get" action="<?= e(url('/customers')) ?>">
  <label class="field"><span>جستجو (نام / موبایل / کد ملی)</span>
    <input class="input" type="text" name="q" value="<?= e($q) ?>" placeholder="مثال: علی یا 0912...">
  </label>
  <label class="field"><span>کانال</span>
    <select class="input" name="channel">
      <option value="">همه</option>
      <?php foreach ($channelLabels as $key => $label): ?><option value="<?= e($key) ?>" <?= $channel === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label class="field"><span>شهر</span>
    <select class="input" name="city">
      <option value="">همه شهرها</option>
      <?php foreach ($cities as $c): ?><option value="<?= e($c) ?>" <?= $city === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label class="field"><span>نوع</span>
    <select class="input" name="type">
      <option value="">همه</option>
      <option value="individual" <?= $type === 'individual' ? 'selected' : '' ?>>حقیقی</option>
      <option value="organization" <?= $type === 'organization' ? 'selected' : '' ?>>حقوقی / سازمانی</option>
    </select>
  </label>
  <label class="field"><span>لول وفاداری</span>
    <select class="input" name="tier">
      <option value="">همه سطوح</option>
      <?php foreach ($tiers as $t): ?><option value="<?= (int)$t['id'] ?>" <?= (string)$tier === (string)$t['id'] ? 'selected' : '' ?>><?= e($t['name_fa']) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label class="field"><span>مجموع خرید از</span>
    <input class="input" type="text" name="min_spend" value="<?= e($minSpend) ?>" dir="ltr" style="text-align:left" inputmode="numeric" placeholder="مثلاً 100000000">
  </label>
  <label class="field"><span>تا</span>
    <input class="input" type="text" name="max_spend" value="<?= e($maxSpend) ?>" dir="ltr" style="text-align:left" inputmode="numeric" placeholder="مثلاً 2000000000">
  </label>
  <label class="field"><span>حداقل تعداد فاکتور</span>
    <input class="input" type="number" name="min_orders" value="<?= e($minOrders) ?>" dir="ltr" style="text-align:left" min="0" placeholder="0">
  </label>
  <label class="field"><span>ماه تولد <span class="muted small">(جلالی)</span></span>
    <select class="input" name="birth_month">
      <option value="">همه ماه‌ها</option>
      <?php foreach (\App\Support\Jalali::MONTHS_FA as $i => $m): ?><option value="<?= $i + 1 ?>" <?= (string)$birthMonth === (string)($i + 1) ? 'selected' : '' ?>><?= e($m) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label class="field"><span>آخرین خرید از <span class="muted small">(جلالی)</span></span>
    <input class="input" type="text" name="last_from" value="<?= e($lastFrom) ?>" dir="ltr" style="text-align:left" placeholder="1404/07/01" inputmode="numeric">
  </label>
  <label class="field"><span>تا آخرین خرید <span class="muted small">(جلالی)</span></span>
    <input class="input" type="text" name="last_to" value="<?= e($lastTo) ?>" dir="ltr" style="text-align:left" placeholder="1404/12/29" inputmode="numeric">
  </label>
  <label class="field"><span>محصول خریداری‌شده</span>
    <select class="input" name="product_id">
      <option value="">همه محصولات</option>
      <?php foreach ($products as $p): ?><option value="<?= (int)$p['id'] ?>" <?= (string)$productId === (string)$p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label class="field"><span>ثبت از تاریخ <span class="muted small">(جلالی)</span></span>
    <input class="input" type="text" name="date_from" value="<?= e($dateFrom) ?>" dir="ltr" style="text-align:left" placeholder="1404/01/01" inputmode="numeric">
  </label>
  <label class="field"><span>تا تاریخ</span>
    <input class="input" type="text" name="date_to" value="<?= e($dateTo) ?>" dir="ltr" style="text-align:left" placeholder="1404/12/29" inputmode="numeric">
  </label>
  <div class="field"><span>&nbsp;</span><button class="btn btn-ghost" type="submit">فیلتر</button> <a class="btn btn-ghost" href="<?= e(url('/customers')) ?>">پاک‌سازی</a></div>
</form>

<div class="table-wrap">
  <table class="table">
    <thead><tr><th>نام</th><th>موبایل</th><th>شهر</th><th>کانال</th><th>فروشنده اختصاص‌داده</th><th>لول</th><th>مجموع خرید</th><th>عضویت</th><th></th></tr></thead>
    <tbody>
      <?php if (!$customers): ?><tr class="empty-row"><td colspan="9">مشتری‌ای با این فیلتر یافت نشد.</td></tr><?php endif; ?>
      <?php foreach ($customers as $c): ?>
        <tr>
          <td><a href="<?= e(url('/customers/' . $c['id'])) ?>"><b><?= e($c['full_name']) ?></b></a>
            <?php if ($c['type'] === 'organization'): ?><span class="badge badge-b2b">سازمانی</span><?php endif; ?>
          </td>
          <td dir="ltr"><?= fa_digits(e($c['phone'])) ?></td>
          <td><?= e($c['city'] ?? '—') ?></td>
          <td><span class="badge badge-<?= e($c['channel']) ?>"><?= e($channelLabels[$c['channel']] ?? $c['channel']) ?></span></td>
          <td><?= e($c['assigned_name'] ?? '—') ?></td>
          <td><?php if (!empty($c['tier'])): ?><span class="tier-badge tier-<?= e($c['tier']['color']) ?>"><?= e($c['tier']['name_fa']) ?></span><?php else: ?><span class="muted">—</span><?php endif; ?></td>
          <td dir="ltr" style="text-align:left"><?= $c['agg_ltv'] !== null ? fa_money((int)$c['agg_ltv']) : '—' ?></td>
          <td class="muted"><?= e(fa_date($c['created_at'], 'date')) ?></td>
          <td class="actions-cell"><a class="btn btn-ghost btn-sm" href="<?= e(url('/customers/' . $c['id'])) ?>">پرونده</a></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php $query = array_filter(['q' => $q, 'channel' => $channel, 'city' => $city, 'type' => $type, 'tier' => $tier, 'min_spend' => $minSpend, 'max_spend' => $maxSpend, 'min_orders' => $minOrders, 'birth_month' => $birthMonth, 'last_from' => $lastFrom, 'last_to' => $lastTo, 'product_id' => $productId, 'date_from' => $dateFrom, 'date_to' => $dateTo], static fn($v) => $v !== '' && $v !== null); require __DIR__ . '/../partials/pagination.php'; ?>

<details class="card" style="margin-top:var(--space-4)">
  <summary style="cursor:pointer;font-weight:700">⚡ افزودن سریع مشتری (پیشخوان فروشگاه)</summary>
  <form method="post" action="<?= e(url('/customers/quick-add')) ?>" style="margin-top:12px">
    <?= Csrf::field() ?>
    <div class="form-grid">
      <div class="field">
        <label for="qa-name">نام <span style="color:var(--color-danger)">*</span></label>
        <input class="input" name="full_name" id="qa-name" required placeholder="نام و نام خانوادگی">
      </div>
      <div class="field">
        <label for="qa-phone">موبایل <span style="color:var(--color-danger)">*</span></label>
        <input class="input" name="phone" id="qa-phone" required dir="ltr" style="text-align:left" placeholder="09121234567" inputmode="numeric">
      </div>
      <div class="field">
        <label for="qa-channel">کانال</label>
        <select class="input" name="channel" id="qa-channel">
          <?php foreach ($channelLabels as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="field"><span>&nbsp;</span><button class="btn btn-primary" type="submit">ثبت سریع</button></div>
    </div>
  </form>
</details>
