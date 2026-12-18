<?php
declare(strict_types=1);

namespace App\Support;

/** Dependency-free SVG charts (work with all 5 palettes via CSS variables). */
final class SvgChart
{
    /**
     * Vertical bar chart.
     * @param array<int,string> $labels fa labels
     * @param array<int,int|float> $values
     */
    public static function bar(array $labels, array $values, int $height = 180): string
    {
        $count = max(1, count($labels));
        $max = max($values ?: [1]);
        $max = $max > 0 ? $max : 1;
        $w = 64 * $count + 40;
        $chartH = $height - 42;
        $svg = '<svg class="chart-bar" viewBox="0 0 ' . $w . ' ' . $height . '" role="img" aria-label="نمودار فروش" xmlns="http://www.w3.org/2000/svg">';
        foreach ($labels as $i => $label) {
            $v = (float)($values[$i] ?? 0);
            $barH = (int)round(($v / $max) * $chartH);
            $x = 20 + $i * 64;
            $y = $chartH - $barH;
            $svg .= '<rect x="' . $x . '" y="' . $y . '" width="36" height="' . max(2, $barH) . '" rx="4" fill="var(--color-primary)" opacity="0.9"/>';
            $svg .= '<text x="' . ($x + 18) . '" y="' . ($chartH + 16) . '" text-anchor="middle" font-size="10" fill="var(--color-text-muted)">' . e(PersianText::toFa((string)$label)) . '</text>';
            $svg .= '<text x="' . ($x + 18) . '" y="' . ($y - 4) . '" text-anchor="middle" font-size="9" fill="var(--color-text-muted)">' . e(PersianText::toFa((string)(int)$v)) . '</text>';
        }
        $svg .= '<line x1="10" y1="' . $chartH . '" x2="' . ($w - 10) . '" y2="' . $chartH . '" stroke="var(--color-border)" stroke-width="1"/>';
        $svg .= '</svg>';
        return $svg;
    }

    /**
     * Horizontal bar chart (channel split).
     * @param array<int,string> $labels
     * @param array<int,int|float> $values
     */
    public static function horizontalBar(array $labels, array $values): string
    {
        $max = max($values ?: [1]);
        $max = $max > 0 ? $max : 1;
        $h = 28 * max(1, count($labels)) + 12;
        $svg = '<svg class="chart-hbar" viewBox="0 0 420 ' . $h . '" role="img" aria-label="فروش به تفکیک کانال" xmlns="http://www.w3.org/2000/svg">';
        foreach ($labels as $i => $label) {
            $v = (float)($values[$i] ?? 0);
            $barW = (int)round(($v / $max) * 240);
            $y = 6 + $i * 28;
            $svg .= '<text x="0" y="' . ($y + 12) . '" font-size="11" fill="var(--color-text)">' . e((string)$label) . '</text>';
            $svg .= '<rect x="84" y="' . $y . '" width="' . max(2, $barW) . '" height="14" rx="3" fill="var(--color-accent)"/>';
            $svg .= '<text x="' . (88 + $barW) . '" y="' . ($y + 12) . '" font-size="10" fill="var(--color-text-muted)">' . e(PersianText::toFa((string)(int)$v)) . '</text>';
        }
        $svg .= '</svg>';
        return $svg;
    }
}
