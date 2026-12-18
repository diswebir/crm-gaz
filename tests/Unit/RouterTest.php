<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Exceptions\HttpException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use Tests\TestCase;

final class RouterTest extends TestCase
{
    public function testStaticParameterizedAndMiddlewareOrder(): void
    {
        $router = new Router();
        $trace = [];

        $global = static function (Request $req, callable $next) use (&$trace): Response {
            $trace[] = 'global-before';
            $res = $next($req);
            $trace[] = 'global-after';
            return $res;
        };

        $groupMw = static function (Request $req, callable $next) use (&$trace): Response {
            $trace[] = 'group-before';
            $res = $next($req);
            $trace[] = 'group-after';
            return $res;
        };

        $routeMw = static function (Request $req, callable $next) use (&$trace): Response {
            $trace[] = 'route-before';
            return $next($req);
        };

        $router->group('/customers', [$groupMw], static function (Router $r) use (&$trace, $routeMw): void {
            $r->get('/{id:\d+}', static function (Request $req) use (&$trace): Response {
                $trace[] = 'handler:' . $req->intParam('id');
                return Response::apiSuccess(['id' => $req->intParam('id')]);
            }, [$routeMw]);
        });

        $req = new Request('GET', '/crm/customers/42', basePath: '/crm');
        $res = $router->dispatch($req, [$global]);

        $this->assertSame(200, $res->status());
        $this->assertSame(
            ['global-before', 'group-before', 'route-before', 'handler:42', 'group-after', 'global-after'],
            $trace
        );
        $decoded = json_decode($res->body(), true);
        $this->assertSame(42, $decoded['data']['id']);
    }

    public function testNotFoundAndMethodNotAllowed(): void
    {
        $router = new Router();
        $router->get('/items', static fn() => Response::html('ok'));

        $this->assertThrows(NotFoundException::class, static fn() => $router->dispatch(new Request('GET', '/missing')));

        $ex = $this->assertThrows(HttpException::class, static fn() => $router->dispatch(new Request('POST', '/items')));
        $this->assertSame(405, $ex->statusCode());
        $this->assertSame('GET', $ex->headers()['Allow'] ?? '');
    }
}
