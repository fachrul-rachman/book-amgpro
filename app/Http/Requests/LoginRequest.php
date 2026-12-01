<?php

namespace App\Http\Requests;

use App\Support\Phone;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Log in with phone + password. Inactive accounts fail like wrong credentials,
     * and every failure shows the same message.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureNotRateLimited();

        $phone = Phone::normalize($this->string('phone')->toString());

        if ($phone === null || ! Auth::attempt(['phone' => $phone, 'password' => $this->string('password')->toString(), 'is_active' => true])) {
            foreach ($this->throttleKeys() as $key) {
                RateLimiter::hit($key);
            }

            throw ValidationException::withMessages(['phone' => 'Nomor telepon atau kata sandi salah.']);
        }

        foreach ($this->throttleKeys() as $key) {
            RateLimiter::clear($key);
        }
    }

    /** Limits: 5 tries per minute per IP + phone, 20 per minute per IP. */
    private function ensureNotRateLimited(): void
    {
        $limits = array_combine($this->throttleKeys(), [5, 20]);

        foreach ($limits as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                event(new Lockout($this));

                throw ValidationException::withMessages([
                    'phone' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.',
                ]);
            }
        }
    }

    /** @return list<string> */
    private function throttleKeys(): array
    {
        $phone = Phone::normalize($this->string('phone')->toString()) ?? 'invalid';

        return ['login|'.$this->ip().'|'.$phone, 'login-ip|'.$this->ip()];
    }
}
