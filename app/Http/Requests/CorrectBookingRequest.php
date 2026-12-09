<?php

namespace App\Http\Requests;

use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;

class CorrectBookingRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'memorial_director_name' => ['sometimes', 'required', 'string', 'max:255', 'not_in:-'],
            'whatsapp_phone' => ['sometimes', 'required', 'string', 'regex:'.Phone::CANONICAL_PATTERN],
            'remove_whatsapp' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'full_name' => 'Nama lengkap',
            'email' => 'Email',
            'memorial_director_name' => 'Nama Memorial Director',
            'whatsapp_phone' => 'Nomor WhatsApp',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'memorial_director_name.required' => 'Masukkan nama Memorial Director.',
            'memorial_director_name.not_in' => 'Masukkan nama Memorial Director.',
            'whatsapp_phone.required' => 'Masukkan nomor WhatsApp.',
            'whatsapp_phone.regex' => 'Masukkan nomor WhatsApp dengan format nomor Indonesia, misalnya 081234567890.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $phone = Phone::normalizeMobileInput($this->input('whatsapp_phone'));

        if ($phone !== null) {
            $this->merge(['whatsapp_phone' => $phone]);
        }
    }
}
