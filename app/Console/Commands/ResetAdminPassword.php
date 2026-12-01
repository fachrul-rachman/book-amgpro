<?php

namespace App\Console\Commands;

use App\Console\Concerns\AsksForPassword;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Console\Command;

use function Laravel\Prompts\text;

class ResetAdminPassword extends Command
{
    use AsksForPassword;

    protected $signature = 'admin:reset-password';

    protected $description = 'Atur ulang kata sandi akun (interaktif). Sesi lama otomatis keluar.';

    public function handle(): int
    {
        $phone = text(
            label: 'Nomor telepon akun',
            required: true,
            validate: fn (string $value) => User::where('phone', Phone::normalize($value) ?? '')->exists()
                ? null
                : 'Akun tidak ditemukan.',
        );

        User::where('phone', Phone::normalize($phone))->firstOrFail()->update(['password' => $this->askForPassword()]);

        $this->info('Kata sandi diubah.');

        return self::SUCCESS;
    }
}
