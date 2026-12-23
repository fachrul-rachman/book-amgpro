<?php

use App\Exceptions\ImportRejected;
use App\Models\AuditLog;
use App\Models\EligibleAgency;
use App\Models\TicketType;
use App\Models\User;
use App\Support\EligibilitySheet;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->actingAs(User::factory()->mainAdmin()->create());
});

function import(UploadedFile $file): TestResponse
{
    return test()->from('/admin/eligibility')->post('/admin/eligibility/import', ['file' => $file]);
}

/** What the page would show after the redirect. */
function importResult(): ?array
{
    return session('import');
}

describe('a valid file', function () {
    it('normalizes BASIC from a mixed spreadsheet and deduplicates by the complete code', function () {
        import(xlsxUpload([
            ['Basic000123', 'Basic Pertama', 'Gold'],
            ['basic000123', 'Basic Kedua', 'Silver'],
            ['000123', 'Agency AZHR', 'Gold'],
        ]));
        expect(importResult())->toMatchArray(['ok' => true, 'added' => 2, 'duplicates' => 1]);
        expect(EligibleAgency::orderBy('agency_code')->pluck('full_name', 'agency_code')->all())->toBe([
            'AZHR000123' => 'Agency AZHR', 'BASIC000123' => 'Basic Pertama',
        ]);
    });

    it('uses the first normalized code across spreadsheet chunks', function () {
        config(['eligibility.chunk_rows' => 2]);
        import(xlsxUpload([
            ['AZHR0001', 'Satu', 'Gold', 'MD Pertama'],
            ['1', 'Dua', 'Gold', null],
            ['azhr0001', 'Tiga', 'Platinum', 'MD Ketiga'],
            ['0001', 'Empat', 'Silver', 'MD Keempat'],
        ], ['kode_agency', 'nama_lengkap', 'level', 'nama_memorial_director']));

        expect(importResult())->toBe(['ok' => true, 'added' => 2, 'changed' => 0, 'unchanged' => 0, 'duplicates' => 2]);
        $first = EligibleAgency::findOrFail('AZHR0001');
        expect($first->full_name)->toBe('Satu')->and($first->level)->toBe('Gold')
            ->and($first->memorial_director_name)->toBe('MD Pertama')
            ->and(EligibleAgency::findOrFail('AZHR1')->full_name)->toBe('Dua');
    });

    it('updates a supplied MD and preserves it through both older templates and placeholders', function () {
        $headers = ['kode_agency', 'nama_lengkap', 'level', 'nama_memorial_director'];
        import(xlsxUpload([['AZHR000001', 'Nama Lama', 'Gold', 'MD Lama']], $headers));
        import(xlsxUpload([['AZHR000001', 'Nama Lama', 'Gold', ' MD  Baru ']], $headers));
        expect(importResult()['changed'])->toBe(1);

        import(xlsxUpload([['AZHR000001', 'Nama Baru', 'Gold']], array_slice($headers, 0, 3)));
        expect(importResult()['changed'])->toBe(1);

        import(xlsxUpload([
            ['AZHR000001', 'Nama Baru', 'Platinum', ' - '],
            ['AZHR000002', 'Peserta Baru', 'Silver', null],
        ], $headers));
        expect(importResult())->toBe(['ok' => true, 'added' => 1, 'changed' => 1, 'unchanged' => 0, 'duplicates' => 0]);
        expect(EligibleAgency::whereKey('AZHR000001')->value('memorial_director_name'))->toBe('MD Baru')
            ->and(EligibleAgency::whereKey('AZHR000002')->value('memorial_director_name'))->toBe('-');
    });

    it('adds new agencies, keeping leading zeros, and reports the counts', function () {
        import(xlsxUpload([['AZHR000123', 'Budi Santoso', 'Gold'], ['AZHR000124', 'Siti Aminah', 'Silver']]))->assertRedirect('/admin/eligibility');

        expect(importResult())->toBe(['ok' => true, 'added' => 2, 'changed' => 0, 'unchanged' => 0, 'duplicates' => 0]);
        expect(EligibleAgency::orderBy('agency_code')->pluck('full_name', 'agency_code')->all())->toBe(['AZHR000123' => 'Budi Santoso', 'AZHR000124' => 'Siti Aminah']);
        expect(AuditLog::where('action', 'eligibility.imported')->sole()->changes)->toBe(['added' => 2, 'changed' => 0, 'unchanged' => 0, 'duplicates' => 0]);
    });

    it('does not count an identical second import as an update', function () {
        $rows = [['AZHR000123', 'Budi Santoso', 'Gold'], ['AZHR000124', 'Siti Aminah', 'Silver']];

        import(xlsxUpload($rows));
        $updatedAt = EligibleAgency::find('AZHR000123')->updated_at;
        import(xlsxUpload($rows));

        expect(importResult())->toBe(['ok' => true, 'added' => 0, 'changed' => 0, 'unchanged' => 2, 'duplicates' => 0]);
        expect(EligibleAgency::find('AZHR000123')->updated_at->equalTo($updatedAt))->toBeTrue();
    });

    it('updates changed names and levels, and counts them apart from new and unchanged', function () {
        eligible(['AZHR000001' => ['Lama', 'Gold'], 'AZHR000002' => ['Tetap', 'Gold']]);

        import(xlsxUpload([['AZHR000001', 'Nama Baru', 'Gold'], ['AZHR000002', 'Tetap', 'Gold'], ['AZHR000003', 'Orang Baru', 'Silver']]));

        expect(importResult())->toBe(['ok' => true, 'added' => 1, 'changed' => 1, 'unchanged' => 1, 'duplicates' => 0]);
        expect(EligibleAgency::find('AZHR000001')->full_name)->toBe('Nama Baru');
    });

    it('never removes agencies that are missing from the file', function () {
        eligible(['AZHR000500' => ['Tidak Ada di File', 'Gold']]);

        import(xlsxUpload([['AZHR000001', 'Satu', 'Gold']]));

        expect(EligibleAgency::pluck('agency_code')->sort()->values()->all())->toBe(['AZHR000001', 'AZHR000500']);
    });

    it('leaves bookings that were already made untouched', function () {
        eligible(['AZHR000001' => ['Nama Lama', 'Gold']]);
        $booking = createBooking('approved', [
            'agency_code' => 'AZHR000001', 'full_name' => 'Nama Lama', 'level' => 'Gold', 'memorial_director_name' => 'MD Pemesanan',
            'ticket_type_id' => TicketType::where('code', 'free')->value('id'),
            'price_idr' => 0, 'proof_object_key' => null,
        ]);

        import(xlsxUpload([['AZHR000001', 'Nama Baru', 'Platinum', 'MD Daftar']]));

        $booking->refresh();
        expect($booking->full_name)->toBe('Nama Lama')->and($booking->level)->toBe('Gold')
            ->and($booking->memorial_director_name)->toBe('MD Pemesanan');
    });

    it('normalizes the code: full or digits only, any case, text with leading zeros', function () {
        import(xlsxUpload([['azhr0042', 'A', 'L'], ['0043', 'B', 'L'], ['AZHR44', 'C', 'L'], ['  AZHR0045  ', 'D', 'L']]));

        expect(EligibleAgency::orderBy('agency_code')->pluck('agency_code')->all())->toBe(['AZHR0042', 'AZHR0043', 'AZHR0045', 'AZHR44']);
    });

    it('accepts the columns in any order, headers with stray spaces, and skips blank rows', function () {
        $file = xlsxUpload(
            [['Budi', 'Gold', 'AZHR000001'], [null, null, null], ['', '', ''], ['Siti', 'Silver', 'AZHR000002']],
            [' nama_lengkap ', 'level ', ' kode_agency'],
        );

        import($file);

        expect(importResult())->toMatchArray(['ok' => true, 'added' => 2]);
        expect(EligibleAgency::find('AZHR000002')->full_name)->toBe('Siti');
    });

    it('squeezes extra spaces in names and levels', function () {
        import(xlsxUpload([['AZHR000001', '  Budi    Santoso ', ' Gold   Plus ']]));

        expect(EligibleAgency::sole())->full_name->toBe('Budi Santoso')->level->toBe('Gold Plus');
    });

    it('takes a number typed in the name or level column as text', function () {
        import(xlsxUpload([['AZHR000001', 'Budi', 3]]));

        expect(EligibleAgency::sole()->level)->toBe('3');
    });

    it('reads only the first sheet', function () {
        $file = xlsxUpload([['AZHR000001', 'Budi', 'Gold']], null, function ($spreadsheet) {
            $second = $spreadsheet->createSheet();
            $second->setCellValueExplicit('A1', 'kode_agency', DataType::TYPE_STRING);
            $second->setCellValueExplicit('A2', 'AZHR000999', DataType::TYPE_STRING);
        });

        import($file);

        expect(EligibleAgency::pluck('agency_code')->all())->toBe(['AZHR000001']);
    });
});

