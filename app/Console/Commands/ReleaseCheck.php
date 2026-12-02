<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\EventSetting;
use App\Models\TicketType;
use App\Models\User;
use App\Services\WhatsAppSender;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Release preflight: is this installation configured to go live? Reads settings and the database only. It prints
 * what is wrong and how to fix it, never a secret, and sends no email. Exit code 1 when something must be fixed.
 */
class ReleaseCheck extends Command
{
    protected $signature = 'release:check {--probe : Juga tulis, baca, dan hapus satu file kecil di penyimpanan objek (R2) untuk membuktikan akses}';

    protected $description = 'Periksa kesiapan rilis (konfigurasi produksi, database, penyimpanan, Turnstile, email). Tidak menampilkan rahasia dan tidak mengirim email.';

    private int $failures = 0;

    private int $warnings = 0;

    public function handle(): int
    {
        $this->failures = 0;
        $this->warnings = 0;
        $this->newLine();
        $this->line('<options=bold>Aplikasi</>');
        $this->application();
        $this->line('<options=bold>Database</>');
        $this->database();
        $this->line('<options=bold>Penyimpanan file (bukti transfer, banner)</>');
        $this->objectStorage();
        $this->line('<options=bold>Verifikasi keamanan (Turnstile) dan email</>');
        $this->providers();
        $this->line('<options=bold>Isi acara</>');
        $this->content();

        $this->newLine();
        $summary = "{$this->failures} harus diperbaiki, {$this->warnings} peringatan.";
        $this->failures > 0 ? $this->error($summary) : $this->info($summary.' Siap dirilis dari sisi konfigurasi.');

        return $this->failures > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function application(): void
    {
        $url = (string) config('app.url');

        $this->check(app()->environment('production'), 'APP_ENV adalah production.', 'APP_ENV bukan production (sekarang: '.app()->environment().').', warnOnly: true);
        $this->check(! config('app.debug'), 'APP_DEBUG mati.', 'APP_DEBUG menyala: halaman galat membocorkan detail. Isi APP_DEBUG=false.');
        $this->check(filled(config('app.key')), 'APP_KEY terisi.', 'APP_KEY kosong. Buat dengan: php artisan key:generate --show');
        $this->check(str_starts_with($url, 'https://') && ! str_contains($url, 'GANTI'), 'APP_URL memakai https.', 'APP_URL harus alamat https yang sebenarnya (sekarang: '.$url.').');
        $this->check(config('session.driver') === 'database', 'Sesi disimpan di database.', 'SESSION_DRIVER harus database.');
        $this->check((bool) config('session.secure'), 'Cookie sesi hanya lewat https.', 'Isi SESSION_SECURE_COOKIE=true.');
        $this->check(config('app.trusted_hosts') !== [], 'Nama host yang diizinkan dibatasi (TRUSTED_HOSTS).', 'TRUSTED_HOSTS kosong: situs menjawab nama host apa pun. Isi dengan nama domain situs.', warnOnly: true);
        $this->check((bool) config('session.encrypt'), 'Isi sesi dienkripsi.', 'Isi SESSION_ENCRYPT=true.', warnOnly: true);
        $this->check(config('queue.default') === 'database', 'Antrean memakai database.', 'QUEUE_CONNECTION harus database.');
        $this->check(true, 'PHP '.PHP_VERSION.' (minimal 8.4 dijaga Composer).', '');

        $missing = array_filter(['pdo_pgsql', 'gd', 'zip', 'exif', 'mbstring'], fn (string $extension) => ! extension_loaded($extension));
        $this->check($missing === [], 'Ekstensi PHP yang dibutuhkan lengkap.', 'Ekstensi PHP belum ada: '.implode(', ', $missing).'.');

        $writable = array_filter([storage_path('logs'), storage_path('framework'), base_path('bootstrap/cache')], fn (string $path) => ! is_writable($path));
        $this->check($writable === [], 'Folder storage dan cache bisa ditulis.', 'Folder tidak bisa ditulis: '.implode(', ', array_map('basename', $writable)).'.');
    }

    private function database(): void
    {
        try {
            DB::select('select 1');
        } catch (Throwable) {
            $this->check(false, '', 'Database tidak bisa dihubungi. Periksa DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD.');

            return;
        }

        $this->check(true, 'Database bisa dihubungi ('.DB::connection()->getDatabaseName().').', '');

        $migrator = app('migrator');
        $files = array_keys($migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]));
        // A brand-new database has no migrations table yet: everything is pending.
        $ran = $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [];
        $pending = array_diff($files, $ran);
        $this->check($pending === [], 'Semua migrasi sudah dijalankan.', count($pending).' migrasi belum dijalankan. Jalankan: docker compose run --rm app php artisan migrate --force');

        $this->check(User::query()->where('role', Role::MainAdmin->value)->where('is_active', true)->exists(), 'Ada Admin Utama yang aktif.', 'Belum ada Admin Utama aktif. Buat dengan: docker compose run --rm app php artisan admin:create');

