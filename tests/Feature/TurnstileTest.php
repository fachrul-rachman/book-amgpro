<?php

use App\Services\TurnstileVerifier;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function verifyToken(?string $token = 'tok', string $action = 'register', string $host = 'daftar.test'): bool
{
    return app(TurnstileVerifier::class)->verify($token, $action, '203.0.113.9', $host);
}

beforeEach(fn () => config(['services.turnstile.secret_key' => 'test-secret', 'services.turnstile.check_hostname' => true]));

it('accepts a token Cloudflare confirms and sends the secret, token and IP', function () {
    fakeTurnstile(['success' => true, 'action' => 'register', 'hostname' => 'daftar.test']);

    expect(verifyToken())->toBeTrue();

    Http::assertSent(fn (Request $r) => $r['secret'] === 'test-secret' && $r['response'] === 'tok' && $r['remoteip'] === '203.0.113.9');
});

it('rejects tokens Cloudflare refuses', function () {
    fakeTurnstile(['success' => false, 'error-codes' => ['timeout-or-duplicate']]);

    expect(verifyToken())->toBeFalse();
});

it('rejects a token issued for another action', function () {
    fakeTurnstile(['success' => true, 'action' => 'lookup']);

    expect(verifyToken())->toBeFalse();
});

it('rejects a token issued for another hostname, unless hostname checking is off', function () {
    fakeTurnstile(['success' => true, 'hostname' => 'evil.test']);

    expect(verifyToken())->toBeFalse();

    config(['services.turnstile.check_hostname' => false]);
    expect(verifyToken())->toBeTrue();
});

it('fails closed when Cloudflare is unreachable', function () {
    fakeTurnstile(fn () => throw new ConnectionException('down'));

    expect(verifyToken())->toBeFalse();
});

it('fails closed when Cloudflare answers with a server error', function () {
    fakeTurnstile(fn () => Http::response('oops', 500));

    expect(verifyToken())->toBeFalse();
});

it('fails closed without a token or a configured secret, and never calls Cloudflare', function () {
    fakeTurnstile();

    expect(verifyToken(null))->toBeFalse()
        ->and(verifyToken(''))->toBeFalse()
        ->and(verifyToken(str_repeat('a', 3000)))->toBeFalse();

    config(['services.turnstile.secret_key' => null]);
    expect(verifyToken())->toBeFalse();

    Http::assertNothingSent();
});
