<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The blank import file: right headers, and the code column formatted as Text so leading zeros survive. */
final class EligibilityTemplate
{
    public static function download(): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet()->setTitle('Peserta Gratis');

        // Text format for the whole code column (Excel would otherwise turn 000123 into 123).
        // (the whole column for Excel, plus explicit cells so other programs agree for the rows people will fill in)
        $sheet->getStyle('A:A')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $sheet->getStyle('A1:A2000')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);

        foreach (EligibilitySheet::HEADERS as $i => $header) {
            $sheet->setCellValueExplicit([$i + 1, 1], $header, DataType::TYPE_STRING);
        }
        $sheet->getStyle('A1:D1')->getFont()->setBold(true);

        $samples = [['AZHR000123', 'Budi Santoso', 'Gold', 'Ratih Utami'], ['BASIC000124', 'Siti Aminah', 'Silver', '-']];
        foreach ($samples as $r => $row) {
            foreach ($row as $c => $value) {
                $sheet->setCellValueExplicit([$c + 1, $r + 2], $value, DataType::TYPE_STRING);
            }
        }

        foreach (['A' => 18, 'B' => 32, 'C' => 18, 'D' => 32] as $letter => $width) {
            $sheet->getColumnDimension($letter)->setWidth($width);
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'template-peserta-gratis.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
