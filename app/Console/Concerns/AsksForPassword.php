<?php

namespace App\Console\Concerns;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;

/** Passwords are only ever typed into a hidden prompt, never passed as a command argument. */
trait AsksForPassword
{
    private function askForPassword(): string
    {
        $value = password(
            label: 'Kata sandi',
            required: true,
            validate: fn (string $value) => Validator::make(['password' => $value], ['password' => Password::defaults()])
                ->errors()->first('password') ?: null,
        );

        password(
            label: 'Ulangi kata sandi',
            required: true,
            validate: fn (string $again) => $again === $value ? null : 'Kata sandi tidak sama.',
        );

        return $value;
    }
}
