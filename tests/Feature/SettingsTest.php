<?php

use App\Actions\UpdateEventSettings;
use App\Models\AuditLog;
use App\Models\EventSetting;
use App\Models\TicketType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Storage::fake(config('filesystems.objects'));
    $this->admin = User::factory()->mainAdmin()->create();
});

/** @param  array<string, mixed>  $overrides */
function settingsInput(array $overrides = []): array
{
    return array_replace_recursive([
        'event_name' => 'Gala Agency',
        'bank_name' => 'Bank Contoh',
        'bank_account_number' => '123-456-7890',
        'bank_account_holder' => 'PT Contoh',
        'phases' => [
            'early_bird_1' => ['starts_at' => '2026-12-01T09:00', 'ends_at' => '2026-12-10T09:00', 'price_idr' => 150000],
            'early_bird_2' => ['starts_at' => '2026-12-10T09:00', 'ends_at' => '2026-12-20T09:00', 'price_idr' => 175000],
            'free' => ['starts_at' => '', 'ends_at' => '', 'price_idr' => 0],
        ],
    ], $overrides);
}

describe('access', function () {
    it('is for the Main Admin only', function () {
        $this->get('/admin/settings')->assertRedirect('/login');
        $this->post('/admin/settings', settingsInput())->assertRedirect('/login');

        $this->actingAs(User::factory()->eventAdmin()->create());
        $this->get('/admin/settings')->assertForbidden();
        $this->post('/admin/settings', settingsInput())->assertForbidden();
    });

    it('shows current settings with schedules in Jakarta time', function () {
        completeEventDetails();
        TicketType::where('code', 'early_bird_1')->update(['price_idr' => 100000, 'starts_at' => '2026-12-01 02:00:00+00', 'ends_at' => '2026-12-10 02:00:00+00']);

        $this->actingAs($this->admin)->get('/admin/settings')->assertInertia(fn ($page) => $page
            ->component('admin/settings')
            ->where('settings.event_name', 'Acara Uji')
            ->where('phases.0.code', 'early_bird_1')->where('phases.0.starts_at', '2026-12-01T09:00')
            ->where('phases.2.code', 'free')->where('phases.2.starts_at', '')
            ->where('warnings.free_without_list', false));
    });
});

