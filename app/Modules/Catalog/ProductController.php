<?php
declare(strict_types=1);

namespace App\Modules\Catalog;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Support\Audit;
use App\Support\Clock;
use App\Support\Money;
use App\Support\PersianText;

final class ProductController
{
    public const TYPE_LABELS = ['loghmeh' => 'لقمه‌ای', 'ardi' => 'آردی', 'angabini' => 'انگبینی', 'sugar_free' => 'بدون قند', 'gift' => 'کادویی'];
    public const NUT_LABELS = ['pistachio' => 'پسته', 'almond' => 'بادام', 'mixed' => 'مخلوط', 'none' => 'بدون مغز'];

    public function index(): void
    {
        Auth::requireLogin();
        $q = trim(PersianText::toEn((string)Request::query('q', '')));
        $type = (string)Request::query('type', '');
        $page = max(1, (int)Request::query('page', 1));
        $per = 20;
        $where = 'deleted_at IS NULL';
        $params = [];
        if ($q !== '') {
            $where .= ' AND (name LIKE ? OR sku LIKE ? OR barcode LIKE ?)';
            $like = '%' . $q . '%';
            $params = array_merge($params, [$like, $like, $like]);
        }
        if ($type !== '' && isset(self::TYPE_LABELS[$type])) {
            $where .= ' AND product_type = ?';
            $params[] = $type;
        }
        $total = (int)Database::val("SELECT COUNT(*) FROM products WHERE {$where}", $params);
        $products = Database::all(
            "SELECT * FROM products WHERE {$where} ORDER BY id DESC LIMIT {$per} OFFSET " . (($page - 1) * $per),
            $params
        );
        View::render('products/index', [
            'products' => $products,
            'q' => $q,
            'type' => $type,
            'page' => $page,
            'pages' => (int)max(1, ceil($total / $per)),
            'total' => $total,
            'typeLabels' => self::TYPE_LABELS,
        ]);
    }

    public function create(): void
    {
        Auth::requirePerm('products.manage');
        View::render('products/form', ['product' => null, 'typeLabels' => self::TYPE_LABELS, 'nutLabels' => self::NUT_LABELS]);
    }

