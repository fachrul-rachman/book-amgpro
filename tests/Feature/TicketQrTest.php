<?php

use App\Services\TicketQr;
use Illuminate\Contracts\Encryption\DecryptException;

beforeEach(fn () => $this->qr = app(TicketQr::class));

it('makes opaque tokens: fixed prefix, 256 bits, nothing personal', function () {
    $token = $this->qr->newToken();

    expect($token)->toMatch(TicketQr::FORMAT)->toStartWith('AZQ1.');
    // 43 base64url characters carry 256 bits.
    expect(strlen($token))->toBe(5 + 43);
});

it('never repeats a token', function () {
    $tokens = array_map(fn () => $this->qr->newToken(), range(1, 500));

    expect(array_unique($tokens))->toHaveCount(500);
});

it('hashes deterministically with SHA-256, so a scan can be looked up', function () {
    $token = $this->qr->newToken();

    expect($this->qr->hash($token))->toBe(hash('sha256', $token))->toHaveLength(64)
        ->and($this->qr->hash($token))->not->toBe($this->qr->hash($this->qr->newToken()));
});

it('keeps the original recoverable only through the encrypted copy', function () {
    $token = $this->qr->newToken();
    $cipher = $this->qr->encrypt($token);

    expect($cipher)->not->toContain($token)->and($this->qr->decrypt($cipher))->toBe($token);
    expect(fn () => $this->qr->decrypt('bukan-ciphertext'))->toThrow(DecryptException::class);
});

it('draws a PNG QR image', function () {
    $png = $this->qr->png($this->qr->newToken());

    expect(substr($png, 0, 8))->toBe("\x89PNG\r\n\x1a\n");
    [$width, $height] = getimagesizefromstring($png);
    expect($width)->toBe($height)->toBeGreaterThan(200);
});

it('refuses malformed tokens before any lookup', function (string $junk) {
    expect($junk)->not->toMatch(TicketQr::FORMAT);
})->with(['', 'AZQ1.', 'AZQ1.short', 'XXXX.'.str_repeat('a', 43), 'AZQ1.'.str_repeat('a', 44), 'AZQ1.'.str_repeat('!', 43), 'AZQ1.'.str_repeat('a', 43)."\n"]);