        $failed = DB::table('failed_jobs')->count();
        $this->check($failed === 0, 'Tidak ada pekerjaan antrean yang gagal.', "{$failed} pekerjaan antrean gagal (php artisan queue:failed).", warnOnly: true);
    }

    private function objectStorage(): void
    {
        $disk = (string) config('filesystems.objects');
        $this->check($disk === 'r2', 'Penyimpanan objek memakai R2.', "OBJECT_DISK adalah \"{$disk}\"; produksi harus r2 (bucket privat).");

        if ($disk !== 'r2') {
            return;
        }

        $missing = array_filter(['key' => 'R2_ACCESS_KEY_ID', 'secret' => 'R2_SECRET_ACCESS_KEY', 'bucket' => 'R2_BUCKET', 'endpoint' => 'R2_ENDPOINT'], fn (string $name, string $key) => blank(config("filesystems.disks.r2.{$key}")), ARRAY_FILTER_USE_BOTH);
        $this->check($missing === [], 'Kunci dan bucket R2 terisi.', 'Belum diisi: '.implode(', ', $missing).'.');

        if ($missing === [] && ! $this->option('probe')) {
            $this->check(false, 'Akses R2 belum diuji sungguhan. Jalankan lagi dengan --probe untuk membuktikan.', '', info: true);
        }

        if ($this->option('probe') && $missing === []) {
            $key = 'release-check/'.bin2hex(random_bytes(8)).'.txt';

            try {
                $bucket = Storage::disk('r2');
                $bucket->put($key, 'ok');
                $readable = $bucket->get($key) === 'ok';
                $bucket->delete($key);
                $this->check($readable, 'R2: tulis, baca, dan hapus berhasil.', 'R2: isi file yang dibaca tidak sama.');
            } catch (Throwable $e) {
                $this->check(false, '', 'R2 tidak bisa diakses ('.class_basename($e).'). Periksa kunci, bucket, dan endpoint.');
            }
        }
    }

    private function providers(): void
    {
        $site = (string) config('services.turnstile.site_key');
        $secret = (string) config('services.turnstile.secret_key');
        $this->check($site !== '' && $secret !== '', 'Kunci Turnstile terisi.', 'TURNSTILE_SITE_KEY atau TURNSTILE_SECRET_KEY kosong: form pendaftaran tidak bisa dipakai.');
        $this->check(! preg_match('/^[123]x0{5}/', $site), 'Kunci Turnstile bukan kunci uji.', 'Kunci Turnstile adalah kunci uji Cloudflare (selalu lolos). Pakai kunci asli untuk produksi.');
        $this->check((bool) config('services.turnstile.check_hostname'), 'Hostname Turnstile diperiksa.', 'TURNSTILE_CHECK_HOSTNAME=false hanya untuk kunci uji. Isi true.');

        $this->check(config('mail.default') === 'smtp', 'Email dikirim lewat SMTP.', 'MAIL_MAILER harus smtp (sekarang: '.config('mail.default').').');
        $missing = array_filter(['MAIL_HOST' => 'host', 'MAIL_USERNAME' => 'username', 'MAIL_PASSWORD' => 'password'], fn (string $key) => blank(config("mail.mailers.smtp.{$key}")));
        $this->check($missing === [], 'Pengaturan SMTP terisi.', 'Belum diisi: '.implode(', ', array_keys($missing)).'.');
        $from = (string) config('mail.from.address');
        $this->check(filter_var($from, FILTER_VALIDATE_EMAIL) !== false && ! str_ends_with($from, '@example.com'), 'Alamat pengirim email terisi.', 'MAIL_FROM_ADDRESS harus alamat pengirim yang sudah diverifikasi di Brevo.');

        if (config('services.whatsapp.enabled')) {
            $this->check(WhatsAppSender::configured(), 'Pengaturan WhatsApp terisi.', 'Periksa pengaturan WHATSAPP_* serta tanggal dan lokasi di config/event.php.');
        }
    }

    private function content(): void
    {
        foreach (['date' => 'tanggal', 'location' => 'lokasi', 'help_contact' => 'kontak bantuan'] as $key => $label) {
            $this->check(filled(config("event.{$key}")), "Teks {$label} acara terisi.", "Teks {$label} acara belum diisi di config/event.php (halaman \"pendaftaran diterima\" kosong).", warnOnly: true);
        }

        try {
            $settings = EventSetting::current();
            $this->check($settings->isCompleteForPaidPhase(), 'Nama acara dan data rekening terisi.', 'Nama acara atau data rekening belum lengkap (menu Pengaturan).', warnOnly: true);
            $this->check(TicketType::query()->whereNotNull('starts_at')->exists(), 'Ada fase tiket yang dijadwalkan.', 'Belum ada fase tiket yang dijadwalkan (menu Pengaturan).', warnOnly: true);
        } catch (Throwable) {
            $this->check(false, '', 'Pengaturan acara belum ada (migrasi belum dijalankan?).');
        }
    }

    /** Prints one line and counts it: failure (fix before release), warning (fine to release, but know it) or plain OK. */
    private function check(bool $passes, string $ok, string $problem, bool $warnOnly = false, bool $info = false): void
    {
        if ($passes) {
            $this->line('  <fg=green>[OK]</>        '.$ok);

            return;
        }

        if ($info) {
            $this->line('  <fg=blue>[INFO]</>      '.$ok);

            return;
        }

        if ($warnOnly) {
            $this->warnings++;
            $this->line('  <fg=yellow>[PERINGATAN]</> '.$problem);

            return;
        }

        $this->failures++;
        $this->line('  <fg=red>[GAGAL]</>     '.$problem);
    }
}
