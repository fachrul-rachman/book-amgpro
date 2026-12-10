<?php

use App\Models\User;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;

describe('CSRF protection', function () {
    // The framework switches the check off while tests run; these tests switch it back on.
    beforeEach(fn () => app()['env'] = 'production');

    it('refuses every state-changing route without a token', function (string $method, string $url, string $role) {
        if ($role !== 'guest') {
            $this->actingAs($role === 'main_admin' ? User::factory()->mainAdmin()->create() : User::factory()->eventAdmin()->create());
        }

        $this->call($method, $url)->assertStatus(419);
    })->with([
        'login' => ['POST', '/login', 'guest'],
        'logout' => ['POST', '/logout', 'main_admin'],
        'register (paid)' => ['POST', '/register', 'guest'],
        'register (free)' => ['POST', '/register/free', 'guest'],
        'lookup' => ['POST', '/lookup', 'guest'],
        'check missing booking data' => ['POST', '/lengkapi-data/cek', 'guest'],
        'complete booking data' => ['POST', '/lengkapi-data', 'guest'],
        'settings' => ['POST', '/admin/settings', 'main_admin'],
        'approve' => ['POST', '/admin/bookings/1/approve', 'main_admin'],
        'bulk approve' => ['POST', '/admin/bookings/bulk-approve', 'main_admin'],
        'cancel' => ['POST', '/admin/bookings/1/cancel', 'main_admin'],
        'undo check-in' => ['POST', '/admin/bookings/1/undo-check-in', 'main_admin'],
        'delete a free participant' => ['DELETE', '/admin/eligibility/AZHR000001', 'main_admin'],
        'import' => ['POST', '/admin/eligibility/import', 'main_admin'],
        'new account' => ['POST', '/admin/accounts', 'main_admin'],
        'scan' => ['POST', '/checkin/scan', 'event_admin'],
        'manual check-in' => ['POST', '/checkin/bookings/1', 'event_admin'],
        'bulk check-in' => ['POST', '/checkin/bookings/bulk-check-in', 'event_admin'],
    ]);

    it('accepts the same request with the right token', function () {
        $this->actingAs(User::factory()->mainAdmin()->create());

        $this->withSession(['_token' => 'abc'])->post('/logout', ['_token' => 'abc'])->assertRedirect();
    });
});

describe('errors', function () {
    it('shows a plain page, with no detail, when something breaks', function () {
        config(['app.debug' => false]);
        Route::get('/_boom', fn () => throw new RuntimeException('internal-detail-xyz'));

        $this->get('/_boom')->assertStatus(500)->assertDontSee('internal-detail-xyz')->assertDontSee('RuntimeException')->assertDontSee('vendor/laravel');
        $this->get('/no/such/page')->assertNotFound()->assertDontSee('vendor/laravel');
    });
});

describe('what the browser may keep', function () {
    it('keeps no copy of any page behind the login', function () {
        $withoutNoStore = function (array $urls) {
            return collect($urls)->filter(fn (string $url) => ! str_contains((string) $this->get($url)->assertOk()->headers->get('Cache-Control'), 'no-store'))->values()->all();
        };

        $this->actingAs(User::factory()->mainAdmin()->create());
        expect($withoutNoStore(['/admin', '/admin/bookings', '/admin/reports', '/admin/eligibility', '/admin/accounts', '/admin/settings']))->toBe([]);

        $this->actingAs(User::factory()->eventAdmin()->create());
        expect($withoutNoStore(['/checkin', '/checkin/search']))->toBe([]);
    });
});

describe('the web server policy', function () {
    $nginx = fn () => file_get_contents(base_path('docker/nginx.conf'));

    it('sends the security headers, and a content policy that allows only what is used', function () use ($nginx) {
        $conf = $nginx();

        foreach (['X-Content-Type-Options "nosniff"', 'X-Frame-Options "DENY"', 'Referrer-Policy "strict-origin-when-cross-origin"', 'Permissions-Policy "camera=(self), microphone=(), geolocation=()"', 'Cross-Origin-Opener-Policy "same-origin"'] as $header) {
            expect($conf)->toContain($header);
        }

        preg_match('/Content-Security-Policy "([^"]+)"/', $conf, $match);
        $policy = $match[1] ?? '';

        expect($policy)->toContain("default-src 'self'")->toContain("object-src 'none'")->toContain("base-uri 'self'")->toContain("form-action 'self'")->toContain("frame-ancestors 'none'")
            // Turnstile is the only outside party, and only for what it needs.
            ->toContain('script-src \'self\' \'wasm-unsafe-eval\' https://challenges.cloudflare.com')->toContain('frame-src https://challenges.cloudflare.com')
            // No general eval, no inline scripts, no wildcard.
            ->not->toContain("'unsafe-eval'")->not->toMatch("/script-src[^;]*'unsafe-inline'/")->not->toContain(' * ')->not->toContain('http:');
    });

    it('has no inline script or event handler that the content policy would block', function () {
        foreach (glob(base_path('resources/views/*.blade.php')) as $view) {
            $html = file_get_contents($view);

            expect($html)->not->toMatch('/<script(?![^>]*\bsrc=)(?![^>]*type=["\']application\/json)/i', basename($view))->not->toMatch('/\son[a-z]+=/i', basename($view));
        }
    });

    it('does not announce itself and caps the request size', function () use ($nginx) {
        expect($nginx())->toContain('server_tokens off')->toMatch('/client_max_body_size \d+m;/');
        expect(file_get_contents(base_path('docker/php.ini')))->toContain('expose_php = Off');
    });
});

describe('Trusted hosts', function () {
    afterEach(fn () => Request::setTrustedHosts([]));

    it('answers only to the exact host names, and to loopback on /up for the container health check', function () {
        config(['app.trusted_hosts' => ['acara.example.org']]);
        $patterns = function (string $path): array {
            app()->instance('request', Request::create($path));

            return (new TrustHosts(app()))->hosts();
        };
        $hostOf = fn (string $path, string $host) => fn () => Request::create($path, server: ['HTTP_HOST' => $host])->getHost();

        Request::setTrustedHosts($patterns('/'));
        expect($hostOf('/', 'acara.example.org')())->toBe('acara.example.org');
        foreach (['acara.example.org.evil.net', 'evil-acara.example.org', 'acaraXexample.org', '127.0.0.1'] as $bad) {
            expect($hostOf('/', $bad))->toThrow(SuspiciousOperationException::class);
        }

        Request::setTrustedHosts($patterns('/up'));
        expect($hostOf('/up', '127.0.0.1')())->toBe('127.0.0.1');
        expect($hostOf('/up', 'evil.net'))->toThrow(SuspiciousOperationException::class);
    });

    it('trusts nothing in particular when no host list is set', function () {
        config(['app.trusted_hosts' => []]);
        app()->instance('request', Request::create('/up'));

        expect((new TrustHosts(app()))->hosts())->toBe([]);
    });
});
