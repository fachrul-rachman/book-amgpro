<?php

namespace App\Actions;

use App\Enums\TicketCode;
use App\Models\AuditLog;
use App\Models\EventSetting;
use App\Models\TicketType;
use App\Support\SanitizedImage;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Saves event details and the two paid phase schedules in one transaction, with an audit entry. */
final class UpdateEventSettings
{
    /**
     * @param  array{event_name: ?string, bank_name: ?string, bank_account_number: ?string, bank_account_holder: ?string}  $details
     * @param  array<string, array{starts_at: ?CarbonImmutable, ends_at: ?CarbonImmutable, price_idr: int}>  $phases  keyed by ticket code, times in UTC
     */
    public function handle(array $details, array $phases, ?SanitizedImage $banner): void
    {
        $disk = Storage::disk(config('filesystems.objects'));
        $newKey = $banner ? 'banners/'.Str::ulid().'.'.$banner->extension : null;
        $oldKey = null;

        if ($banner && $newKey) {
            $disk->put($newKey, $banner->bytes);
        }

        try {
            DB::transaction(function () use ($details, $phases, $newKey, &$oldKey) {
                $settings = EventSetting::query()->lockForUpdate()->findOrFail(1);
                $settings->fill($details);
                $changed = array_keys($settings->getDirty());

                if ($newKey) {
                    $oldKey = $settings->banner_object_key;
                    $settings->banner_object_key = $newKey;
                    $changed[] = 'banner';
                }

                $settings->save();

                $this->savePhases($phases);

                // Never log the account number or object keys: only which fields changed.
                AuditLog::record('settings.updated', 'event_settings', 1, [
                    'changed' => array_values(array_diff($changed, ['banner_object_key'])),
                    'phases' => collect($phases)->map(fn (array $p) => [
                        'starts_at' => $p['starts_at']?->toIso8601String(),
                        'ends_at' => $p['ends_at']?->toIso8601String(),
                        'price_idr' => $p['price_idr'],
                    ])->all(),
                ]);
            });
        } catch (Throwable $e) {
            if ($newKey) {
                $this->deleteQuietly($newKey);
            }

            // 23P01: the database refused overlapping phases (backstop for the form validation).
            if ($e instanceof QueryException && $e->getCode() === '23P01') {
                throw ValidationException::withMessages(['phases' => 'Jadwal fase tidak boleh tumpang tindih.']);
            }

            throw $e;
        }

        // The replaced banner is referenced nowhere else (single settings row): safe to delete now.
        if ($oldKey) {
            $this->deleteQuietly($oldKey);
        }
    }

    /** @param  array<string, array{starts_at: ?CarbonImmutable, ends_at: ?CarbonImmutable, price_idr: int}>  $phases */
    private function savePhases(array $phases): void
    {
        // Clear every schedule first (this also removes any left on the free ticket by an earlier version): the
        // no-overlap constraint is checked per statement, so moving phases around one by one could clash with
        // their old values even when the final state is valid.
        TicketType::query()->update(['starts_at' => null, 'ends_at' => null]);

        foreach (TicketCode::paid() as $code) {
            $phase = $phases[$code->value];

            TicketType::query()->where('code', $code->value)->update([
                'price_idr' => $phase['price_idr'],
                'starts_at' => $phase['starts_at'],
                'ends_at' => $phase['ends_at'],
            ]);
        }
    }

    private function deleteQuietly(string $key): void
    {
        try {
            Storage::disk(config('filesystems.objects'))->delete($key);
        } catch (Throwable $e) {
            Log::warning('Could not remove banner object', ['key' => $key, 'exception' => $e::class]);
        }
    }
}
