<?php

namespace App\Http\Requests;

use App\Enums\BookingStatus;
use App\Enums\TicketCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BookingFilterRequest extends FormRequest
{
    /** Columns the list may be sorted by (anything else is refused, never put into SQL). */
    public const SORTS = ['created_at', 'full_name', 'agency_code', 'status', 'price_idr'];

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(BookingStatus::class)],
            'ticket' => ['nullable', Rule::enum(TicketCode::class)],
            'level' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'sort' => ['nullable', Rule::in(self::SORTS)],
            'dir' => ['nullable', Rule::in(['asc', 'desc'])],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['q' => 'Pencarian', 'from' => 'Tanggal awal', 'to' => 'Tanggal akhir'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['to.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal awal.'];
    }
}
