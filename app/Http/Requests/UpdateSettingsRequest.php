<?php

namespace App\Http\Requests;

use App\Enums\TicketCode;
use App\Models\EventSetting;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSettingsRequest extends FormRequest
{
    private const TIME_FORMAT = 'Y-m-d\TH:i';

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'event_name' => ['nullable', 'string', 'max:255'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'bank_account_number' => ['nullable', 'string', 'max:40', 'regex:/^[0-9][0-9 .\-]*$/'],
            'bank_account_holder' => ['nullable', 'string', 'max:255'],
            'banner' => ['nullable', 'file', 'max:4096', 'mimes:jpg,jpeg,png,webp'],
            'phases' => ['required', 'array'],
            'phases.*.starts_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'phases.*.ends_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'phases.*.price_idr' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'bank_account_number.regex' => 'Nomor rekening hanya boleh berisi angka, spasi, titik, atau strip.',
            'banner.mimes' => 'Banner harus berupa gambar JPG, PNG, atau WebP.',
            'banner.max' => 'Ukuran banner maksimal 4 MB.',
            '*.date_format' => 'Format tanggal dan jam tidak valid.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'event_name' => 'Nama acara',
            'bank_name' => 'Nama bank',
            'bank_account_number' => 'Nomor rekening',
            'bank_account_holder' => 'Nama pemilik rekening',
            'banner' => 'Banner',
            'phases.*.price_idr' => 'Harga',
        ];
    }

    /** @return list<callable> cross-field rules, checked once the basic rules passed */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $phases = $this->phases();

            // Only the paid phases are scheduled; the free ticket has no schedule.
            if (array_keys($phases) !== array_map(fn (TicketCode $c) => $c->value, TicketCode::paid())) {
                $validator->errors()->add('phases', 'Data fase tidak lengkap.');

                return;
            }

            $this->checkEachPhase($validator, $phases);
            $this->checkNoOverlap($validator, $phases);
            $this->checkDistinctPrices($validator, $phases);
            $this->checkCompleteDetails($validator, $phases);
        }];
    }

    /** @return array{event_name: ?string, bank_name: ?string, bank_account_number: ?string, bank_account_holder: ?string} */
    public function details(): array
    {
        return [
            'event_name' => $this->input('event_name'),
            'bank_name' => $this->input('bank_name'),
            'bank_account_number' => $this->input('bank_account_number'),
            'bank_account_holder' => $this->input('bank_account_holder'),
        ];
    }

    /**
     * Phases keyed by ticket code. Times typed in the business time zone come back in UTC.
     *
     * @return array<string, array{starts_at: ?CarbonImmutable, ends_at: ?CarbonImmutable, price_idr: int}>
     */
    public function phases(): array
    {
        $result = [];

        foreach ((array) $this->input('phases', []) as $code => $phase) {
            $result[$code] = [
                'starts_at' => $this->toUtc($phase['starts_at'] ?? null),
                'ends_at' => $this->toUtc($phase['ends_at'] ?? null),
                'price_idr' => (int) ($phase['price_idr'] ?? 0),
            ];
        }

        return $result;
    }

    private function toUtc(?string $local): ?CarbonImmutable
    {
        return $local === null
            ? null
            : CarbonImmutable::createFromFormat(self::TIME_FORMAT, $local, config('event.timezone'))->utc();
    }

    /** @param  array<string, array{starts_at: ?CarbonImmutable, ends_at: ?CarbonImmutable, price_idr: int}>  $phases */
    private function checkEachPhase(Validator $validator, array $phases): void
    {
        foreach ($phases as $code => $phase) {
            if (($phase['starts_at'] === null) !== ($phase['ends_at'] === null)) {
                $validator->errors()->add("phases.$code.ends_at", 'Isi tanggal mulai dan tanggal selesai.');
            } elseif ($phase['starts_at'] && $phase['ends_at']?->lessThanOrEqualTo($phase['starts_at'])) {
                $validator->errors()->add("phases.$code.ends_at", 'Tanggal selesai harus setelah tanggal mulai.');
            }

            if ($phase['starts_at'] && TicketCode::from($code)->isPaid() && $phase['price_idr'] < 1) {
                $validator->errors()->add("phases.$code.price_idr", 'Harga fase berbayar harus lebih dari 0.');
            }
        }
    }

    /** @param  array<string, array{starts_at: ?CarbonImmutable, ends_at: ?CarbonImmutable, price_idr: int}>  $phases */
    private function checkNoOverlap(Validator $validator, array $phases): void
    {
        $scheduled = collect($phases)->filter(fn ($p) => $p['starts_at'] && $p['ends_at'])->sortBy(fn ($p) => $p['starts_at']->getTimestamp());
        $previous = null;

        foreach ($scheduled as $code => $phase) {
            // Half-open intervals: a phase may start exactly when the previous one ends.
            if ($previous && $phase['starts_at']->lessThan($previous['ends_at'])) {
                $validator->errors()->add("phases.$code.starts_at", 'Jadwal tumpang tindih dengan fase lain.');
            }

            $previous = $phase;
        }
    }

    /** @param  array<string, array{starts_at: ?CarbonImmutable, ends_at: ?CarbonImmutable, price_idr: int}>  $phases */
    private function checkDistinctPrices(Validator $validator, array $phases): void
    {
        $one = $phases[TicketCode::EarlyBird1->value];
        $two = $phases[TicketCode::EarlyBird2->value];

        if ($one['starts_at'] && $two['starts_at'] && $one['price_idr'] === $two['price_idr']) {
            $validator->errors()->add('phases.'.TicketCode::EarlyBird2->value.'.price_idr', 'Harga Early Bird 1 dan 2 harus berbeda.');
        }
    }

    /** @param  array<string, array{starts_at: ?CarbonImmutable, ends_at: ?CarbonImmutable, price_idr: int}>  $phases */
    private function checkCompleteDetails(Validator $validator, array $phases): void
    {
        $paidScheduled = $phases[TicketCode::EarlyBird1->value]['starts_at'] || $phases[TicketCode::EarlyBird2->value]['starts_at'];

        if ($paidScheduled && ! (new EventSetting($this->details()))->isCompleteForPaidPhase()) {
            $validator->errors()->add('phases', 'Lengkapi nama acara dan data rekening sebelum menjadwalkan fase berbayar.');
        }
    }
}
