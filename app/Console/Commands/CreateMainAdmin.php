<?php

namespace App\Console\Commands;

use App\Console\Concerns\AsksForPassword;
use App\Enums\Role;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Console\Command;

use function Laravel\Prompts\text;

class CreateMainAdmin extends Command
{
    use AsksForPassword;

    protected $signature = 'admin:create';

    protected $description = 'Buat akun Admin Utama (interaktif; kata sandi tidak lewat argumen)';

    public function handle(): int
    {
        $name = text(label: 'Nama lengkap', required: true, validate: ['max:255']);
        $phone = text(
            label: 'Nomor telepon (untuk login)',
            required: true,
            validate: function (string $value) {
                $phone = Phone::normalize($value);

                return match (true) {
                    $phone === null => 'Nomor telepon tidak valid.',
                    User::where('phone', $phone)->exists() => 'Nomor telepon sudah terdaftar.',
                    default => null,
                };
            },
        );

        User::create([
            'name' => $name,
            'phone' => Phone::normalize($phone),
            'password' => $this->askForPassword(),
            'role' => Role::MainAdmin,
        ]);

        $this->info('Admin Utama dibuat.');

        return self::SUCCESS;
    }
}
