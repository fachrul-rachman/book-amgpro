<?php

namespace App\Http\Requests;

use App\Enums\TicketCode;
use App\Support\AgencyCode;
use Illuminate\Validation\Rule;

class RegisterRequest extends ParticipantRegistrationRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            ...AgencyCode::inputRules(),
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            ...$this->participantRules(),
            'sender_account_name' => ['required', 'string', 'max:255', 'not_in:-'],
            'proof' => ['required', 'file', 'max:4096', 'mimes:jpg,jpeg,png'],
            'phase' => ['required', Rule::enum(TicketCode::class)->only([TicketCode::EarlyBird1, TicketCode::EarlyBird2])],
            'turnstile_token' => ['required', 'string', 'max:2048'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...$this->participantMessages(),
            'agency_suffix.regex' => 'Kode agency hanya boleh berisi angka (maksimal 10 digit).',
            'sender_account_name.required' => 'Masukkan nama pemilik rekening pengirim.',
            'sender_account_name.not_in' => 'Masukkan nama pemilik rekening pengirim.',
            'proof.mimes' => 'Bukti transfer harus berupa gambar JPG atau PNG.',
            'proof.max' => 'Ukuran bukti transfer maksimal 4 MB.',
            'proof.uploaded' => 'Bukti transfer gagal diunggah. Pastikan ukuran maksimal 4 MB.',
            'turnstile_token.required' => 'Selesaikan verifikasi keamanan terlebih dahulu.',
            'phase.enum' => 'Fase pendaftaran tidak valid. Muat ulang halaman.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'agency_prefix' => 'Awalan kode agency',
            'agency_suffix' => 'Kode agency',
            'full_name' => 'Nama lengkap',
            'memorial_director_name' => 'Nama Memorial Director',
            'email' => 'Email',
            'whatsapp_phone' => 'Nomor WhatsApp',
            'sender_account_name' => 'Nama pemilik rekening pengirim',
            'proof' => 'Bukti transfer',
        ];
    }
}
