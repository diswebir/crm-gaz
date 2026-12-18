<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\View;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Pure-PHP RTL Persian PDF generator backed by bundled mPDF v8.x (ADR-002).
 * Uses only local TTF fonts and strictly validated local branding paths (SSRF-safe).
 */
final class InvoicePdfService
{
    public function __construct(
        private readonly string $basePath,
        private readonly string $codeRoot,
        private readonly SettingService $settings,
        private readonly View $view
    ) {
    }

    /**
     * @param array<string, mixed> $invoice
     * @param array<int, array<string, mixed>> $items
     * @param array<string, mixed>|null $customer
     */
    public function render(array $invoice, array $items, ?array $customer, string $format = 'a4', int $thermalWidth = 80): string
    {
        $vendorAutoload = $this->codeRoot . '/vendor/autoload.php';
        if (!class_exists(Mpdf::class) && is_file($vendorAutoload)) {
            require_once $vendorAutoload;
        }

        $tempDir = $this->basePath . '/storage/cache/mpdf';
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $defaultConfig = (new ConfigVariables())->getDefaults();
        $fontDirs = $defaultConfig['fontDir'];
        $fontDirs[] = $this->codeRoot . '/assets/fonts/vazirmatn';

        $defaultFontConfig = (new FontVariables())->getDefaults();
        $fontData = $defaultFontConfig['fontdata'];
        $fontData['vazirmatn'] = [
            'R' => 'Vazirmatn-Regular.ttf',
            'B' => 'Vazirmatn-Bold.ttf',
            'useOTL' => 0xFF,
            'useKashida' => 75,
        ];

        $isThermal = $format === 'thermal';
        $tw = $thermalWidth === 58 ? 58 : 80;
        $config = [
            'mode' => 'utf-8',
            'tempDir' => $tempDir,
            'fontDir' => $fontDirs,
            'fontdata' => $fontData,
            'default_font' => 'vazirmatn',
            'autoScriptToLang' => false,
            'autoLangToFont' => false,
            'format' => $isThermal ? [$tw, 240] : 'A4',
            'margin_left' => $isThermal ? 3 : 12,
            'margin_right' => $isThermal ? 3 : 12,
            'margin_top' => $isThermal ? 3 : 12,
            'margin_bottom' => $isThermal ? 3 : 12,
            'curlAllowUnsafeSslRequests' => false,
        ];

        $mpdf = new Mpdf($config);
        $mpdf->SetDirectionality('rtl');
        $mpdf->SetTitle(($invoice['doc_type'] === 'proforma' ? 'پیش‌فاکتور ' : 'فاکتور ') . (string) $invoice['invoice_number']);

        if ($invoice['status'] === 'cancelled') {
            $mpdf->SetWatermarkText('ابطال‌شده', 0.12);
            $mpdf->showWatermarkText = true;
            $mpdf->watermark_font = 'vazirmatn';
        } elseif ($invoice['doc_type'] === 'proforma') {
            $mpdf->SetWatermarkText('پیش‌فاکتور', 0.10);
            $mpdf->showWatermarkText = true;
            $mpdf->watermark_font = 'vazirmatn';
        }

        $branding = $this->settings->branding();
        $logoPath = $this->resolveSafeLocalLogo((string) ($branding['company_logo'] ?? ''));

        $template = $isThermal ? 'invoices/print_thermal_pdf' : 'invoices/print_a4_pdf';
        $html = $this->view->render($template, [
            'invoice' => $invoice,
            'items' => $items,
            'customer' => $customer,
            'branding' => $branding,
            'logoPath' => $logoPath,
            'invoiceFooter' => $this->settings->getString('invoice_footer_text', ''),
        ], null);

        $mpdf->WriteHTML($html);
        return (string) $mpdf->Output('', Destination::STRING_RETURN);
    }

    /**
     * Resolve strictly local branding logo file (32-hex filename, no SSRF or traversal).
     */
    private function resolveSafeLocalLogo(string $filename): ?string
    {
        if (preg_match('/^[a-f0-9]{32}\.(png|jpg|jpeg)$/', $filename) !== 1) {
            return null;
        }
        $dir = realpath($this->basePath . '/storage/uploads/branding');
        if ($dir === false) {
            return null;
        }
        $candidate = realpath($dir . DIRECTORY_SEPARATOR . $filename);
        if ($candidate === false || !str_starts_with($candidate, $dir . DIRECTORY_SEPARATOR) || !is_file($candidate)) {
            return null;
        }
        return $candidate;
    }
}
