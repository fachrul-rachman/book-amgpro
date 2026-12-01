<?php

namespace App\Http\Requests;

use App\Enums\TicketCode;
use App\Support\AgencyCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Only the code and the email: the name and level always come from the eligibility record. */
class FreeRegisterRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'agency_suffix' => ['required', 'string', 'regex:'.AgencyCode::SUFFIX_PATTERN],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'phase' => ['required', Rule::enum(TicketCode::class)->only([TicketCode::Free])],
            'turnstile_token' => ['required', 'string', 'max:2048'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'agency_suffix.regex' => 'Kode agency hanya boleh berisi angka (maksimal 10 digit).',
            'turnstile_token.required' => 'Selesaikan verifikasi keamanan terlebih dahulu.',
            'phase.enum' => 'Fase pendaftaran tidak valid. Muat ulang halaman.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['agency_suffix' => 'Kode agency', 'email' => 'Email'];
    }
}
