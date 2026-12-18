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
use App\Repositories\ProductBatchRepository;
use App\Repositories\ProductRepository;
use App\Services\AuthService;
use App\Services\InventoryService;
use App\Services\ProductBatchService;
use App\Services\ProductImportService;
use App\Services\ProductService;

final class ProductController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly ProductService $products,
        private readonly ProductRepository $productRepo,
        private readonly InventoryService $inventory,
        private readonly InventoryMovementRepository $movements,
        private readonly ProductImportService $importer,
        private readonly ProductBatchRepository $batches,
        private readonly ProductBatchService $batchService,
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
            'expiringCount' => $this->batches->countExpiring(30),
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
            'batches' => $this->batches->forProduct($id),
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

    public function importForm(Request $request): Response
    {
        return Response::html($this->view->render('products/import', [
            'title' => 'ورود گروهی محصولات',
            'preview' => null,
        ]));
    }

    public function importTemplate(Request $request): Response
    {
        $this->session->release();
        $format = $request->query('format', 'xlsx') === 'csv' ? 'csv' : 'xlsx';
        $tpl = $this->importer->buildTemplate($format);
        return Response::binary($tpl['bytes'], $tpl['content_type'], 'attachment', $tpl['filename']);
    }

    public function importPreview(Request $request): Response
    {
        $file = $request->file('file');
        if ($file === null || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_file((string) $file['tmp_name'])) {
            throw new \App\Core\Exceptions\ValidationException(['file' => ['لطفاً یک فایل معتبر (.xlsx یا .csv) انتخاب و ارسال کنید.']]);
        }
        $bytes = (string) file_get_contents((string) $file['tmp_name']);
        $name = (string) ($file['name'] ?? 'import.xlsx');
        $mode = trim((string) $request->input('mode', 'upsert'));

        $preview = $this->importer->stagePreview($bytes, $name, $mode);
        return Response::html($this->view->render('products/import', [
            'title' => 'پیش‌نمایش ورود گروهی محصولات',
            'preview' => $preview,
        ]));
    }

    public function importCommit(Request $request): Response
    {
        $actor = $this->auth->user();
        $token = trim((string) $request->input('token', ''));
        $res = $this->importer->commit($actor, $token, $request);

        $this->session->flash(
            'success',
            'ورود گروهی انجام شد: ' . Digits::toPersian($res['created']) . ' محصول جدید و ' . Digits::toPersian($res['updated']) . ' محصول به‌روزرسانی شد.'
        );
        return Response::redirect($request->basePath() . '/products', 302);
    }

    public function expiring(Request $request): Response
    {
        $days = (int) $request->query('days', 30);
        if (!in_array($days, [15, 30, 60, 90], true)) {
            $days = 30;
        }
        return Response::html($this->view->render('products/expiring', [
            'title' => 'هشدار تاریخ انقضا و بچ‌ها',
            'days' => $days,
            'batches' => $this->batches->listExpiring($days),
        ]));
    }

    public function addBatch(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $created = $this->batchService->create($actor, $id, $request->post(), $request);
        $this->session->flash('success', 'بچ/سری تولید «' . $created['batch_code'] . '» ثبت شد.');
        return Response::redirect($request->basePath() . '/products/' . $id, 302);
    }

    public function updateBatch(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $batchId = (int) $request->param('batchId');
        $remaining = (int) Digits::toLatin(trim((string) $request->input('remaining_qty', '0')));
        $syncDelta = in_array((string) $request->input('sync_delta', '0'), ['1', 'true', 'on'], true);

        $this->batchService->updateRemaining($actor, $id, $batchId, $remaining, $syncDelta, $request);
        $this->session->flash('success', 'موجودی باقی‌مانده بچ به‌روزرسانی شد.');
        return Response::redirect($request->basePath() . '/products/' . $id, 302);
    }

    public function deleteBatch(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $batchId = (int) $request->param('batchId');
        $this->batchService->delete($actor, $id, $batchId, $request);
        $this->session->flash('success', 'بچ انتخاب‌شده حذف شد.');
        return Response::redirect($request->basePath() . '/products/' . $id, 302);
    }
}
