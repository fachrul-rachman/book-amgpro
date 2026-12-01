<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EligibilityImportRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'extensions:xlsx', 'mimes:xlsx', 'max:'.config('eligibility.max_upload_kb')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'file.required' => 'Pilih file Excel (.xlsx) terlebih dahulu.',
            'file.extensions' => 'File harus berformat .xlsx.',
            'file.mimes' => 'File harus berformat .xlsx.',
            'file.max' => 'Ukuran file maksimal '.round(config('eligibility.max_upload_kb') / 1024).' MB.',
        ];
    }
}
