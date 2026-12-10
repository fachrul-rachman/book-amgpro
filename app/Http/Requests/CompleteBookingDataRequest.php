<?php

namespace App\Http\Requests;

class CompleteBookingDataRequest extends LookupRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'memorial_director_name' => ['sometimes', 'required', 'string', 'max:255', 'not_in:-'],
            'sender_account_name' => ['sometimes', 'required', 'string', 'max:255', 'not_in:-'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            ...parent::attributes(),
            'memorial_director_name' => 'Nama Memorial Director',
            'sender_account_name' => 'Nama pemilik rekening pengirim',
        ];
    }
}
