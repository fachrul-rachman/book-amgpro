<?php

use App\Models\AuditLog;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Storage::fake(config('filesystems.objects'));
    $this->admin = User::factory()->mainAdmin()->create();
});

function ids(TestResponse $response): array
{
    return collect($response->original->getData()['page']['props']['bookings']['data'])->pluck('id')->all();
}

describe('access', function () {
    it('is for the Main Admin only', function () {
        $booking = createBooking();
        $urls = ['/admin/bookings', "/admin/bookings/{$booking->id}", "/admin/bookings/{$booking->id}/proof"];

        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        $this->actingAs(User::factory()->eventAdmin()->create());
        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }
    });

    it('answers 404 for a booking that does not exist', function () {
        $this->actingAs($this->admin)->get('/admin/bookings/999999')->assertNotFound();
    });
});

describe('list', function () {
    beforeEach(fn () => $this->actingAs($this->admin));

    it('shows the newest first with Indonesian labels and local times', function () {
        $old = createBooking('pending', ['created_at' => '2026-12-01 03:00:00+00']);
        $new = createBooking('approved', ['created_at' => '2026-12-02 03:00:00+00']);

        $this->get('/admin/bookings')->assertInertia(fn ($page) => $page
            ->component('admin/bookings/index')
            ->where('bookings.total', 2)
            ->where('bookings.data.0.id', $new->id)->where('bookings.data.0.status_label', 'Disetujui')
            ->where('bookings.data.0.created_at', '02/12/2026 10:00') // 03:00 UTC = 10:00 WIB
            ->where('bookings.data.1.id', $old->id)->where('bookings.data.1.ticket', 'Early Bird 1')
            ->where('options.statuses.0.label', 'Menunggu'));
    });

    it('filters by status, ticket type and level', function () {
        $pending = createBooking('pending');
        $approved = createBooking('approved', ['level' => 'Gold']);
        $free = createBooking('approved', ['ticket_type_id' => TicketType::where('code', 'free')->value('id'), 'price_idr' => 0, 'proof_object_key' => null]);

        expect(ids($this->get('/admin/bookings?status=pending')))->toBe([$pending->id])
            ->and(ids($this->get('/admin/bookings?ticket=free')))->toBe([$free->id])
            ->and(ids($this->get('/admin/bookings?level=Gold')))->toBe([$approved->id])
            ->and(ids($this->get('/admin/bookings?status=approved&ticket=early_bird_1')))->toBe([$approved->id]);
    });

    it('searches agency code, name and email without caring about case', function () {
        $a = createBooking('pending', ['agency_code' => 'AZHR004242', 'full_name' => 'Siti Aminah', 'email' => 'siti@contoh.test']);
        createBooking('pending', ['full_name' => 'Orang Lain']);

        expect(ids($this->get('/admin/bookings?q=azhr004242')))->toBe([$a->id])
            ->and(ids($this->get('/admin/bookings?q=AMINAH')))->toBe([$a->id])
            ->and(ids($this->get('/admin/bookings?q=SITI@CONTOH')))->toBe([$a->id])
            ->and(ids($this->get('/admin/bookings?q=tidak-ada')))->toBe([]);
    });

    it('treats % and _ in a search as plain text', function () {
        createBooking('pending', ['full_name' => 'Budi 50% Diskon']);
        createBooking('pending', ['full_name' => 'Budi Biasa']);

        expect(ids($this->get('/admin/bookings?q=50%25')))->toHaveCount(1)
            ->and(ids($this->get('/admin/bookings?q=%25')))->toHaveCount(1)
            ->and(ids($this->get('/admin/bookings?q=Budi_B')))->toHaveCount(0);
    });

    it('filters by whole local days: inclusive start and end, in WIB', function () {
        $beforeDay = createBooking('pending', ['created_at' => '2026-12-01 16:59:59+00']); // 23:59:59 on 1 Dec WIB
        $startOfDay = createBooking('pending', ['created_at' => '2026-12-01 17:00:00+00']); // 00:00:00 on 2 Dec WIB
        $endOfDay = createBooking('pending', ['created_at' => '2026-12-02 16:59:59+00']); // 23:59:59 on 2 Dec WIB
        $nextDay = createBooking('pending', ['created_at' => '2026-12-02 17:00:00+00']); // 00:00:00 on 3 Dec WIB

        $day = ids($this->get('/admin/bookings?from=2026-12-02&to=2026-12-02'));

        expect($day)->toContain($startOfDay->id, $endOfDay->id)->not->toContain($beforeDay->id, $nextDay->id);
        expect(ids($this->get('/admin/bookings?from=2026-12-03')))->toBe([$nextDay->id]);
        expect(ids($this->get('/admin/bookings?to=2026-12-01')))->toBe([$beforeDay->id]);
    });

    it('sorts by an allowed column and refuses any other', function () {
        $b = createBooking('pending', ['full_name' => 'Bima']);
        $a = createBooking('pending', ['full_name' => 'Andi']);

        expect(ids($this->get('/admin/bookings?sort=full_name&dir=asc')))->toBe([$a->id, $b->id])
            ->and(ids($this->get('/admin/bookings?sort=full_name&dir=desc')))->toBe([$b->id, $a->id]);

        $this->get('/admin/bookings?sort=email;drop table bookings')->assertSessionHasErrors('sort');
        $this->get('/admin/bookings?dir=sideways')->assertSessionHasErrors('dir');
        $this->get('/admin/bookings?status=waiting')->assertSessionHasErrors('status');
        $this->get('/admin/bookings?from=2026-12-05&to=2026-12-01')->assertSessionHasErrors('to');
    });

    it('pages on the server, 50 at a time, keeping the filters in the links', function () {
        foreach (range(1, 52) as $i) {
            createBooking('pending');
        }
        createBooking('approved');

        $this->get('/admin/bookings?status=pending')->assertInertia(fn ($page) => $page
            ->has('bookings.data', 50)->where('bookings.total', 52)->where('bookings.last_page', 2)
            ->where('bookings.next_page_url', fn ($url) => str_contains($url, 'status=pending') && str_contains($url, 'page=2'))->where('bookings.prev_page_url', null));
        $this->get('/admin/bookings?status=pending&page=2')->assertInertia(fn ($page) => $page->has('bookings.data', 2));
    });

    it('offers the levels that exist', function () {
        createBooking('pending', ['level' => 'Gold']);
        createBooking('pending', ['level' => 'Memorial Partner']);

        $this->get('/admin/bookings')->assertInertia(fn ($page) => $page->where('options.levels', ['Gold', 'Memorial Partner']));
    });
});