describe('saving', function () {
    it('stores details and phases, converting Jakarta time to UTC, and writes an audit entry', function () {
        $this->actingAs($this->admin)->post('/admin/settings', settingsInput())->assertRedirect()->assertSessionHas('status', 'Pengaturan disimpan.');

        $settings = EventSetting::current();
        expect($settings->event_name)->toBe('Gala Agency')->and($settings->bank_account_number)->toBe('123-456-7890');

        $one = TicketType::where('code', 'early_bird_1')->first();
        expect($one->price_idr)->toBe(150000)
            ->and($one->starts_at->utc()->toDateTimeString())->toBe('2026-12-01 02:00:00') // 09:00 WIB
            ->and($one->ends_at->utc()->toDateTimeString())->toBe('2026-12-10 02:00:00');
        expect(TicketType::where('code', 'free')->first()->starts_at)->toBeNull();

        $log = AuditLog::sole();
        expect($log->action)->toBe('settings.updated')->and($log->actor_id)->toBe($this->admin->id)
            ->and(json_encode($log->changes))->not->toContain('123-456-7890')->not->toContain('Bank Contoh');
    });

    it('allows consecutive phases to touch and phases that are not scheduled yet', function () {
        $this->actingAs($this->admin)->post('/admin/settings', settingsInput())->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/admin/settings', settingsInput(['phases' => ['early_bird_2' => ['starts_at' => '', 'ends_at' => '']]]))
            ->assertSessionHasNoErrors();

        expect(TicketType::whereNotNull('starts_at')->count())->toBe(1);
    });

    it('can move schedules between phases in one save', function () {
        $this->actingAs($this->admin)->post('/admin/settings', settingsInput());

        // Phase 2 now takes phase 1's old slot, and phase 1 moves later: valid at the end, overlapping midway.
        $this->actingAs($this->admin)->post('/admin/settings', settingsInput(['phases' => [
            'early_bird_1' => ['starts_at' => '2026-12-10T09:00', 'ends_at' => '2026-12-20T09:00'],
            'early_bird_2' => ['starts_at' => '2026-12-01T09:00', 'ends_at' => '2026-12-10T09:00'],
        ]]))->assertSessionHasNoErrors();

        expect(TicketType::where('code', 'early_bird_2')->first()->starts_at->utc()->toDateTimeString())->toBe('2026-12-01 02:00:00');
    });

    it('lets the free phase be scheduled without a list but warns about it', function () {
        $input = settingsInput(['phases' => ['free' => ['starts_at' => '2026-12-20T09:00', 'ends_at' => '2026-12-30T09:00']]]);

        $this->actingAs($this->admin)->post('/admin/settings', $input)->assertSessionHasNoErrors();
        $this->get('/admin/settings')->assertInertia(fn ($page) => $page->where('warnings.free_without_list', true));

        DB::table('eligible_agencies')->insert(['agency_code' => 'AZHR1', 'full_name' => 'A', 'level' => 'Gold', 'created_at' => now(), 'updated_at' => now()]);
        $this->get('/admin/settings')->assertInertia(fn ($page) => $page->where('warnings.free_without_list', false));
        expect(TicketType::where('code', 'free')->value('price_idr'))->toBe(0);
    });

    it('rejects invalid schedules and prices', function (array $override, string $errorKey) {
        $this->actingAs($this->admin)->post('/admin/settings', settingsInput($override))->assertSessionHasErrors($errorKey);

        expect(TicketType::whereNotNull('starts_at')->count())->toBe(0)->and(AuditLog::count())->toBe(0);
    })->with([
        'overlap' => [['phases' => ['early_bird_2' => ['starts_at' => '2026-12-09T09:00']]], 'phases.early_bird_2.starts_at'],
        'end before start' => [['phases' => ['early_bird_1' => ['ends_at' => '2026-11-30T09:00']]], 'phases.early_bird_1.ends_at'],
        'zero length' => [['phases' => ['early_bird_1' => ['ends_at' => '2026-12-01T09:00']]], 'phases.early_bird_1.ends_at'],
        'start without end' => [['phases' => ['free' => ['starts_at' => '2026-12-25T09:00']]], 'phases.free.ends_at'],
        'paid price zero' => [['phases' => ['early_bird_1' => ['price_idr' => 0]]], 'phases.early_bird_1.price_idr'],
        'same paid prices' => [['phases' => ['early_bird_2' => ['price_idr' => 150000]]], 'phases.early_bird_2.price_idr'],
        'bad date' => [['phases' => ['early_bird_1' => ['starts_at' => 'kemarin']]], 'phases.early_bird_1.starts_at'],
        'negative price' => [['phases' => ['early_bird_1' => ['price_idr' => -5]]], 'phases.early_bird_1.price_idr'],
        'bad account number' => [['bank_account_number' => 'abc'], 'bank_account_number'],
    ]);

    it('refuses to schedule a paid phase before event name and bank details are complete', function (string $missing) {
        $this->actingAs($this->admin)->post('/admin/settings', settingsInput([$missing => '']))->assertSessionHasErrors('phases');

        expect(TicketType::whereNotNull('starts_at')->count())->toBe(0);
    })->with(['event_name', 'bank_name', 'bank_account_number', 'bank_account_holder']);

    it('saves incomplete details as long as no paid phase is scheduled', function () {
        $this->actingAs($this->admin)->post('/admin/settings', settingsInput([
            'event_name' => '', 'phases' => ['early_bird_1' => ['starts_at' => '', 'ends_at' => ''], 'early_bird_2' => ['starts_at' => '', 'ends_at' => '']],
        ]))->assertSessionHasNoErrors();
    });

    it('lets the database veto overlapping phases even if validation is bypassed', function () {
        $overlapping = fn (string $start, string $end) => ['starts_at' => CarbonImmutable::parse($start), 'ends_at' => CarbonImmutable::parse($end), 'price_idr' => 1000];
        $phases = [
            'early_bird_1' => $overlapping('2026-12-01 00:00', '2026-12-10 00:00'),
            'early_bird_2' => $overlapping('2026-12-09 00:00', '2026-12-20 00:00'),
            'free' => ['starts_at' => null, 'ends_at' => null, 'price_idr' => 0],
        ];

        expect(fn () => app(UpdateEventSettings::class)->handle(
            ['event_name' => 'X', 'bank_name' => 'X', 'bank_account_number' => '1', 'bank_account_holder' => 'X'], $phases, null,
        ))->toThrow(ValidationException::class);

        expect(TicketType::whereNotNull('starts_at')->count())->toBe(0);
    });

    it('runs the database in UTC whatever the server default is', function () {
        expect(DB::selectOne('SHOW TimeZone')->TimeZone)->toBe('UTC');
    });
});

