<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\AuthService;
use App\Services\SearchService;

final class SearchController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly SearchService $search,
        private readonly Session $session,
        private readonly View $view
    ) {
    }

    public function index(Request $request): Response
    {
        $actor = $this->auth->user();
        $q = trim((string) $request->query('q', ''));
        $results = $this->search->search($actor, $q, 20);

        return Response::html($this->view->render('search/index', [
            'title' => $q !== '' ? 'جستجو: ' . $q : 'جستجوی سریع',
            'searchQuery' => $q,
            'results' => $results,
        ]));
    }

    public function api(Request $request): Response
    {
        $actor = $this->auth->user();
        $this->session->release();

        $q = trim((string) $request->query('q', ''));
        return Response::apiSuccess($this->search->search($actor, $q, 8));
    }
}
