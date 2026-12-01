<?php

use App\Support\Phone;

it('normalizes Indonesian mobile numbers to canonical digits', function (string $input) {
    expect(Phone::normalize($input))->toBe('6281234567890');
})->with(['081234567890', '+62 812-3456-7890', '6281234567890', '81234567890', ' 0812 3456 7890 ']);

it('rejects numbers that are not plausible mobile numbers', function (?string $input) {
    expect(Phone::normalize($input))->toBeNull();
})->with([null, '', 'abc', '0212345678', '08123', '0812345678901234567', '+1 202 555 0100']);