describe('banner', function () {
    it('is stored privately under a random key, re-encoded, and served by the public banner route', function () {
        $this->actingAs($this->admin)->post('/admin/settings', settingsInput(['banner' => UploadedFile::fake()->image('Banner Saya.png', 200, 100)]))
            ->assertSessionHasNoErrors();

        $key = EventSetting::current()->banner_object_key;
        expect($key)->toMatch('#^banners/[0-9A-Za-z]{26}\.png$#');
        Storage::disk(config('filesystems.objects'))->assertExists($key);

        $response = $this->get('/banner');
        $response->assertOk()->assertHeader('Content-Type', 'image/png');
        expect($response->headers->get('Cache-Control'))->toContain('public');
        $this->get('/')->assertInertia(fn ($page) => $page->where('event.banner_url', fn ($url) => str_contains($url, '/banner?v=')));
    });

    it('is a 404 until a banner is configured', function () {
        $this->get('/banner')->assertNotFound();
    });

    it('removes the previous banner after a replacement', function () {
        $this->actingAs($this->admin);
        $this->post('/admin/settings', settingsInput(['banner' => UploadedFile::fake()->image('a.jpg')]));
        $old = EventSetting::current()->banner_object_key;

        $this->post('/admin/settings', settingsInput(['banner' => UploadedFile::fake()->image('b.webp')]));
        $new = EventSetting::current()->banner_object_key;

        expect($new)->not->toBe($old);
        Storage::disk(config('filesystems.objects'))->assertMissing($old)->assertExists($new);
    });

    it('keeps the current banner when saving without a new file', function () {
        $this->actingAs($this->admin);
        $this->post('/admin/settings', settingsInput(['banner' => UploadedFile::fake()->image('a.jpg')]));
        $key = EventSetting::current()->banner_object_key;

        $this->post('/admin/settings', settingsInput(['event_name' => 'Nama Baru']));

        expect(EventSetting::current()->banner_object_key)->toBe($key);
    });

    it('rejects bad banners and leaves nothing behind', function (UploadedFile $file) {
        $this->actingAs($this->admin)->post('/admin/settings', settingsInput(['banner' => $file]))->assertSessionHasErrors('banner');

        expect(Storage::disk(config('filesystems.objects'))->allFiles())->toBe([])->and(EventSetting::current()->banner_object_key)->toBeNull();
    })->with([
        'gif' => fn () => UploadedFile::fake()->image('a.gif'),
        'pdf' => fn () => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
        'over 4 MB' => fn () => UploadedFile::fake()->image('a.jpg')->size(4097),
        'not an image' => fn () => UploadedFile::fake()->createWithContent('a.jpg', 'teks biasa'),
    ]);

    it('removes an uploaded banner again when saving fails', function () {
        $this->actingAs($this->admin)->post('/admin/settings', settingsInput(['banner' => UploadedFile::fake()->image('a.jpg'), 'phases' => ['early_bird_2' => ['starts_at' => '2026-12-09T09:00']]]))
            ->assertSessionHasErrors();

        expect(Storage::disk(config('filesystems.objects'))->allFiles())->toBe([]);
    });
});