describe('a file that is refused', function () {
    /** Nothing may change when a file is refused, not even its valid rows. */
    function assertNothingImported(): void
    {
        expect(EligibleAgency::count())->toBe(0)->and(AuditLog::where('action', 'eligibility.imported')->count())->toBe(0);
        expect(importResult()['ok'])->toBeFalse();
    }

    it('names the Excel row of every problem and imports nothing, valid rows included', function () {
        import(xlsxUpload([
            ['AZHR000001', 'Baris Baik', 'Gold'],
            ['AZHR00A', 'Kode Rusak', 'Gold'],
            ['AZHR000003', '', 'Gold'],
            ['AZHR000004', 'Tanpa Level', null],
            [null, 'Tanpa Kode', 'Gold'],
        ]));

        $errors = importResult()['errors'];
        expect($errors)->toHaveCount(4)
            ->and($errors[0])->toStartWith('Baris 3: kode agency tidak valid')
            ->and($errors[1])->toStartWith('Baris 4: nama lengkap kosong')
            ->and($errors[2])->toStartWith('Baris 5: level kosong')
            ->and($errors[3])->toStartWith('Baris 6: kode agency kosong');
        assertNothingImported();
    });

    it('refuses a code stored as a number, because its leading zeros are already gone', function () {
        import(xlsxUpload([[123, 'Budi', 'Gold']]));

        expect(importResult()['errors'][0])->toContain('Baris 2')->toContain('berupa angka')->toContain('Teks');
        assertNothingImported();
    });

    it('refuses formulas in any column', function (int $column) {
        $row = ['AZHR000001', 'Budi', 'Gold', 'MD Contoh'];
        $row[$column] = '=1+1';

        import(xlsxUpload([$row]));

        expect(importResult()['errors'][0])->toContain('Baris 2')->toContain('rumus');
        assertNothingImported();
    })->with([0, 1, 2, 3]);

    it('refuses a formula hiding in a column without a header, which the import does not read', function () {
        import(xlsxUpload([['AZHR000001', 'Budi', 'Gold', '=HYPERLINK("http://x")']], ['kode_agency', 'nama_lengkap', 'level']));

        expect(importResult()['errors'][0])->toContain('Baris 2')->toContain('rumus');
        assertNothingImported();
    });

    it('rejects an invalid MD in the first row of a repeated code', function () {
        import(xlsxUpload([
            ['AZHR0042', 'Satu', 'Gold', str_repeat('M', 256)],
            ['0042', 'Dua', 'Gold', 'MD Valid'],
        ]));

        expect(importResult()['errors'])->toBe(['Baris 2: nama Memorial Director lebih dari 255 karakter.']);
        assertNothingImported();
    });

    it('refuses wrong headers', function (?array $headers, string $expected) {
        import(xlsxUpload([['AZHR000001', 'Budi', 'Gold']], $headers));

        expect(implode(' ', importResult()['errors']))->toContain($expected);
        assertNothingImported();
    })->with([
        'missing column' => [['kode_agency', 'nama_lengkap'], 'tidak ditemukan'],
        'wrong name' => [['kode', 'nama_lengkap', 'level'], 'tidak dikenal'],
        'duplicate header' => [['kode_agency', 'kode_agency', 'level'], 'lebih dari sekali'],
        'extra column' => [['kode_agency', 'nama_lengkap', 'level', 'catatan'], 'tidak dikenal'],
        'wrong case' => [['KODE_AGENCY', 'nama_lengkap', 'level'], 'tidak dikenal'],
    ]);

    it('refuses an empty file and one with only a header', function () {
        import(xlsxUpload([]));

        expect(importResult()['errors'])->toBe(['File tidak berisi data peserta.']);
        assertNothingImported();
    });

    it('stops at the row limit', function () {
        config(['eligibility.max_rows' => 3]);

        import(xlsxUpload([['AZHR1', 'A', 'L'], ['AZHR2', 'B', 'L'], ['AZHR3', 'C', 'L'], ['AZHR4', 'D', 'L']]));

        expect(importResult()['errors'][0])->toContain('melebihi batas');
        assertNothingImported();
    });

    it('accepts exactly the row limit', function () {
        config(['eligibility.max_rows' => 3]);

        import(xlsxUpload([['AZHR1', 'A', 'L'], ['AZHR2', 'B', 'L'], ['AZHR3', 'C', 'L']]));

        expect(importResult()['ok'])->toBeTrue();
    });

    it('counts duplicate rows toward the row limit', function () {
        config(['eligibility.max_rows' => 2]);

        import(xlsxUpload([['AZHR1', 'A', 'L'], ['AZHR1', 'B', 'L'], ['AZHR1', 'C', 'L']]));

        expect(importResult()['errors'][0])->toContain('melebihi batas');
        assertNothingImported();
    });

    it('reads big files in steps and still finds every row and error', function () {
        config(['eligibility.chunk_rows' => 2]);

        import(xlsxUpload([['AZHR1', 'A', 'L'], ['AZHR2', 'B', 'L'], ['AZHR3', 'C', 'L'], ['bad', 'D', 'L'], ['AZHR5', 'E', 'L']]));

        expect(importResult()['errors'])->toBe(['Baris 5: kode agency tidak valid (harus AZHR atau BASIC diikuti 1 sampai 10 angka).']);

        import(xlsxUpload([['AZHR1', 'A', 'L'], ['AZHR2', 'B', 'L'], ['AZHR3', 'C', 'L'], ['AZHR4', 'D', 'L'], ['AZHR5', 'E', 'L']]));
        expect(importResult())->toBe(['ok' => true, 'added' => 5, 'changed' => 0, 'unchanged' => 0, 'duplicates' => 0]);
    });

    it('shows only the first 100 problems', function () {
        import(xlsxUpload(array_map(fn ($i) => ["bad{$i}", 'X', 'L'], range(1, 150))));

        $errors = importResult()['errors'];
        expect($errors)->toHaveCount(101)->and(end($errors))->toContain('100 kesalahan pertama');
        assertNothingImported();
    });

    it('refuses files that are not real .xlsx files', function (string $name, string $content) {
        $path = tempnam(sys_get_temp_dir(), 'bad');
        file_put_contents($path, $content);

        import(new UploadedFile($path, $name, null, null, true));

        expect(EligibleAgency::count())->toBe(0);
    })->with([
        'csv' => ['peserta.csv', "kode_agency,nama_lengkap,level\nAZHR1,A,B\n"],
        'text renamed to xlsx' => ['peserta.xlsx', 'bukan excel'],
        'old xls' => ['peserta.xls', "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1"],
    ]);

    it('refuses a zip that is not a spreadsheet, and one that inflates too much', function () {
        $plain = tempnam(sys_get_temp_dir(), 'zip').'.xlsx';
        $zip = new ZipArchive;
        $zip->open($plain, ZipArchive::CREATE);
        $zip->addFromString('readme.txt', 'hi');
        $zip->close();
        // The upload rules already turn a zip with the wrong content away; the reader refuses it too if it is ever reached.
        import(new UploadedFile($plain, 'peserta.xlsx', null, null, true));
        expect(EligibleAgency::count())->toBe(0);
        try {
            EligibilitySheet::read($plain);
            $this->fail('The reader accepted a zip that is not a spreadsheet.');
        } catch (ImportRejected $e) {
            expect($e->errors)->toBe(['File harus berupa Excel .xlsx yang valid.']);
        }

        config(['eligibility.max_unzipped_bytes' => 100]);
        import(xlsxUpload([['AZHR000001', 'Budi', 'Gold']]));
        expect(importResult()['errors'])->toBe(['Isi file terlalu besar atau tidak wajar untuk file Excel.']);
        assertNothingImported();
    });

    it('validates the upload itself', function () {
        $this->post('/admin/eligibility/import', [])->assertSessionHasErrors(['file' => 'Pilih file Excel (.xlsx) terlebih dahulu.']);
        $this->post('/admin/eligibility/import', ['file' => UploadedFile::fake()->create('a.pdf', 10)])->assertSessionHasErrors('file');
        $this->post('/admin/eligibility/import', ['file' => UploadedFile::fake()->create('a.xlsx', 10241)])->assertSessionHasErrors('file');
        expect(EligibleAgency::count())->toBe(0);
    });
});

