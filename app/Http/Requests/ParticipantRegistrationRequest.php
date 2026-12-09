<?php

namespace App\Http\Requests;

use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;

abstract class ParticipantRegistrationRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    protected function participantRules(): array
    {
        return [
            'memorial_director_name' => ['required', 'string', 'max:255', 'not_in:-'],
            'whatsapp_phone' => ['required', 'string', 'regex:'.Phone::CANONICAL_PATTERN],
            'whatsapp_consent' => config('services.whatsapp.enabled') ? ['accepted'] : ['exclude'],
        ];
    }

    public function whatsappOptIn(): bool
    {
        return $this->validated('whatsapp_consent') !== null;
    }

    protected function prepareForValidation(): void
    {
        $phone = Phone::normalizeMobileInput($this->input('whatsapp_phone'));

        if ($phone !== null) {
            $this->merge(['whatsapp_phone' => $phone]);
        }
    }

    /** @return array<string, string> */
    protected function participantMessages(): array
    {
        return [
            'memorial_director_name.required' => 'Masukkan nama Memorial Director.',
            'memorial_director_name.not_in' => 'Masukkan nama Memorial Director.',
            'whatsapp_phone.required' => 'Masukkan nomor WhatsApp Anda.',
            'whatsapp_phone.regex' => 'Masukkan nomor WhatsApp dengan format nomor Indonesia, misalnya 081234567890.',
            'whatsapp_consent.accepted' => 'Centang persetujuan untuk menerima tiket lewat WhatsApp.',
        ];
    }
}
