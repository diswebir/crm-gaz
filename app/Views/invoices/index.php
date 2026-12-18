<?php
use App\Services\CustomerService;

$canCreate = in_array('invoices.create', (array) ($currentPermissions ?? []), true);
$docBadge = static function (string $dt, string $st): array {
    if ($st === 'cancelled') {
        return ['ابطال‌شده', 'badge-danger'];
    }
    return $dt === 'proforma' ? ['پیش‌فاکتور', 'badge-info'] : ['فاکتور قطعی', 'badge-success'];
};
$payBadge = static fn(string $ps): array => match ($ps) {
    'paid' => ['تسویه‌شده', 'badge-success'],
    'partial' => ['پرداخت جزئی', 'badge-warning'],
    default => ['پرداخت‌نشده', 'badge-neutral'],
};
?>
<div class="space-y-5">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-ink">فاکتورها و پیش‌فاکتورها</h1>
      <p class="text-xs text-ink-muted mt-1 num">مجموع <?= e(fa($result['total'])) ?> سند</p>
    </div>
    <?php if ($canCreate): ?>
      <a href="<?= e(url('/invoices/create')) ?>" class="btn-primary self-start sm:self-auto">
        <?= icon('plus', 'w-4 h-4') ?>
        <span>صدور فاکتور جدید</span>
      </a>
    <?php endif; ?>
  </div>

  <!-- Filters -->
  <form method="get" action="<?= e(url('/invoices')) ?>" class="card card-body py-3.5 space-y-3">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
      <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="شماره فاکتور، نام مشتری، کد رهگیری..." class="input lg:col-span-2">
      <select name="doc_type" class="select">
        <option value="">همه انواع سند</option>
        <option value="invoice" <?= $filters['doc_type'] === 'invoice' ? 'selected' : '' ?>>فاکتور قطعی</option>
        <option value="proforma" <?= $filters['doc_type'] === 'proforma' ? 'selected' : '' ?>>پیش‌فاکتور</option>
      </select>
      <select name="status" class="select">
        <option value="">همه وضعیت‌ها</option>
        <option value="finalized" <?= $filters['status'] === 'finalized' ? 'selected' : '' ?>>نهایی / قطعی</option>
        <option value="draft" <?= $filters['status'] === 'draft' ? 'selected' : '' ?>>پیش‌نویس</option>
        <option value="cancelled" <?= $filters['status'] === 'cancelled' ? 'selected' : '' ?>>ابطال‌شده</option>
      </select>
      <select name="payment_status" class="select">
        <option value="">همه وضعیت‌های پرداخت</option>
        <?php foreach ($paymentStatuses as $k => $lbl): ?>
          <option value="<?= e($k) ?>" <?= $filters['payment_status'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
      <select name="channel" class="select">
        <option value="">همه کانال‌ها</option>
        <?php foreach ($channels as $k => $lbl): ?>
          <option value="<?= e($k) ?>" <?= $filters['channel'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
        <?php endforeach; ?>
      </select>
      <input type="text" name="from" dir="ltr" value="<?= e($filters['from']) ?>" placeholder="از تاریخ (1405/01/01)" class="input num">
      <input type="text" name="to" dir="ltr" value="<?= e($filters['to']) ?>" placeholder="تا تاریخ (1405/12/29)" class="input num">
      <?php if ($canViewAll): ?>
        <select name="salesperson_id" class="select">
          <option value="">همه فروشندگان</option>
          <?php foreach ($staffList as $s): ?>
            <option value="<?= e((string) $s['id']) ?>" <?= (string) $filters['salesperson_id'] === (string) $s['id'] ? 'selected' : '' ?>><?= e($s['full_name']) ?></option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
      <button type="submit" class="btn-secondary">اعمال فیلتر</button>
    </div>
  </form>

  <!-- Table -->
  <div class="card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="data-table">
        <thead>
          <tr>
            <th>شماره سند</th>
            <th>مشتری</th>
            <th>کانال</th>
            <th>تاریخ صدور</th>
            <th>وضعیت</th>
            <th>پرداخت</th>
            <th>مبلغ کل</th>
            <?php if ($canViewAll): ?>
              <th>فروشنده</th>
            <?php endif; ?>
            <th class="text-left">عملیات</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($result['items'])): ?>
            <tr>
              <td colspan="<?= $canViewAll ? 9 : 8 ?>" class="text-center py-10 text-sm text-ink-muted">هیچ فاکتوری با این فیلتر یافت نشد.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($result['items'] as $inv): ?>
              <?php
              $iid = (int) $inv['id'];
              [$dLbl, $dCls] = $docBadge((string) $inv['doc_type'], (string) $inv['status']);
              [$pLbl, $pCls] = $payBadge((string) $inv['payment_status']);
              ?>
              <tr>
                <td dir="ltr" class="font-mono text-xs font-bold text-ink">
                  <a href="<?= e(url('/invoices/' . $iid)) ?>" class="hover:text-primary"><?= e($inv['invoice_number']) ?></a>
                </td>
                <td>
                  <div class="font-semibold text-ink text-xs"><?= e($inv['customer_name_snapshot']) ?></div>
                  <div class="text-[11px] text-ink-muted num" dir="ltr"><?= e(fa($inv['customer_phone_snapshot'])) ?></div>
                </td>
                <td class="text-xs text-ink-muted"><?= e(CustomerService::channelLabel((string) $inv['channel'])) ?></td>
                <td class="num text-xs text-ink-muted whitespace-nowrap"><?= e(jdate($inv['issued_at'], 'Y/m/d H:i')) ?></td>
                <td><span class="<?= e($dCls) ?>"><?= e($dLbl) ?></span></td>
                <td>
                  <?php if ($inv['doc_type'] === 'invoice' && $inv['status'] === 'finalized'): ?>
                    <span class="<?= e($pCls) ?>"><?= e($pLbl) ?></span>
                  <?php else: ?>
                    <span class="text-xs text-ink-muted">—</span>
                  <?php endif; ?>
                </td>
                <td class="num text-xs font-bold text-ink"><?= e(money((int) $inv['grand_total'], (string) $inv['currency_code'])) ?></td>
                <?php if ($canViewAll): ?>
                  <td class="text-xs text-ink-muted"><?= e($inv['salesperson_name_snapshot']) ?></td>
                <?php endif; ?>
                <td class="text-left">
                  <div class="flex items-center justify-end gap-1.5">
                    <a href="<?= e(url('/invoices/' . $iid)) ?>" class="btn-ghost px-2 py-1 text-xs">مشاهده</a>
                    <a href="<?= e(url('/invoices/' . $iid . '/print?format=a4')) ?>" target="_blank" class="btn-ghost px-2 py-1 text-xs" title="چاپ"><?= icon('printer', 'w-3.5 h-3.5') ?></a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <?php
    $pagination = [
        'page' => $result['page'],
        'last_page' => $result['last_page'],
        'total' => $result['total'],
        'base_url' => url('/invoices'),
        'query' => array_filter($filters, static fn($v): bool => $v !== ''),
    ];
    require __DIR__ . '/../partials/pagination.php';
    ?>
  </div>
</div>
