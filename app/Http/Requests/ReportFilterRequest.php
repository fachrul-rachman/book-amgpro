<?php

namespace App\Http\Requests;

use App\Enums\BookingStatus;
use App\Enums\TicketCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Filters for the report screen and its Excel export (the same request, so both always agree). */
class ReportFilterRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(BookingStatus::class)],
            'ticket' => ['nullable', Rule::enum(TicketCode::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'att_from' => ['nullable', 'date_format:Y-m-d'],
            'att_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:att_from'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['status' => 'Status', 'ticket' => 'Jenis tiket', 'from' => 'Tanggal daftar awal', 'to' => 'Tanggal daftar akhir', 'att_from' => 'Tanggal check-in awal', 'att_to' => 'Tanggal check-in akhir'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'to.after_or_equal' => 'Tanggal daftar akhir tidak boleh sebelum tanggal awal.',
            'att_to.after_or_equal' => 'Tanggal check-in akhir tidak boleh sebelum tanggal awal.',
        ];
    }
}