describe('detail', function () {
    it('shows the snapshot, email deliveries and the history with who did what', function () {
        Queue::fake(); // keep the email "queued" instead of sending it right away
        $booking = createBooking('pending', ['sender_account_name' => 'Pengirim Uji']);
        $this->actingAs($this->admin)->post("/admin/bookings/{$booking->id}/reject", ['reason' => 'Bukti buram']);
        AuditLog::record('booking.created', 'booking', $booking->id);

        $this->get("/admin/bookings/{$booking->id}")->assertInertia(fn ($page) => $page
            ->component('admin/bookings/show')
            ->where('booking.agency_code', $booking->agency_code)->where('booking.status_label', 'Ditolak')
            ->where('booking.rejection_reason', 'Bukti buram')->where('booking.has_proof', true)
            ->where('booking.sender_account_name', 'Pengirim Uji')
            ->where('deliveries.0.kind_label', 'Pemesanan ditolak')->where('deliveries.0.status_label', 'Dalam antrean')
            ->where('history.0.action', 'Ditolak')->where('history.0.actor', $this->admin->name)->where('history.0.detail', 'Alasan: Bukti buram')
            ->where('history.1.action', 'Pemesanan dibuat')->where('history.1.actor', $this->admin->name));
    });

    it('labels the participant as the actor of their own registration', function () {
        $booking = createBooking('pending');
        DB::table('audit_logs')->insert(['action' => 'booking.created', 'entity_type' => 'booking', 'entity_id' => (string) $booking->id, 'created_at' => now()]);

        $this->actingAs($this->admin)->get("/admin/bookings/{$booking->id}")->assertInertia(fn ($page) => $page->where('history.0.actor', 'Peserta'));
    });
});

describe('transfer proof', function () {
    it('is served to a Main Admin only, privately and never cached', function () {
        $booking = createBooking('pending', ['proof_object_key' => 'proofs/abc.jpg']);
        Storage::disk(config('filesystems.objects'))->put('proofs/abc.jpg', file_get_contents(tempJpeg()));

        $response = $this->actingAs($this->admin)->get("/admin/bookings/{$booking->id}/proof")->assertOk();

        expect($response->headers->get('Content-Type'))->toBe('image/jpeg')
            ->and($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
            ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
    });

    it('is a 404 when there is no proof or the object is gone', function () {
        $free = createBooking('approved', ['price_idr' => 0, 'proof_object_key' => null]);
        $missing = createBooking('pending', ['proof_object_key' => 'proofs/hilang.jpg']);

        $this->actingAs($this->admin)->get("/admin/bookings/{$free->id}/proof")->assertNotFound();
        $this->get("/admin/bookings/{$missing->id}/proof")->assertNotFound();
    });
});

function tempJpeg(): string
{
    $path = tempnam(sys_get_temp_dir(), 'jpg');
    $image = imagecreatetruecolor(20, 20);
    imagejpeg($image, $path);

    return $path;
}
