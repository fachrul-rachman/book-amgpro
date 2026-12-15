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
 * Reads the first row for each agency. Invalid retained rows reject the file with Excel row numbers.
 */
final class EligibilitySheet
{
    private const REQUIRED_HEADERS = ['kode_agency', 'nama_lengkap', 'level'];

    private const DIRECTOR_HEADER = 'nama_memorial_director';

    public const HEADERS = [...self::REQUIRED_HEADERS, self::DIRECTOR_HEADER];

    private const MAX_ERRORS = 100;

    /**
     * @return array{rows: list<array{code: string, name: string, level: string, director: ?string}>, duplicates: int}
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

    /** @return array{rows: list<array{code: string, name: string, level: string, director: ?string}>, duplicates: int} */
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
        $duplicates = 0;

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

                $problems = [];
                $code = self::readCode($cells[$columns['kode_agency'] ?? ''] ?? null, $problems);
                if ($code !== null && isset($rows[$code])) {
                    $duplicates++;
                } else {
                    $parsed = self::readRow($number, $cells, $columns, $code, $problems, $errors);
                    if ($parsed !== null) {
                        $rows[$parsed['code']] = $parsed;
                    }
                }

                if (count($errors) >= self::MAX_ERRORS) {
                    throw new ImportRejected([...$errors, 'Hanya '.self::MAX_ERRORS.' kesalahan pertama yang ditampilkan.']);
                }
                if (count($rows) + $duplicates > $maxRows) {
                    throw ImportRejected::because('Jumlah baris melebihi batas '.number_format($maxRows, 0, ',', '.').' baris per file.');
                }
            }

            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);

            if ($from === 1 && $columns === null) {
                throw ImportRejected::because('Baris pertama harus berisi judul kolom: '.implode(', ', self::REQUIRED_HEADERS).'.');
            }
            if (! $sawData) {
                break; // a whole chunk of nothing: the data has ended
            }
        }

        if ($errors !== []) {
            throw new ImportRejected($errors);
        }

        return ['rows' => array_values($rows), 'duplicates' => $duplicates];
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

        foreach (array_diff(self::REQUIRED_HEADERS, array_keys($found)) as $missing) {
            $problems[] = "Judul kolom \"{$missing}\" tidak ditemukan.";
        }

        if ($problems !== []) {
            throw new ImportRejected($problems);
        }

        return $found;
    }

    /**
     * @param  list<string>  $problems
     */
    private static function readCode(?Cell $cell, array &$problems): ?string
    {
        $value = $cell === null ? '' : self::cellText($cell, true, $problems);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^(?:AZHR)?([0-9]{1,10})$/i', $value, $matches) === 1) {
            return AgencyCode::fromSuffix($matches[1]);
        }

        $problems[] = 'kode agency tidak valid (harus AZHR diikuti 1 sampai 10 angka)';

        return null;
    }

    /**
     * @param  array<string, Cell>  $cells
     * @param  array<string, string>|null  $columns
     * @param  list<string>  $problems
     * @param  list<string>  $errors
     * @return array{code: string, name: string, level: string, director: ?string}|null
     */
    private static function readRow(int $number, array $cells, ?array $columns, ?string $code, array $problems, array &$errors): ?array
    {
        $values = [];
        foreach (['nama_lengkap', 'level', self::DIRECTOR_HEADER] as $header) {
            $cell = $cells[$columns[$header] ?? ''] ?? null;
            $values[$header] = $cell === null ? '' : self::cellText($cell, false, $problems);
        }

        // Cells in columns we do not read must not hide a formula either.
        foreach ($cells as $letter => $cell) {
            if (! in_array($letter, $columns ?? [], true) && $cell->getDataType() === DataType::TYPE_FORMULA) {
                $problems[] = 'berisi rumus';
            }
        }

        if ($code === null && implode('', $values) === '' && $problems === []) {
            return null; // blank row
        }

        if ($code === null && $problems === []) {
            $problems[] = 'kode agency kosong';
        }

        $name = preg_replace('/\s+/u', ' ', $values['nama_lengkap']) ?? '';
        $level = preg_replace('/\s+/u', ' ', $values['level']) ?? '';
        $director = preg_replace('/\s+/u', ' ', $values[self::DIRECTOR_HEADER]) ?? '';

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
        if (mb_strlen($director) > 255) {
            $problems[] = 'nama Memorial Director lebih dari 255 karakter';
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $name.$level.$director) === 1) {
            $problems[] = 'mengandung karakter yang tidak diizinkan';
        }

        if ($problems !== []) {
            $errors[] = "Baris {$number}: ".implode('; ', array_unique($problems)).'.';

            return null;
        }

        return ['code' => (string) $code, 'name' => $name, 'level' => $level, 'director' => in_array($director, ['', '-'], true) ? null : $director];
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
