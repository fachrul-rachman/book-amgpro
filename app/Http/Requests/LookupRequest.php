<?php

namespace App\Http\Requests;

use App\Support\AgencyCode;
use Illuminate\Foundation\Http\FormRequest;

/** The free-phase "is this code on the list?" question. */
class LookupRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'agency_suffix' => ['required', 'string', 'regex:'.AgencyCode::SUFFIX_PATTERN],
            'turnstile_token' => ['required', 'string', 'max:2048'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'agency_suffix.regex' => 'Kode agency hanya boleh berisi angka (maksimal 10 digit).',
            'turnstile_token.required' => 'Selesaikan verifikasi keamanan terlebih dahulu.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['agency_suffix' => 'Kode agency'];
    }
}
