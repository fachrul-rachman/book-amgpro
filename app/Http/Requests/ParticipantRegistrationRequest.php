<?php

namespace App\Http\Requests;

use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;

abstract class ParticipantRegistrationRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    protected function whatsappRules(): array
    {
        return [
            'whatsapp_phone' => ['required', 'string', 'regex:/^628[0-9]{8,11}$/D'],
            'whatsapp_consent' => config('services.whatsapp.enabled') ? ['accepted'] : ['exclude'],
        ];
    }

    public function whatsappOptIn(): bool
    {
        return $this->validated('whatsapp_consent') !== null;
    }

    protected function prepareForValidation(): void
    {
        $phone = $this->input('whatsapp_phone');

        if (is_string($phone) && strlen($phone) <= 40 && preg_match('/\A(?:\+62|[0-9])[0-9 ().-]*\z/', $phone) === 1) {
            $this->merge(['whatsapp_phone' => Phone::normalize($phone) ?? $phone]);
        }
    }

    /** @return array<string, string> */
    protected function whatsappMessages(): array
    {
        return [
            'whatsapp_phone.required' => 'Masukkan nomor WhatsApp Anda.',
            'whatsapp_phone.regex' => 'Masukkan nomor WhatsApp dengan format nomor Indonesia, misalnya 081234567890.',
            'whatsapp_consent.accepted' => 'Centang persetujuan untuk menerima tiket lewat WhatsApp.',
        ];
    }
}
