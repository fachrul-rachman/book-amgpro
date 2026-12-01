<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Rejecting or cancelling always needs a reason (it is also emailed to the participant). */
class BookingReasonRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:3', 'max:1000']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['reason' => 'Alasan'];
    }
}
