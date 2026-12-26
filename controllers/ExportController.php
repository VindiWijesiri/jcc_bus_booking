<?php
/**
 * JCC.LK - Export Controller (PDF via Dompdf or print-PDF, Excel via PhpSpreadsheet or .xls/.csv)
 */

declare(strict_types=1);

class ExportController
{
    /**
     * Export tabular data to Excel (.xlsx via PhpSpreadsheet if installed, else Excel-compatible .xls XML with UTF-8 Sinhala support).
     */
    public static function exportExcel(string $filename, string $title, array $headers, array $rows, array $meta = []): never
    {
        $safeFile = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $filename);

        if (class_exists('\PhpOffice\PhpSpreadsheet\Spreadsheet')) {
            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle(substr($title, 0, 30));

            $rowIdx = 1;
            $sheet->setCellValue('A' . $rowIdx++, COMPANY_NAME . ' — ' . $title);
            foreach ($meta as $k => $v) {
                $sheet->setCellValue('A' . $rowIdx++, $k . ': ' . $v);
            }
            $rowIdx++;

            $col = 1;
            foreach ($headers as $h) {
                $sheet->setCellValueByColumnAndRow($col++, $rowIdx, $h);
            }
            $rowIdx++;
            foreach ($rows as $r) {
                $col = 1;
                foreach ($r as $val) {
                    $sheet->setCellValueByColumnAndRow($col++, $rowIdx, $val);
                }
                $rowIdx++;
            }

            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $safeFile . '.xlsx"');
            header('Cache-Control: max-age=0');
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save('php://output');
            exit;
        }

        // Fallback: Native Excel 2003 SpreadsheetML (.xls) with full UTF-8 Sinhala support
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $safeFile . '.xls"');
        header('Cache-Control: max-age=0');

        echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
        echo "<?mso-application progid=\"Excel.Sheet\"?>\n";
        echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">';
        echo '<Styles><Style ss:ID="hdr"><Font ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#0B1F3A" ss:Pattern="Solid"/></Style>';
        echo '<Style ss:ID="ttl"><Font ss:Bold="1" ss:Size="14" ss:Color="#0B1F3A"/></Style></Styles>';
        echo '<Worksheet ss:Name="' . htmlspecialchars(substr($title, 0, 30), ENT_XML1) . '"><Table>';
        echo '<Row><Cell ss:StyleID="ttl"><Data ss:Type="String">' . htmlspecialchars(COMPANY_NAME . ' - ' . $title, ENT_XML1) . '</Data></Cell></Row>';
        foreach ($meta as $k => $v) {
            echo '<Row><Cell><Data ss:Type="String">' . htmlspecialchars($k . ': ' . $v, ENT_XML1) . '</Data></Cell></Row>';
        }
        echo '<Row/>';
        echo '<Row>';
        foreach ($headers as $h) {
            echo '<Cell ss:StyleID="hdr"><Data ss:Type="String">' . htmlspecialchars((string)$h, ENT_XML1) . '</Data></Cell>';
        }
        echo '</Row>';
        foreach ($rows as $r) {
            echo '<Row>';
            foreach ($r as $val) {
                $isNum = is_int($val) || is_float($val);
                $type = $isNum ? 'Number' : 'String';
                echo '<Cell><Data ss:Type="' . $type . '">' . htmlspecialchars((string)$val, ENT_XML1) . '</Data></Cell>';
            }
            echo '</Row>';
        }
        echo '</Table></Worksheet></Workbook>';
        exit;
    }

    /**
     * Export PDF using Dompdf if installed, otherwise serve a clean print-to-PDF formatted corporate document.
     */
    public static function exportPdf(string $filename, string $title, string $htmlBody, bool $autoPrint = true): never
    {
        $safeFile = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $filename);
        $fullHtml = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>' . e($title) . '</title>'
            . '<style>
                body { font-family: "DejaVu Sans", Arial, sans-serif; color:#1E293B; font-size:12px; margin:24px; }
                .brand-bar { border-bottom:3px solid #D4A017; padding-bottom:12px; margin-bottom:18px; }
                .brand-bar h1 { margin:0; font-size:18px; color:#0B1F3A; }
                .brand-bar p { margin:2px 0 0; color:#475569; font-size:11px; }
                table { width:100%; border-collapse:collapse; margin-top:12px; }
                th { background:#0B1F3A; color:#fff; padding:8px; text-align:left; font-size:11px; }
                td { border-bottom:1px solid #E2E8F0; padding:7px 8px; font-size:11px; }
                .text-end { text-align:right; }
                .total-row td { font-weight:bold; background:#F1F5F9; border-top:2px solid #0B1F3A; }
                .no-print { margin-bottom:16px; }
                @media print { .no-print { display:none !important; } body { margin:10px; } }
            </style></head><body>'
            . '<div class="no-print" style="text-align:right">'
            . '<button onclick="window.print()" style="padding:8px 16px;background:#0B1F3A;color:#fff;border:none;border-radius:6px;cursor:pointer;">Print / Save as PDF</button>'
            . '</div>'
            . '<div class="brand-bar">'
            . '<img src="' . e(url('assets/images/jcc-logo-light.jpg')) . '" alt="JCC" style="height:40px;margin-bottom:6px;display:block">'
            . '<h1>' . e(COMPANY_NAME) . '</h1>'
            . '<p>' . e(COMPANY_ADDRESS) . ' | Tel: ' . e(COMPANY_PHONE) . ' | www.jcc.lk</p>'
            . '<h2 style="margin:10px 0 0;font-size:15px;color:#1D4ED8">' . e($title) . '</h2>'
            . '<p>Generated: ' . date('d M Y, h:i A') . ' (LKR)</p></div>'
            . $htmlBody
            . '<p style="margin-top:28px;font-size:10px;color:#64748B;text-align:center">Computer-generated report — ' . e(COMPANY_NAME) . '</p>'
            . ($autoPrint && !class_exists('\Dompdf\Dompdf') ? '<script>window.addEventListener("load",()=>setTimeout(()=>window.print(),350));</script>' : '')
            . '</body></html>';

        if (class_exists('\Dompdf\Dompdf')) {
            $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false]);
            $dompdf->loadHtml($fullHtml);
            $dompdf->setPaper('A4', 'landscape');
            $dompdf->render();
            $dompdf->stream($safeFile . '.pdf', ['Attachment' => true]);
            exit;
        }

        header('Content-Type: text/html; charset=utf-8');
        echo $fullHtml;
        exit;
    }
}
