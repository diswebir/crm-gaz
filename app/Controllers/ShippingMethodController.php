<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\AuthService;
use App\Services\ShippingMethodService;

final class ShippingMethodController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly ShippingMethodService $shipping,
        private readonly Session $session,
        private readonly View $view
    ) {
    }

    public function index(Request $request): Response
    {
        return Response::html($this->view->render('shipping/index', [
            'title' => 'روش‌های ارسال',
            'methods' => $this->shipping->all(),
        ]));
    }

    public function store(Request $request): Response
    {
        $created = $this->shipping->create($this->auth->user(), $request->post(), $request);
        $this->session->flash('success', 'روش ارسال «' . $created['name'] . '» اضافه شد.');
        return Response::redirect($request->basePath() . '/shipping-methods', 302);
    }

    public function update(Request $request): Response
    {
        $id = (int) $request->param('id');
        $updated = $this->shipping->update($this->auth->user(), $id, $request->post(), $request);
        $this->session->flash('success', 'روش ارسال «' . $updated['name'] . '» به‌روزرسانی شد.');
        return Response::redirect($request->basePath() . '/shipping-methods', 302);
    }

    public function toggle(Request $request): Response
    {
        $id = (int) $request->param('id');
        $updated = $this->shipping->toggle($this->auth->user(), $id, $request);
        $state = (int) $updated['is_active'] === 1 ? 'فعال' : 'غیرفعال';
        $this->session->flash('success', 'روش ارسال «' . $updated['name'] . '» ' . $state . ' شد.');
        return Response::redirect($request->basePath() . '/shipping-methods', 302);
    }

    public function destroy(Request $request): Response
    {
        $id = (int) $request->param('id');
        $this->shipping->softDelete($this->auth->user(), $id, $request);
        $this->session->flash('success', 'روش ارسال با موفقیت حذف شد.');
        return Response::redirect($request->basePath() . '/shipping-methods', 302);
    }
}
