<?php

use App\Models\EventSetting;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** A production-like installation: every setting the command looks at is as it should be. */
function productionLike(): void
{
    app()['env'] = 'production';
    config([
        'app.debug' => false, 'app.url' => 'https://acara.example.org', 'app.trusted_hosts' => ['acara.example.org'], 'session.driver' => 'database', 'session.secure' => true,
        'session.encrypt' => true, 'queue.default' => 'database', 'filesystems.objects' => 'r2',
        'filesystems.disks.r2.key' => 'r2-key-id', 'filesystems.disks.r2.secret' => 'r2-secret-value', 'filesystems.disks.r2.bucket' => 'bucket', 'filesystems.disks.r2.endpoint' => 'https://r2.example.org',
        'services.turnstile.site_key' => '0x4AAAAAAAreal-site-key', 'services.turnstile.secret_key' => '0x4AAAAAAAreal-secret-key', 'services.turnstile.check_hostname' => true,
        'mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp-relay.example.org', 'mail.mailers.smtp.username' => 'smtp-login', 'mail.mailers.smtp.password' => 'smtp-password-value', 'mail.from.address' => 'tiket@acara.example.org',
        'event.date' => 'Sabtu, 23 Januari 2027', 'event.location' => 'Convention Hall', 'event.help_contact' => 'Hubungi panitia',
    ]);
    User::factory()->mainAdmin()->create();
    EventSetting::current()->update(['event_name' => 'Acara', 'bank_name' => 'Bank', 'bank_account_number' => '123', 'bank_account_holder' => 'PT Uji']);
    TicketType::query()->where('code', 'early_bird_1')->update(['price_idr' => 100000, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
}

it('says the installation is ready when everything is in place', function () {
    productionLike();

    $this->artisan('release:check')
        ->expectsOutputToContain('0 harus diperbaiki, 0 peringatan. Siap dirilis')
        ->assertExitCode(0);
});

it('fails, and says what to fix, for a debug-on installation with test keys and http', function () {
    productionLike();
    config(['app.debug' => true, 'app.url' => 'http://localhost', 'services.turnstile.site_key' => '1x00000000000000000000AA', 'session.secure' => false, 'mail.default' => 'log']);

    $this->artisan('release:check')
        ->expectsOutputToContain('APP_DEBUG menyala')
        ->expectsOutputToContain('APP_URL harus alamat https')
        ->expectsOutputToContain('kunci uji Cloudflare')
        ->expectsOutputToContain('SESSION_SECURE_COOKIE=true')
        ->expectsOutputToContain('MAIL_MAILER harus smtp')
        ->assertExitCode(1);
});

it('needs an active Main Admin, and only warns when the event text is empty', function () {
    productionLike();
    User::query()->update(['is_active' => false]);
    config(['event.date' => null]);

    $this->artisan('release:check')
        ->expectsOutputToContain('Belum ada Admin Utama aktif')
        ->expectsOutputToContain('Teks tanggal acara belum diisi')
        ->assertExitCode(1);

    User::query()->update(['is_active' => true]);
    $this->artisan('release:check')->expectsOutputToContain('0 harus diperbaiki, 1 peringatan')->assertExitCode(0);

    // An open host list is only a warning, never a failure.
    config(['app.trusted_hosts' => []]);
    $this->artisan('release:check')->expectsOutputToContain('TRUSTED_HOSTS kosong')->expectsOutputToContain('0 harus diperbaiki, 2 peringatan')->assertExitCode(0);
});

it('never prints a secret', function () {
    productionLike();
    config(['app.debug' => true]); // a failing run prints the most

    Artisan::call('release:check');
    $output = Artisan::output();

    foreach (['r2-secret-value', 'r2-key-id', 'smtp-password-value', 'smtp-login', '0x4AAAAAAAreal-secret-key', config('app.key')] as $secret) {
        expect($output)->not->toContain($secret);
    }
});

it('proves access to the object storage only when asked, and leaves nothing behind', function () {
    productionLike();
    Storage::fake('r2');

    $this->artisan('release:check')->expectsOutputToContain('Akses R2 belum diuji')->assertExitCode(0);
    $this->artisan('release:check', ['--probe' => true])->expectsOutputToContain('R2: tulis, baca, dan hapus berhasil')->assertExitCode(0);

    expect(Storage::disk('r2')->allFiles())->toBe([]);
});

it('reports every migration as pending on a brand-new database instead of crashing', function () {
    productionLike();
    Schema::dropIfExists('migrations'); // PostgreSQL DDL is transactional: RefreshDatabase rolls this back

    $this->artisan('release:check')->expectsOutputToContain('migrasi belum dijalankan')->assertExitCode(1);
});
