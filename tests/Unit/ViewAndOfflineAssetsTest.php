<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use Tests\TestCase;

final class ViewAndOfflineAssetsTest extends TestCase
{
    public function testViewEscapesHtmlAndRendersRtlLayout(): void
    {
        $session = Session::inMemory();
        $app = crm_bootstrap(CRM_ROOT, null, $session);
        /** @var View $view */
        $view = $app->make(View::class);

        $html = $view->render('errors/404', [
            'title' => 'تست',
            'message' => '<script>alert(1)</script>',
        ], 'layouts/auth');

        $this->assertStringContains('lang="fa" dir="rtl"', $html);
        $this->assertStringContains('assets/css/app.css', $html);
        $this->assertStringContains('assets/js/alpine.min.js', $html);
        $this->assertStringNotContains('<script>alert(1)</script>', $html);
        $this->assertStringContains('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function testUnknownRouteReturnsHtml404OrJson404(): void
    {
        $root = $this->createTempDir('v404_');
        mkdir($root . '/storage/config', 0755, true);
        file_put_contents($root . '/storage/config/app.php', "<?php return ['db' => ['driver' => 'sqlite', 'database' => ':memory:']];");
        file_put_contents($root . '/storage/config/installed.lock', 'locked');

        $app = crm_bootstrap($root, null, Session::inMemory());

        $htmlRes = $app->handle(new Request('GET', '/does-not-exist', server: ['HTTP_ACCEPT' => 'text/html']));
        $this->assertSame(404, $htmlRes->status());
        $this->assertStringContains('dir="rtl"', $htmlRes->body());
        $this->assertStringContains('۴۰۴', $htmlRes->body());

        $jsonRes = $app->handle(new Request('GET', '/does-not-exist', server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(404, $jsonRes->status());
        $decoded = json_decode($jsonRes->body(), true);
        $this->assertFalse($decoded['ok']);
        $this->assertSame('NOT_FOUND', $decoded['error']['code']);
    }

    public function testAllFrontendAssetsAreLocalAndZeroExternalCdns(): void
    {
        $required = [
            CRM_ROOT . '/assets/css/app.css',
            CRM_ROOT . '/assets/css/print.css',
            CRM_ROOT . '/assets/js/app.js',
            CRM_ROOT . '/assets/js/alpine.min.js',
            CRM_ROOT . '/assets/fonts/vazirmatn/Vazirmatn-Regular.woff2',
            CRM_ROOT . '/assets/fonts/vazirmatn/Vazirmatn-Bold.woff2',
            CRM_ROOT . '/assets/fonts/vazirmatn/Vazirmatn-Regular.ttf',
            CRM_ROOT . '/assets/fonts/vazirmatn/Vazirmatn-Bold.ttf',
        ];
        foreach ($required as $path) {
            $this->assertTrue(is_file($path), "Missing local asset: {$path}");
            $this->assertGreaterThan(0, filesize($path), "Empty local asset: {$path}");
        }

        // Verify all 5 theme selectors are present in compiled app.css
        $css = (string) file_get_contents(CRM_ROOT . '/assets/css/app.css');
        foreach (['pistachio', 'saffron', 'turquoise', 'slate', 'charcoal'] as $palette) {
            $this->assertStringContains("data-theme={$palette}", str_replace('"', '', $css), "Missing theme {$palette} in app.css");
        }

        // Scan views and CSS for any external CDN link/script/import (SVG xmlns="http://www.w3.org/2000/svg" is excluded)
        $dirs = [CRM_ROOT . '/app/Views', CRM_ROOT . '/assets/css'];
        foreach ($dirs as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                $content = (string) file_get_contents($file->getPathname());
                $this->assertMatchesRegularExpression('/^(?!.*(?:href|src)\s*=\s*["\']https?:\/\/)/is', $content, 'External URL found in ' . $file->getPathname());
                $this->assertMatchesRegularExpression('/^(?!.*@import\s+url\(["\']?https?:\/\/)/is', $content, 'External @import found in ' . $file->getPathname());
            }
        }
    }
}
