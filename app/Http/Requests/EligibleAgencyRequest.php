<?php

namespace App\Http\Requests;

use App\Models\EligibleAgency;
use App\Support\AgencyCode;
use Illuminate\Foundation\Http\FormRequest;

/** Create (code + name + level) or edit (name + level only: the code is the record's identity). */
class EligibleAgencyRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $rules = [
            'full_name' => ['required', 'string', 'max:255'],
            'level' => ['required', 'string', 'max:100'],
        ];

        if ($this->route('agency') === null) {
            $rules['agency_suffix'] = ['required', 'string', 'regex:'.AgencyCode::SUFFIX_PATTERN, function (string $attribute, mixed $value, \Closure $fail) {
                if (EligibleAgency::query()->whereKey(AgencyCode::fromSuffix((string) $value))->exists()) {
                    $fail('Kode agency sudah ada di daftar.');
                }
            }];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['agency_suffix.regex' => 'Kode agency hanya boleh berisi angka (maksimal 10 digit).'];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['agency_suffix' => 'Kode agency', 'full_name' => 'Nama lengkap', 'level' => 'Level'];
    }
}
