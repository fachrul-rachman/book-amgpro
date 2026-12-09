<?php

namespace App\Http\Requests;

use App\Support\AgencyCode;

/** The name and level always come from the eligibility record. */
class FreeRegisterRequest extends ParticipantRegistrationRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'agency_suffix' => ['required', 'string', 'regex:'.AgencyCode::SUFFIX_PATTERN],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            ...$this->participantRules(),
            'turnstile_token' => ['required', 'string', 'max:2048'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...$this->participantMessages(),
            'agency_suffix.regex' => 'Kode agency hanya boleh berisi angka (maksimal 10 digit).',
            'turnstile_token.required' => 'Selesaikan verifikasi keamanan terlebih dahulu.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['agency_suffix' => 'Kode agency', 'memorial_director_name' => 'Nama Memorial Director', 'email' => 'Email', 'whatsapp_phone' => 'Nomor WhatsApp'];
    }
}
