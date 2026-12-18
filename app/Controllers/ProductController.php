<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Digits;
use App\Core\Exceptions\ConflictException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Repositories\InventoryMovementRepository;
use App\Repositories\ProductRepository;
use App\Services\AuthService;
use App\Services\InventoryService;
use App\Services\ProductService;

final class ProductController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly ProductService $products,
        private readonly ProductRepository $productRepo,
        private readonly InventoryService $inventory,
        private readonly InventoryMovementRepository $movements,
        private readonly Session $session,
        private readonly View $view
    ) {
    }

    public function index(Request $request): Response
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => trim((string) $request->query('status', '')),
            'low_stock' => trim((string) $request->query('low_stock', '')),
            'gaz_type' => trim((string) $request->query('gaz_type', '')),
        ];
        $page = max(1, (int) $request->query('page', 1));
        $result = $this->products->list($filters, $page, 20);

        return Response::html($this->view->render('products/index', [
            'title' => 'محصولات و انبار',
            'result' => $result,
            'filters' => $filters,
            'lowStockCount' => $this->productRepo->countLowStock(),
            'gazTypes' => ProductService::GAZ_TYPES,
        ]));
    }

    public function create(Request $request): Response
    {
        return Response::html($this->view->render('products/form', [
            'title' => 'افزودن محصول جدید',
            'product' => null,
            'gazTypes' => ProductService::GAZ_TYPES,
            'nutTypes' => ProductService::NUT_TYPES,
        ]));
    }

    public function store(Request $request): Response
    {
        $actor = $this->auth->user();
        $created = $this->products->create($actor, $request->post(), $request);
        $this->session->flash('success', 'محصول «' . $created['name'] . '» با موفقیت ثبت شد.');
        return Response::redirect($request->basePath() . '/products/' . (int) $created['id'], 302);
    }

    public function show(Request $request): Response
    {
        $id = (int) $request->param('id');
        $product = $this->products->findOrFail($id);
        $page = max(1, (int) $request->query('page', 1));
        $ledger = $this->movements->paginateByProduct($id, $page, 20);

        return Response::html($this->view->render('products/show', [
            'title' => $product['name'],
            'product' => $product,
            'ledger' => $ledger,
        ]));
    }

    public function edit(Request $request): Response
    {
        $product = $this->products->findOrFail((int) $request->param('id'));
        return Response::html($this->view->render('products/form', [
            'title' => 'ویرایش محصول: ' . $product['name'],
            'product' => $product,
            'gazTypes' => ProductService::GAZ_TYPES,
            'nutTypes' => ProductService::NUT_TYPES,
        ]));
    }

    public function update(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $updated = $this->products->update($actor, $id, $request->post(), $request);
        $this->session->flash('success', 'تغییرات محصول «' . $updated['name'] . '» ذخیره شد.');
        return Response::redirect($request->basePath() . '/products/' . $id, 302);
    }

    public function adjustStock(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $reason = trim((string) $request->input('reason', 'restock'));
        $rawQty = trim(Digits::toLatin((string) $request->input('quantity', '0')));
        $qty = is_numeric($rawQty) ? (int) $rawQty : 0;
        $note = trim((string) $request->input('note', ''));

        $delta = match ($reason) {
            'restock' => abs($qty),
            'damage' => -abs($qty),
            default => $qty,
        };

        try {
            $res = $this->inventory->adjustStock($actor, $id, $delta, $reason, $note, $request);
        } catch (ConflictException $e) {
            if ($request->wantsJson()) {
                throw $e;
            }
            $this->session->flash('error', $e->getMessage());
            return Response::redirect($request->basePath() . '/products/' . $id, 302);
        }

        if ($request->wantsJson()) {
            return Response::apiSuccess($res, 'موجودی با موفقیت به‌روزرسانی شد.');
        }

        $this->session->flash(
            'success',
            'موجودی انبار از ' . Digits::toPersian($res['qty_before']) . ' به ' . Digits::toPersian($res['qty_after']) . ' تغییر یافت.'
        );
        return Response::redirect($request->basePath() . '/products/' . $id, 302);
    }

    public function destroy(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $this->products->softDelete($actor, $id, $request);
        $this->session->flash('success', 'محصول با موفقیت حذف شد.');
        return Response::redirect($request->basePath() . '/products', 302);
    }

    public function search(Request $request): Response
    {
        // Release PHP session lock for concurrent autocomplete requests
        $this->session->release();

        $q = trim((string) $request->query('q', ''));
        $channel = trim((string) $request->query('channel', 'in_person'));
        $rows = $this->productRepo->searchActiveForPicker($q, 20);

        $items = array_map(static fn(array $p): array => [
            'id' => (int) $p['id'],
            'sku' => $p['sku'],
            'name' => $p['name'],
            'unit' => $p['unit'],
            'price_retail' => (int) $p['price_retail'],
            'price_online' => (int) $p['price_online'],
            'price_wholesale' => (int) $p['price_wholesale'],
            'unit_price' => ProductService::priceForChannel($p, $channel),
            'stock_qty' => (int) $p['stock_qty'],
            'low_stock' => (int) $p['stock_qty'] <= (int) $p['low_stock_threshold'],
        ], $rows);

        return Response::apiSuccess(['items' => $items]);
    }
}
