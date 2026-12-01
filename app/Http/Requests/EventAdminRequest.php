<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Create or edit an Event Admin account. On edit the password is optional (blank = keep). */
class EventAdminRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // Compare and store the canonical phone; an unusable number becomes a value the regex below refuses.
        $this->merge(['phone' => Phone::normalize($this->input('phone')) ?? 'tidak-valid']);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        /** @var User|null $account */
        $account = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'regex:/^628\d{8,11}$/', Rule::unique('users', 'phone')->ignore($account?->id)],
            'password' => [$account ? 'nullable' : 'required', 'string', 'confirmed', Password::defaults()],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Nomor telepon tidak valid.',
            'phone.unique' => 'Nomor telepon sudah terdaftar.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'Nama lengkap', 'phone' => 'Nomor telepon', 'password' => 'Kata sandi'];
    }
}
