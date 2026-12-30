<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Themes;
use Tests\TestCase;

/**
 * P3-T04: WCAG AA contrast audit across all 10 theme combinations
 * (5 palettes x light/dark), plus RTL/responsive/print static checks.
 */
final class ThemeContrastTest extends TestCase
{
    /** @return array<string, array<string, array{0:int,1:int,2:int}>> "palette:mode" => var => RGB */
    private function parseThemeBlocks(string $css): array
    {
        $blocks = [];
        preg_match_all('/:root(\.dark)?\[data-theme="(\w+)"\]\s*\{([^}]+)\}/s', $css, $matches, PREG_SET_ORDER);
        foreach ($matches as $m) {
            $mode = ($m[1] ?? '') === '.dark' ? 'dark' : 'light';
            $vars = [];
            preg_match_all('/(--[\w-]+):\s*(\d+)\s+(\d+)\s+(\d+)\s*;/', $m[3], $vm, PREG_SET_ORDER);
            foreach ($vm as $v) {
                $vars[$v[1]] = [(int) $v[2], (int) $v[3], (int) $v[4]];
            }
            $blocks[$m[2] . ':' . $mode] = $vars;
        }
        return $blocks;
    }

    private function luminance(array $rgb): float
    {
        $chan = static function (int $c): float {
            $c /= 255;
            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        return 0.2126 * $chan($rgb[0]) + 0.7152 * $chan($rgb[1]) + 0.0722 * $chan($rgb[2]);
    }

    private function contrast(array $a, array $b): float
    {
        $l1 = $this->luminance($a);
        $l2 = $this->luminance($b);
        if ($l1 < $l2) {
            [$l1, $l2] = [$l2, $l1];
        }
        return ($l1 + 0.05) / ($l2 + 0.05);
    }

    public function testAllTenThemeCombinationsPassWcagAAForText(): void
    {
        $css = (string) file_get_contents(CRM_ROOT . '/resources/css/input.css');
        $blocks = $this->parseThemeBlocks($css);

        // Exactly 5 palettes x 2 modes, no palette/mode missing.
        $this->assertCount(10, $blocks);
        foreach (array_keys(Themes::PALETTES) as $slug) {
            $this->assertArrayHasKey($slug . ':light', $blocks);
            $this->assertArrayHasKey($slug . ':dark', $blocks);
        }

        // Real text/background pairings used by components. --color-border is
        // decorative (1.3:1 by design) and intentionally excluded from text AA.
        $pairs = [
            ['--color-text', '--color-bg'],
            ['--color-text', '--color-surface'],
            ['--color-text', '--color-primary-soft'],
            ['--color-text', '--color-accent-soft'],
            ['--color-text-muted', '--color-surface'],
            ['--color-text-muted', '--color-bg'],
            ['--color-text-muted', '--color-primary-soft'],
            ['--color-primary-fg', '--color-primary'],
            ['--color-primary-fg', '--color-accent'],
            ['--color-primary', '--color-surface'],
            ['--color-accent', '--color-surface'],
        ];

        $globalMin = PHP_FLOAT_MAX;
        $globalMinCombo = '';
        foreach ($blocks as $combo => $vars) {
            foreach ($pairs as [$fg, $bg]) {
                $this->assertArrayHasKey($fg, $vars, $combo . ' missing ' . $fg);
                $this->assertArrayHasKey($bg, $vars, $combo . ' missing ' . $bg);
                $ratio = $this->contrast($vars[$fg], $vars[$bg]);
                if ($ratio < $globalMin) {
                    $globalMin = $ratio;
                    $globalMinCombo = $combo . ' ' . $fg . ' on ' . $bg;
                }
                $this->assertTrue(
                    $ratio >= 4.5,
                    sprintf('%s: %s on %s = %.2f (< WCAG AA 4.5)', $combo, $fg, $bg, $ratio)
                );
            }
        }
        // Documented floor at audit time was 5.02 (saffron-light primary on surface);
        // guard against silent palette regressions toward the threshold.
        $this->assertTrue($globalMin >= 4.75, 'minimum text contrast regressed: ' . $globalMinCombo . ' = ' . round($globalMin, 2));
    }

    public function testCompiledCssContainsAllPalettes(): void
    {
        $compiled = (string) file_get_contents(CRM_ROOT . '/assets/css/app.css');
        foreach (array_keys(Themes::PALETTES) as $slug) {
            // Minified Tailwind output drops the attribute quotes.
            $this->assertStringContains('[data-theme=' . $slug . ']', $compiled);
        }
        $this->assertStringContains('root.dark', $compiled);
    }

    public function testRtlResponsiveAndPrintStaticContract(): void
    {
        foreach (['app', 'auth', 'install', 'print'] as $layout) {
            $html = (string) file_get_contents(CRM_ROOT . '/app/Views/layouts/' . $layout . '.php');
            $this->assertStringContains('dir="rtl"', $html, 'layout ' . $layout . ' must be RTL');
            $this->assertStringContains('lang="fa"', $html, 'layout ' . $layout . ' must declare fa lang');
        }

        $head = (string) file_get_contents(CRM_ROOT . '/app/Views/partials/theme_head.php');
        $this->assertStringContains('name="viewport"', $head);
        $this->assertStringContains('width=device-width', $head);

        // Print contract: A4 + thermal 80mm/58mm sheet widths and print media block.
        $printCss = (string) file_get_contents(CRM_ROOT . '/assets/css/print.css');
        $this->assertStringContains('@media print', $printCss);
        $this->assertStringContains('width: 80mm', $printCss);
        $this->assertStringContains('width: 58mm', $printCss);

        // Physical-direction utilities are a reviewed, paired baseline in RTL
        // (sidebar right-0/pr-64, login icon left/pl, badge corner). Guard the
        // count so new physical utilities get an intentional review instead.
        $count = 0;
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(CRM_ROOT . '/app/Views', \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (!$file->isFile() || !str_ends_with($file->getFilename(), '.php')) {
                continue;
            }
            $count += (int) preg_match_all('/\b(?:ml|mr|pl|pr)-\d|\b(?:left|right)-\d/', (string) file_get_contents($file->getPathname()));
        }
        $this->assertTrue($count <= 8, 'physical-direction utility count grew beyond reviewed baseline: ' . $count);
    }
}
