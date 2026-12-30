<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Minimal OOXML (xlsx) writer — no external dependencies.
 * Supports multiple sheets, RTL sheet views, numeric + inline-string cells.
 */
final class Xlsx
{
    /**
     * @param array<int,array{name:string, rows:array<int,array<int,string>>, rtl?:bool}> $sheets
     */
    public static function build(array $sheets): string
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('افزونهٔ zip نصب نیست؛ امکان ساخت خروجی Excel وجود ندارد.');
        }
        $escape = static fn(string $v): string => htmlspecialchars($v, ENT_XML1, 'UTF-8');

        $sheetXmls = [];
        $workbookSheets = '';
        $workbookRels = '';
        $contentOverrides = '';
        foreach (array_values($sheets) as $i => $sheet) {
            $idx = $i + 1;
            $cols = range('A', 'Z'); // up to 26 columns — plenty for CRM exports
            $bodyRows = '';
            foreach (($sheet['rows'] ?? []) as $ri => $row) {
                $bodyRows .= '<row r="' . ($ri + 1) . '">';
                $ci = 0;
                foreach ($row as $cell) {
                    $ref = $cols[$ci] . ($ri + 1);
                    $cellStr = (string)$cell;
                    if ($cellStr !== '' && preg_match('/^-?\d+$/', $cellStr) === 1) {
                        $bodyRows .= '<c r="' . $ref . '"><v>' . $cellStr . '</v></c>';
                    } elseif ($cellStr !== '' && is_numeric($cellStr)) {
                        $bodyRows .= '<c r="' . $ref . '"><v>' . (string)(float)$cellStr . '</v></c>';
                    } else {
                        $bodyRows .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . $escape($cellStr) . '</t></is></c>';
                    }
                    $ci++;
                }
                $bodyRows .= '</row>';
            }
            $rtl = ($sheet['rtl'] ?? false) ? '<sheetViews><sheetView rightToLeft="1" workbookViewId="0"/></sheetViews>' : '<sheetViews><sheetView workbookViewId="0"/></sheetViews>';
            $sheetXmls['xl/worksheets/sheet' . $idx . '.xml'] =
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                . $rtl . '<sheetData>' . $bodyRows . '</sheetData></worksheet>';

            $name = mb_substr((string)($sheet['name'] ?? ('Sheet' . $idx)), 0, 31);
            $workbookSheets .= '<sheet name="' . $escape($name) . '" sheetId="' . $idx . '" r:id="rId' . $idx . '"/>';
            $workbookRels .= '<Relationship Id="rId' . $idx . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $idx . '.xml"/>';
            $contentOverrides .= '<Override PartName="/xl/worksheets/sheet' . $idx . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . $contentOverrides . '</Types>';
        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $workbookSheets . '</sheets></workbook>';
        $workbookRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $workbookRels . '</Relationships>';

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx-');
        if ($tmp === false) {
            throw new \RuntimeException('فایل موقت ساخت خروجی ساخته نشد.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            @unlink($tmp);
            throw new \RuntimeException('فایل XLSX ساخته نشد.');
        }
        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rels);
        $zip->addFromString('xl/workbook.xml', $workbook);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRelsXml);
        foreach ($sheetXmls as $name => $xml) {
            $zip->addFromString($name, $xml);
        }
        $zip->close();
        $data = file_get_contents($tmp);
        @unlink($tmp);
        if ($data === false) {
            throw new \RuntimeException('خواندن خروجی XLSX ممکن نشد.');
        }
        return $data;
    }
}
