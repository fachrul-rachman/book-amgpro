<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Console\Exception\InvalidOptionException;

it('creates a Main Admin through the interactive command', function () {
    $this->artisan('admin:create')
        ->expectsQuestion('Nama lengkap', 'Budi Santoso')
        ->expectsQuestion('Nomor telepon (untuk login)', '0812-3456-7890')
        ->expectsQuestion('Kata sandi', 'kata-sandi-panjang-1')
        ->expectsQuestion('Ulangi kata sandi', 'kata-sandi-panjang-1')
        ->expectsOutput('Admin Utama dibuat.')
        ->assertSuccessful();

    $user = User::firstWhere('phone', '6281234567890');
    expect($user->role)->toBe(Role::MainAdmin)
        ->and($user->is_active)->toBeTrue()
        ->and(Hash::check('kata-sandi-panjang-1', $user->password))->toBeTrue();
});

it('does not accept the password as a command argument', function () {
    expect(fn () => $this->artisan('admin:create', ['--password' => 'rahasia-banget-1']))
        ->toThrow(InvalidOptionException::class);
    expect(User::count())->toBe(0);
});

it('resets a password and signs out old sessions', function () {
    User::factory()->mainAdmin()->create(['phone' => '6281234567890']);

    $this->artisan('admin:reset-password')
        ->expectsQuestion('Nomor telepon akun', '081234567890')
        ->expectsQuestion('Kata sandi', 'sandi-baru-panjang-1')
        ->expectsQuestion('Ulangi kata sandi', 'sandi-baru-panjang-1')
        ->assertSuccessful();

    expect(Hash::check('sandi-baru-panjang-1', User::first()->password))->toBeTrue();
});
