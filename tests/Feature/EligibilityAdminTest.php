<?php

use App\Models\AuditLog;
use App\Models\EligibleAgency;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->admin = User::factory()->mainAdmin()->create();
});

/** @param  array<string, mixed>  $overrides */
function agencyInput(array $overrides = []): array
{
    return ['agency_suffix' => '000123', 'full_name' => 'Budi  Santoso', 'level' => 'Gold', ...$overrides];
}

describe('access', function () {
    it('is for the Main Admin only', function () {
        eligible(['AZHR000123' => ['Budi', 'Gold']]);
        $requests = [
            ['get', '/admin/eligibility'], ['get', '/admin/eligibility/create'], ['post', '/admin/eligibility'],
            ['get', '/admin/eligibility/AZHR000123/edit'], ['put', '/admin/eligibility/AZHR000123'],
            ['delete', '/admin/eligibility/AZHR000123'], ['post', '/admin/eligibility/import'], ['get', '/admin/eligibility/template'],
        ];

        foreach ($requests as [$method, $url]) {
            $this->{$method}($url)->assertRedirect('/login');
        }

        $this->actingAs(User::factory()->eventAdmin()->create());
        foreach ($requests as [$method, $url]) {
            $this->{$method}($url)->assertForbidden();
        }
        expect(EligibleAgency::count())->toBe(1);
    });

    it('only recognizes canonical codes in the address', function () {
        $this->actingAs($this->admin)->get('/admin/eligibility/abc/edit')->assertNotFound();
        $this->get('/admin/eligibility/AZHR999/edit')->assertNotFound();
    });
});

describe('create', function () {
    beforeEach(fn () => $this->actingAs($this->admin));

    it('creates, edits and deletes a BASIC code independently of a matching AZHR suffix', function () {
        eligible(['AZHR000123' => ['AZHR Lama', 'Gold']]);
        $this->post('/admin/eligibility', agencyInput(['agency_prefix' => 'BASIC']))->assertRedirect('/admin/eligibility');
        $this->post('/admin/eligibility', agencyInput(['agency_prefix' => 'BASIC']))->assertSessionHasErrors('agency_suffix');
        $this->get('/admin/eligibility/BASIC000123/edit')->assertInertia(fn ($page) => $page->where('agency.code', 'BASIC000123'));
        $this->put('/admin/eligibility/BASIC000123', agencyInput(['full_name' => 'Basic Baru']))->assertRedirect('/admin/eligibility');
        expect(EligibleAgency::findOrFail('BASIC000123')->full_name)->toBe('Basic Baru');
        $this->delete('/admin/eligibility/BASIC000123')->assertRedirect('/admin/eligibility');
        expect(EligibleAgency::pluck('agency_code')->all())->toBe(['AZHR000123']);
    });

    it('stores the canonical code with the numeric part kept as typed, and audits it', function () {
        $this->post('/admin/eligibility', agencyInput())->assertRedirect('/admin/eligibility')->assertSessionHasNoErrors();

        $agency = EligibleAgency::sole();
        expect($agency->agency_code)->toBe('AZHR000123')->and($agency->full_name)->toBe('Budi Santoso')->and($agency->level)->toBe('Gold');
        expect($agency->memorial_director_name)->toBe('-');
        $log = AuditLog::where('action', 'eligibility.created')->sole();
        expect($log->actor_id)->toBe($this->admin->id)->and($log->entity_id)->toBe('AZHR000123');
    });

    it('rejects bad input', function (array $override, string $field) {
        eligible(['AZHR000999' => ['Sudah Ada', 'Gold']]);

        $this->post('/admin/eligibility', agencyInput($override))->assertSessionHasErrors($field);

        expect(EligibleAgency::count())->toBe(1);
    })->with([
        'letters' => [['agency_suffix' => '12AB'], 'agency_suffix'],
        'unknown prefix' => [['agency_prefix' => 'OTHER'], 'agency_prefix'],
        'with prefix' => [['agency_suffix' => 'AZHR123'], 'agency_suffix'],
        'eleven digits' => [['agency_suffix' => '12345678901'], 'agency_suffix'],
        'empty code' => [['agency_suffix' => ''], 'agency_suffix'],
        'code already listed' => [['agency_suffix' => '000999'], 'agency_suffix'],
        'no name' => [['full_name' => ''], 'full_name'],
        'no level' => [['level' => ''], 'level'],
        'name too long' => [['full_name' => str_repeat('a', 256)], 'full_name'],
        'director too long' => [['memorial_director_name' => str_repeat('a', 256)], 'memorial_director_name'],
    ]);
});

