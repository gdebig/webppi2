<?php

declare(strict_types=1);

namespace App\Services\Report;

use App\Services\Audit\AuditLogger;
use Core\Support\Clock;
use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class ReportExportService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly Clock $clock,
    ) {
    }

    /**
     * Menghasilkan XLSX dari tabel header + baris data dan mencatat ke audit log (FR-REPORT-06).
     *
     * @param list<string> $headers
     * @param list<list<scalar|null>> $rows
     */
    public function exportXlsx(
        string $reportName,
        string $sheetTitle,
        array $headers,
        array $rows,
        string $ip = '127.0.0.1',
        string $ua = '',
    ): string {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(mb_substr($sheetTitle, 0, 31));

        $col = 1;
        foreach ($headers as $h) {
            $sheet->setCellValue([$col++, 1], $h);
        }

        $rowNum = 2;
        foreach ($rows as $row) {
            $col = 1;
            foreach ($row as $cell) {
                $sheet->setCellValue([$col++, $rowNum], $cell);
            }
            $rowNum++;
        }

        $writer = new Xlsx($spreadsheet);
        ob_start();
        $writer->save('php://output');
        $bytes = ob_get_clean();

        $this->audit->log('report.exported', 'reports', null, null, [
            'report' => $reportName,
            'format' => 'xlsx',
            'rows' => count($rows),
        ], $ip, $ua);

        return is_string($bytes) ? $bytes : '';
    }

    /**
     * Menghasilkan PDF siap cetak via Dompdf (A4 portrait/landscape) dengan footer resmi (DESIGN.md 8).
     */
    public function exportPdf(
        string $reportName,
        string $title,
        string $bodyHtml,
        string $printedBy,
        string $orientation = 'portrait',
        string $ip = '127.0.0.1',
        string $ua = '',
    ): string {
        $printedAt = $this->clock->now()->format('d M Y H.i') . ' WIB';
        $html = <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>{$this->escape($title)}</title>
<style>
  body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; color: #1f2937; }
  .header { border-bottom: 2px solid #1A3E72; padding-bottom: 8px; margin-bottom: 14px; }
  .header h1 { font-size: 14pt; color: #1A3E72; margin: 0 0 2px 0; }
  .header p { margin: 0; font-size: 9pt; color: #4b5563; }
  table { width: 100%; border-collapse: collapse; margin-top: 10px; }
  th, td { border: 1px solid #cbd5e1; padding: 5px 6px; font-size: 9pt; }
  th { background: #1A3E72; color: #ffffff; text-align: left; }
  .num { text-align: right; }
  .footer { position: fixed; bottom: 0; left: 0; right: 0; font-size: 8pt; color: #6b7280; border-top: 1px solid #e5e7eb; padding-top: 4px; }
  .sign { margin-top: 28px; text-align: right; font-size: 9.5pt; }
</style>
</head>
<body>
  <div class="header">
    <h1>Program Profesi Insinyur — Fakultas Teknik Universitas Indonesia</h1>
    <p>{$this->escape($title)}</p>
  </div>
  {$bodyHtml}
  <div class="footer">Dicetak dari FAIR2 — Web PPI FT UI oleh {$this->escape($printedBy)} pada {$this->escape($printedAt)}</div>
</body>
</html>
HTML;

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', $orientation === 'landscape' ? 'landscape' : 'portrait');
        $dompdf->render();
        $pdf = $dompdf->output();

        $this->audit->log('report.exported', 'reports', null, null, [
            'report' => $reportName,
            'format' => 'pdf',
            'orientation' => $orientation,
        ], $ip, $ua);

        return is_string($pdf) ? $pdf : '';
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
