<?php

namespace App\Support;

use App\Exceptions\ImportRejected;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Exception as SpreadsheetException;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use ZipArchive;

/**
 * Reads and validates the eligibility spreadsheet. Either every row is valid and returned,
 * or ImportRejected lists the problems (with Excel row numbers) and nothing is used.
 */
final class EligibilitySheet
{
    public const HEADERS = ['kode_agency', 'nama_lengkap', 'level'];

    private const MAX_ERRORS = 100;

    /**
     * @return list<array{row: int, code: string, name: string, level: string}>
     *
     * @throws ImportRejected
     */
    public static function read(string $path): array
    {
        self::guardArchive($path);

        try {
            return self::readRows($path);
        } catch (SpreadsheetException) {
            throw ImportRejected::because('File tidak dapat dibaca. Pastikan formatnya .xlsx yang valid.');
        }
    }

    /** Refuse anything that is not a small, sane .xlsx (a zip) before a spreadsheet parser sees it. */
    private static function guardArchive(string $path): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true || $zip->locateName('xl/workbook.xml') === false) {
            throw ImportRejected::because('File harus berupa Excel .xlsx yang valid.');
        }

        $unzipped = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $unzipped += (int) ($zip->statIndex($i)['size'] ?? 0);
        }
        $entries = $zip->numFiles;
        $zip->close();

        if ($entries > config('eligibility.max_zip_entries') || $unzipped > config('eligibility.max_unzipped_bytes')) {
            throw ImportRejected::because('Isi file terlalu besar atau tidak wajar untuk file Excel.');
        }
    }

    /** @return list<array{row: int, code: string, name: string, level: string}> */
    private static function readRows(string $path): array
    {
        $reader = new Xlsx;
        $reader->setReadEmptyCells(false);

        $first = $reader->listWorksheetNames($path)[0] ?? null;
        if ($first === null) {
            throw ImportRejected::because('File tidak memiliki lembar kerja.');
        }
        $reader->setLoadSheetsOnly([$first]);

        $filter = new class implements IReadFilter
        {
            public int $from = 1;

            public int $to = 1;

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                // Rows of the current chunk only, columns A..Z (a header beyond that is "unknown" anyway).
                return $row >= $this->from && $row <= $this->to && strlen($columnAddress) === 1;
            }
        };
        $reader->setReadFilter($filter);

        $declaredRows = (int) ($reader->listWorksheetInfo($path)[0]['totalRows'] ?? 0);
        $chunk = (int) config('eligibility.chunk_rows');
        $maxRows = (int) config('eligibility.max_rows');

        $columns = null; // header name => column letter
        $rows = [];
        $errors = [];
        $seen = []; // canonical code => first row

        for ($from = 1; $from <= max($declaredRows, 1); $from += $chunk) {
            $filter->from = $from;
            $filter->to = $from + $chunk - 1;

            $spreadsheet = $reader->load($path);
            $sheet = $spreadsheet->getSheet(0);
            $sawData = false;

            foreach ($sheet->getRowIterator($filter->from, min($filter->to, max($declaredRows, 1))) as $row) {
                $cells = [];
                $iterator = $row->getCellIterator();
                $iterator->setIterateOnlyExistingCells(true);
                foreach ($iterator as $letter => $cell) {
                    $cells[$letter] = $cell;
                }

                if ($cells === []) {
                    continue;
                }
                $sawData = true;
                $number = $row->getRowIndex();

                if ($number === 1) {
                    $columns = self::readHeader($cells);

                    continue;
                }

                $parsed = self::readRow($number, $cells, $columns, $errors);

                if (count($errors) >= self::MAX_ERRORS) {
                    throw new ImportRejected([...$errors, 'Hanya '.self::MAX_ERRORS.' kesalahan pertama yang ditampilkan.']);
                }
                if ($parsed === null) {
                    continue;
                }

                if (isset($seen[$parsed['code']])) {
                    $errors[] = "Baris {$number}: kode {$parsed['code']} sama dengan baris {$seen[$parsed['code']]}.";
                } else {
                    $seen[$parsed['code']] = $number;
                }

                $rows[] = $parsed;

                if (count($rows) > $maxRows) {
                    throw ImportRejected::because('Jumlah baris melebihi batas '.number_format($maxRows, 0, ',', '.').' baris per file.');
                }
            }

            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);

            if ($from === 1 && $columns === null) {
                throw ImportRejected::because('Baris pertama harus berisi judul kolom: '.implode(', ', self::HEADERS).'.');
            }
            if (! $sawData) {
                break; // a whole chunk of nothing: the data has ended
            }
        }

        if ($errors !== []) {
            throw new ImportRejected($errors);
        }

        return $rows;
    }

    /**
     * @param  array<string, Cell>  $cells
     * @return array<string, string> header name => column letter
     *
     * @throws ImportRejected
     */
    private static function readHeader(array $cells): array
    {
        $found = [];
        $problems = [];

        foreach ($cells as $letter => $cell) {
            $name = trim((string) $cell->getValue());

            if ($name === '') {
                continue;
            }
            if (! in_array($name, self::HEADERS, true)) {
                $problems[] = "Kolom {$letter}: judul \"{$name}\" tidak dikenal.";
            } elseif (isset($found[$name])) {
                $problems[] = "Judul kolom \"{$name}\" muncul lebih dari sekali.";
            } else {
                $found[$name] = $letter;
            }
        }

        foreach (array_diff(self::HEADERS, array_keys($found)) as $missing) {
            $problems[] = "Judul kolom \"{$missing}\" tidak ditemukan.";
        }

        if ($problems !== []) {
            throw new ImportRejected($problems);
        }

        return $found;
    }

    /**
     * @param  array<string, Cell>  $cells
     * @param  array<string, string>|null  $columns
     * @param  list<string>  $errors
     * @return array{row: int, code: string, name: string, level: string}|null null for a blank row or one with errors
     */
    private static function readRow(int $number, array $cells, ?array $columns, array &$errors): ?array
    {
        $values = [];
        $problems = [];

        foreach (self::HEADERS as $header) {
            $cell = $cells[$columns[$header] ?? ''] ?? null;
            $values[$header] = $cell === null ? '' : self::cellText($cell, $header === 'kode_agency', $problems);
        }

        // Cells in columns we do not read must not hide a formula either.
        foreach ($cells as $letter => $cell) {
            if (! in_array($letter, $columns ?? [], true) && $cell->getDataType() === DataType::TYPE_FORMULA) {
                $problems[] = 'berisi rumus';
            }
        }

        if (implode('', $values) === '' && $problems === []) {
            return null; // blank row
        }

        $code = null;
        if ($values['kode_agency'] === '') {
            $problems[] = 'kode agency kosong';
        } elseif (preg_match('/^(?:AZHR)?([0-9]{1,10})$/i', $values['kode_agency'], $m) === 1) {
            $code = AgencyCode::fromSuffix($m[1]);
        } else {
            $problems[] = 'kode agency tidak valid (harus AZHR diikuti 1 sampai 10 angka)';
        }

        $name = preg_replace('/\s+/u', ' ', $values['nama_lengkap']) ?? '';
        $level = preg_replace('/\s+/u', ' ', $values['level']) ?? '';

        if ($name === '') {
            $problems[] = 'nama lengkap kosong';
        } elseif (mb_strlen($name) > 255) {
            $problems[] = 'nama lengkap lebih dari 255 karakter';
        }
        if ($level === '') {
            $problems[] = 'level kosong';
        } elseif (mb_strlen($level) > 100) {
            $problems[] = 'level lebih dari 100 karakter';
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $name.$level) === 1) {
            $problems[] = 'mengandung karakter yang tidak diizinkan';
        }

        if ($problems !== []) {
            $errors[] = "Baris {$number}: ".implode('; ', array_unique($problems)).'.';

            return null;
        }

        return ['row' => $number, 'code' => (string) $code, 'name' => $name, 'level' => $level];
    }

    /**
     * Text of a cell, or a problem noted. Formulas, errors and booleans are refused; a code typed as a
     * number is refused because Excel has already thrown away its leading zeros.
     *
     * @param  list<string>  $problems
     */
    private static function cellText(Cell $cell, bool $isCode, array &$problems): string
    {
        switch ($cell->getDataType()) {
            case DataType::TYPE_FORMULA:
                $problems[] = 'berisi rumus';

                return '';
            case DataType::TYPE_ERROR:
            case DataType::TYPE_BOOL:
                $problems[] = 'berisi nilai yang tidak valid';

                return '';
            case DataType::TYPE_NUMERIC:
                if ($isCode) {
                    $problems[] = 'kode agency berupa angka; ubah kolom kode menjadi format Teks agar angka 0 di depan tidak hilang';

                    return '';
                }
        }

        return trim((string) $cell->getValue());
    }
}