    public function store(): void
    {
        Auth::requirePerm('products.manage');
        Session::setOld(Request::all());
        $data = $this->validatedProductInput();
        if (is_string($data)) {
            Session::flash('error', $data);
            redirect('/products/create');
        }
        $image = $this->saveProductImage();
        if ($image['ok'] === false && $image['error'] !== 'no_file') {
            Session::flash('error', $image['error']);
            redirect('/products/create');
        }
        $id = Database::tx(static function () use ($data, $image) {
            $id = Database::insert(
                'INSERT INTO products (sku, barcode, name, product_type, nut_type, nut_percent, weight_g, packaging,
                    base_price, price_online, price_wholesale, stock, low_stock_threshold, batch_no, expiry_date, image, is_active,
                    created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $data['sku'] !== '' ? $data['sku'] : 'TMP-' . bin2hex(random_bytes(4)),
                    $data['barcode'] ?: null,
                    $data['name'],
                    $data['product_type'],
                    $data['nut_type'],
                    $data['nut_type'] === 'none' ? null : $data['nut_percent'],
                    $data['weight_g'],
                    $data['packaging'] ?: null,
                    $data['base_price'],
                    $data['price_online'],
                    $data['price_wholesale'],
                    $data['stock'],
                    $data['low_stock_threshold'],
                    $data['batch_no'] ?: null,
                    $data['expiry_date'] ?: null,
                    $image['ok'] === true ? $image['path'] : null,
                    $data['is_active'],
                    Clock::nowUtcString(),
                    Clock::nowUtcString(),
                ]
            );
            if ($data['sku'] === '') {
                Database::execute('UPDATE products SET sku = ? WHERE id = ?', ['GAZ-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT), $id]);
            }
            return $id;
        });
        Audit::log('product.create', 'product', $id, ['name' => $data['name']]);
        Session::clearOld();
        Session::flash('success', 'محصول با موفقیت ثبت شد.');
        redirect('/products');
    }

    public function edit(string $id): void
    {
        Auth::requirePerm('products.manage');
        $product = $this->findProduct((int)$id);
        $movements = Database::all(
            'SELECT m.*, u.full_name AS user_name FROM stock_movements m LEFT JOIN users u ON u.id = m.created_by
             WHERE m.product_id = ? ORDER BY m.id DESC LIMIT 20',
            [(int)$product['id']]
        );
        View::render('products/form', ['product' => $product, 'movements' => $movements, 'typeLabels' => self::TYPE_LABELS, 'nutLabels' => self::NUT_LABELS]);
    }

    public function update(string $id): void
    {
        Auth::requirePerm('products.manage');
        $product = $this->findProduct((int)$id);
        Session::setOld(Request::all());
        $data = $this->validatedProductInput((int)$product['id']);
        if (is_string($data)) {
            Session::flash('error', $data);
            redirect('/products/' . $product['id'] . '/edit');
        }
        $image = $this->saveProductImage();
        if ($image['ok'] === false && $image['error'] !== 'no_file') {
            Session::flash('error', $image['error']);
            redirect('/products/' . $product['id'] . '/edit');
        }
        Database::execute(
            'UPDATE products SET sku = ?, barcode = ?, name = ?, product_type = ?, nut_type = ?, nut_percent = ?,
                weight_g = ?, packaging = ?, base_price = ?, price_online = ?, price_wholesale = ?,
                low_stock_threshold = ?, batch_no = ?, expiry_date = ?, image = COALESCE(?, image), is_active = ?, updated_at = ?
             WHERE id = ?',
            [
                $data['sku'] !== '' ? $data['sku'] : $product['sku'],
                $data['barcode'] ?: null,
                $data['name'],
                $data['product_type'],
                $data['nut_type'],
                $data['nut_type'] === 'none' ? null : $data['nut_percent'],
                $data['weight_g'],
                $data['packaging'] ?: null,
                $data['base_price'],
                $data['price_online'],
                $data['price_wholesale'],
                $data['low_stock_threshold'],
                $data['batch_no'] ?: null,
                $data['expiry_date'] ?: null,
                $image['ok'] === true ? $image['path'] : null,
                $data['is_active'],
                Clock::nowUtcString(),
                (int)$product['id'],
            ]
        );
        Audit::log('product.edit', 'product', (int)$product['id'], ['name' => $data['name']]);
        Session::clearOld();
        Session::flash('success', 'محصول ذخیره شد.');
        redirect('/products');
    }

    public function delete(string $id): void
    {
        Auth::requirePerm('products.manage');
        $product = $this->findProduct((int)$id);
        Database::execute('UPDATE products SET deleted_at = ?, updated_at = ? WHERE id = ?', [
            Clock::nowUtcString(),
            Clock::nowUtcString(),
            (int)$product['id'],
        ]);
        Audit::log('product.delete', 'product', (int)$product['id'], ['name' => $product['name']]);
        Session::flash('success', 'محصول حذف شد (soft delete — در گزارش‌های تاریخی حفظ می‌شود).');
        redirect('/products');
    }

    public function stockIn(string $id): void
    {
        Auth::requirePerm('products.manage');
        $product = $this->findProduct((int)$id);
        $qty = (int)PersianText::toEn((string)Request::input('qty', '0'));
        $note = trim((string)Request::input('note', ''));
        if ($qty <= 0) {
            Session::flash('error', 'تعداد باید بزرگ‌تر از صفر باشد.');
            redirect('/products/' . $product['id'] . '/edit');
        }
        StockService::stockIn((int)$product['id'], $qty, $note);
        Session::flash('success', 'موجودی با موفقیت افزایش یافت.');
        redirect('/products/' . $product['id'] . '/edit');
    }

    // ---- helpers ----------------------------------------------------------

    /** @return array<string,mixed>|string */
    private function validatedProductInput(?int $excludeId = null): array|string
    {
        $name = trim((string)Request::input('name', ''));
        $sku = trim(PersianText::toEn((string)Request::input('sku', '')));
        $productType = (string)Request::input('product_type', 'loghmeh');
        $nutType = (string)Request::input('nut_type', 'none');
        $nutPercent = (int)PersianText::toEn((string)Request::input('nut_percent', '0'));
        $weightG = (int)PersianText::toEn((string)Request::input('weight_g', '0'));
        $packaging = trim((string)Request::input('packaging', ''));
        $basePrice = Money::parse(Request::input('base_price', '0'));
        $priceOnline = Money::parse(Request::input('price_online', '0'));
        $priceWholesale = Money::parse(Request::input('price_wholesale', '0'));
        $stock = (int)PersianText::toEn((string)Request::input('stock', '0'));
        $lowStock = (int)PersianText::toEn((string)Request::input('low_stock_threshold', '10'));
        $batchNo = trim((string)Request::input('batch_no', ''));
        $expiry = trim(PersianText::toEn((string)Request::input('expiry_date', '')));
        $isActive = Request::input('is_active') ? 1 : 0;

        if (mb_strlen($name) < 2) {
            return 'نام محصول را کامل وارد کنید.';
        }
        if (!isset(self::TYPE_LABELS[$productType]) || !isset(self::NUT_LABELS[$nutType])) {
            return 'نوع محصول یا خشکبار نامعتبر است.';
        }
        if ($nutType !== 'none' && ($nutPercent < 1 || $nutPercent > 100)) {
            return 'درصد مغز باید بین ۱ تا ۱۰۰ باشد.';
        }
        if ($basePrice < 0 || $priceOnline < 0 || $priceWholesale < 0) {
            return 'قیمت‌ها نمی‌توانند منفی باشند.';
        }
        if ($sku !== '') {
            $exists = Database::val('SELECT id FROM products WHERE sku = ?' . ($excludeId ? ' AND id <> ?' : ''), $excludeId ? [$sku, $excludeId] : [$sku]);
            if ($exists !== null) {
                return 'این کد محصول (SKU) قبلاً ثبت شده است.';
            }
        }
        if ($expiry !== '') {
            if (!preg_match('#^(\d{4})/(\d{1,2})/(\d{1,2})$#', $expiry, $m) || !\App\Support\Jalali::isValid((int)$m[1], (int)$m[2], (int)$m[3])) {
                return 'تاریخ انقضای جلالی معتبر نیست (مثال: 1405/06/30).';
            }
            $g = \App\Support\Jalali::jalaliToGregorian((int)$m[1], (int)$m[2], (int)$m[3]);
            $expiry = sprintf('%04d-%02d-%02d', $g['gy'], $g['gm'], $g['gd']);
        }
        return [
            'name' => $name, 'sku' => $sku, 'barcode' => trim((string)Request::input('barcode', '')),
            'product_type' => $productType, 'nut_type' => $nutType, 'nut_percent' => $nutPercent,
            'weight_g' => max(0, $weightG), 'packaging' => $packaging,
            'base_price' => $basePrice, 'price_online' => $priceOnline, 'price_wholesale' => $priceWholesale,
            'stock' => max(0, $stock), 'low_stock_threshold' => max(0, $lowStock),
            'batch_no' => $batchNo, 'expiry_date' => $expiry, 'is_active' => $isActive,
        ];
    }

    private function findProduct(int $id): array
    {
        $product = Database::row('SELECT * FROM products WHERE id = ? AND deleted_at IS NULL LIMIT 1', [$id]);
        if ($product === null) {
            throw new \App\Core\HttpException(404, 'not_found');
        }
        return $product;
    }

    /** @return array{ok:bool, path?:string, error?:string} */
    private function saveProductImage(): array
    {
        $file = Request::file('image');
        if ($file === null) {
            return ['ok' => false, 'error' => 'no_file'];
        }
        if ($file['size'] > 2 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'حجم تصویر بیش از ۲ مگابایت است.'];
        }
        $mime = (string)(new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $ext = match ($mime) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            default => null,
        };
        if ($ext === null) {
            return ['ok' => false, 'error' => 'فرمت تصویر باید PNG/JPEG/WEBP باشد.'];
        }
        $dir = \App\Core\Config::basePath() . '/uploads/products';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $name = 'product-' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (!@move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
            return ['ok' => false, 'error' => 'ذخیره تصویر ممکن نشد.'];
        }
        return ['ok' => true, 'path' => 'uploads/products/' . $name];
    }
}