describe('edit and delete', function () {
    beforeEach(function () {
        $this->actingAs($this->admin);
        eligible(['AZHR000123' => ['Budi Santoso', 'Gold']]);
    });

    it('changes name and level but never the code', function () {
        $this->put('/admin/eligibility/AZHR000123', ['full_name' => 'Budi S.', 'level' => 'Platinum', 'agency_suffix' => '999', 'agency_code' => 'AZHR999'])
            ->assertRedirect('/admin/eligibility')->assertSessionHasNoErrors();

        $agency = EligibleAgency::sole();
        expect($agency->agency_code)->toBe('AZHR000123')->and($agency->full_name)->toBe('Budi S.')->and($agency->level)->toBe('Platinum');
        expect(AuditLog::where('action', 'eligibility.updated')->sole()->changes)->toBe(['changed' => ['full_name', 'level']]);
    });

    it('writes no history when nothing changed, and validates', function () {
        $this->put('/admin/eligibility/AZHR000123', ['full_name' => 'Budi Santoso', 'level' => 'Gold']);
        $this->put('/admin/eligibility/AZHR000123', ['full_name' => '', 'level' => 'Gold'])->assertSessionHasErrors('full_name');

        expect(AuditLog::where('action', 'eligibility.updated')->count())->toBe(0);
    });

    it('shows the edit page without letting the code change', function () {
        $this->get('/admin/eligibility/AZHR000123/edit')->assertInertia(fn ($page) => $page
            ->component('admin/eligibility/form')->where('agency.code', 'AZHR000123')->where('agency.full_name', 'Budi Santoso'));
    });

    it('saves the optional director and shows it on the list and edit pages', function () {
        $this->post('/admin/eligibility', agencyInput(['agency_suffix' => '000124', 'memorial_director_name' => 'Ratih Utami']))
            ->assertRedirect('/admin/eligibility');
        $this->put('/admin/eligibility/AZHR000124', agencyInput(['memorial_director_name' => ' Andi  Prakoso ']))
            ->assertRedirect('/admin/eligibility');
        $this->put('/admin/eligibility/AZHR000124', agencyInput())->assertRedirect('/admin/eligibility');

        $this->get('/admin/eligibility')->assertInertia(fn ($page) => $page
            ->where('agencies.data.0.memorial_director_name', '-')
            ->where('agencies.data.1.memorial_director_name', 'Andi Prakoso'));
        $this->get('/admin/eligibility/AZHR000124/edit')->assertInertia(fn ($page) => $page
            ->where('agency.memorial_director_name', 'Andi Prakoso'));
        expect(AuditLog::where('action', 'eligibility.updated')->sole()->changes)
            ->toBe(['changed' => ['memorial_director_name']]);
    });

    it('deletes a record without touching bookings made from it', function () {
        $booking = createBooking('approved', ['agency_code' => 'AZHR000123', 'full_name' => 'Budi Santoso', 'level' => 'Gold']);

        $this->delete('/admin/eligibility/AZHR000123')->assertRedirect('/admin/eligibility');

        expect(EligibleAgency::count())->toBe(0);
        $fresh = $booking->fresh();
        expect($fresh->full_name)->toBe('Budi Santoso')->and($fresh->level)->toBe('Gold')->and($fresh->status->value)->toBe('approved');
        expect(AuditLog::where('action', 'eligibility.deleted')->sole()->entity_id)->toBe('AZHR000123');
    });
});

describe('list', function () {
    beforeEach(function () {
        $this->actingAs($this->admin);
        eligible([
            'AZHR000001' => ['Andi Wijaya', 'Gold'], 'AZHR000002' => ['Bima Sakti', 'Silver'], 'AZHR000003' => ['Citra Dewi', 'Gold'],
        ]);
    });

    function codes(TestResponse $response): array
    {
        return collect($response->original->getData()['page']['props']['agencies']['data'])->pluck('code')->all();
    }

    it('lists everyone by code, with totals', function () {
        $this->get('/admin/eligibility')->assertInertia(fn ($page) => $page
            ->component('admin/eligibility/index')->where('total', 3)->where('agencies.total', 3)
            ->where('agencies.data.0.code', 'AZHR000001')->where('levels', ['Gold', 'Silver'])->where('import', null));
    });

    it('searches code, name and level without caring about case, and escapes wildcards', function () {
        expect(codes($this->get('/admin/eligibility?q=azhr000002')))->toBe(['AZHR000002'])
            ->and(codes($this->get('/admin/eligibility?q=CITRA')))->toBe(['AZHR000003'])
            ->and(codes($this->get('/admin/eligibility?q=silver')))->toBe(['AZHR000002'])
            ->and(codes($this->get('/admin/eligibility?q=%25')))->toBe([])
            ->and(codes($this->get('/admin/eligibility?level=Gold')))->toBe(['AZHR000001', 'AZHR000003']);
    });

    it('sorts by an allowed column only', function () {
        expect(codes($this->get('/admin/eligibility?sort=full_name&dir=desc')))->toBe(['AZHR000003', 'AZHR000002', 'AZHR000001']);

        $this->get('/admin/eligibility?sort=password')->assertSessionHasErrors('sort');
    });

    it('pages 25 at a time and keeps the filters in the links', function () {
        foreach (range(10, 40) as $n) {
            eligible(["AZHR0000{$n}" => ["Peserta {$n}", 'Bronze']]);
        }

        $this->get('/admin/eligibility?level=Bronze')->assertInertia(fn ($page) => $page
            ->has('agencies.data', 25)->where('agencies.total', 31)
            ->where('agencies.next_page_url', fn ($url) => str_contains($url, 'level=Bronze') && str_contains($url, 'page=2')));
    });
});

it('lets the database refuse a malformed code even if the application did not', function () {
    expect(fn () => DB::table('eligible_agencies')->insert(['agency_code' => 'azhr1', 'full_name' => 'X', 'level' => 'Y', 'created_at' => now(), 'updated_at' => now()]))
        ->toThrow(QueryException::class);
});