describe('the template', function () {
    it('is an .xlsx with the right headers and a text-formatted code column', function () {
        $response = $this->get('/admin/eligibility/template')->assertOk();

        expect($response->headers->get('Content-Disposition'))->toContain('template-peserta-gratis.xlsx');
        $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
        file_put_contents($path, $response->streamedContent());
        $sheet = IOFactory::load($path)->getActiveSheet();

        expect($sheet->rangeToArray('A1:D1')[0])->toBe(['kode_agency', 'nama_lengkap', 'level', 'nama_memorial_director']);
        expect($sheet->getCell('A2')->getValue())->toBe('AZHR000123')->and($sheet->getStyle('A5')->getNumberFormat()->getFormatCode())->toBe('@');
        expect($sheet->getCell('A3')->getValue())->toBe('BASIC000124');
    });

    it('can be imported as it is', function () {
        $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
        file_put_contents($path, $this->get('/admin/eligibility/template')->streamedContent());

        import(new UploadedFile($path, 'template.xlsx', null, null, true));

        expect(importResult())->toBe(['ok' => true, 'added' => 2, 'changed' => 0, 'unchanged' => 0, 'duplicates' => 0]);
    });
});

it('shows the result on the list page once', function () {
    import(xlsxUpload([['AZHR000001', 'Budi', 'Gold'], ['000001', 'Budi Lagi', 'Silver']]));

    $this->get('/admin/eligibility')->assertInertia(fn ($page) => $page
        ->where('import.ok', true)->where('import.added', 1)->where('import.duplicates', 1));
    $this->get('/admin/eligibility')->assertInertia(fn ($page) => $page->where('import', null));
});
