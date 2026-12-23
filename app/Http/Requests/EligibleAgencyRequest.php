<?php

namespace App\Http\Requests;

use App\Models\EligibleAgency;
use App\Support\AgencyCode;
use Illuminate\Foundation\Http\FormRequest;

/** Validate the eligibility record. The agency code is set at creation. */
class EligibleAgencyRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $rules = [
            'full_name' => ['required', 'string', 'max:255'],
            'level' => ['required', 'string', 'max:100'],
            'memorial_director_name' => ['nullable', 'string', 'max:255'],
        ];

        if ($this->route('agency') === null) {
            $rules += AgencyCode::inputRules();
            $rules['agency_suffix'][] = function (string $attribute, mixed $value, \Closure $fail) {
                $code = AgencyCode::fromFormInput($value, $this->input('agency_prefix', AgencyCode::PREFIX));
                if ($code !== null && EligibleAgency::query()->whereKey($code)->exists()) {
                    $fail('Kode agency sudah ada di daftar.');
                }
            };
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
        return ['agency_prefix' => 'Awalan kode agency', 'agency_suffix' => 'Kode agency', 'full_name' => 'Nama lengkap', 'level' => 'Level', 'memorial_director_name' => 'Nama Memorial Director'];
    }
}
