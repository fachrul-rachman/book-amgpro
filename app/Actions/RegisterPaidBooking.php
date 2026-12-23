<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Enums\TicketCode;
use App\Exceptions\RegistrationRejected;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\EligibleAgency;
use App\Models\EventSetting;
use App\Services\RegistrationPhase;
use App\Support\AgencyCode;
use App\Support\SanitizedImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Creates a pending booking for the paid phase. Price, phase and level always come from the server,
 * never from the form. No ticket and no email yet: that happens when a Main Admin approves.
 */
final class RegisterPaidBooking
{
    public function __construct(private RegistrationPhase $phase) {}

    /**
     * @param  TicketCode  $seenPhase  the phase the participant saw on the form (rejects stale forms)
     *
     * @throws RegistrationRejected
     */
    public function handle(TicketCode $seenPhase, string $agencySuffix, string $fullName, string $memorialDirectorName, string $email, string $senderAccountName, SanitizedImage $proof, string $phone, bool $whatsappOptIn = false, string $agencyPrefix = AgencyCode::PREFIX): Booking
    {
        $agencyCode = AgencyCode::fromSuffix($agencySuffix, $agencyPrefix);

        // Cheap checks first, so a refused registration never uploads anything.
        $this->phase->open($seenPhase);

        if (Booking::hasActiveFor($agencyCode)) {
            throw RegistrationRejected::duplicate();
        }

        // The page sends a listed agency to the free ticket; a hand-made request must not pay instead.
        if (EligibleAgency::query()->whereKey($agencyCode)->exists()) {
            throw RegistrationRejected::listedForFree();
        }

        $disk = Storage::disk(config('filesystems.objects'));
        $key = 'proofs/'.Str::ulid().'.'.$proof->extension;

        try {
            if ($disk->put($key, $proof->bytes) === false) {
                throw RegistrationRejected::uploadFailed();
            }
        } catch (RegistrationRejected $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('Proof upload failed', ['exception' => $e::class]);

            throw RegistrationRejected::uploadFailed();
        }

        try {
            return DB::transaction(function () use ($seenPhase, $agencyCode, $fullName, $memorialDirectorName, $email, $senderAccountName, $key, $phone, $whatsappOptIn) {
                // Shared lock on the settings row: a settings edit (exclusive) cannot change phases mid-registration.
                EventSetting::query()->sharedLock()->findOrFail(1);

                $type = $this->phase->open($seenPhase);

                try {
                    $booking = Booking::query()->create([
                        'agency_code' => $agencyCode,
                        'full_name' => $fullName,
                        'memorial_director_name' => $memorialDirectorName,
                        'email' => Str::lower($email),
                        'whatsapp_phone' => $phone,
                        'whatsapp_opt_in' => $whatsappOptIn,
                        'level' => Booking::PAID_LEVEL,
                        'ticket_type_id' => $type->id,
                        'price_idr' => $type->price_idr,
                        'status' => BookingStatus::Pending,
                        'sender_account_name' => $senderAccountName,
                        'proof_object_key' => $key,
                    ]);
                } catch (UniqueConstraintViolationException) {
                    // Two simultaneous registrations for one code: the database lets exactly one through.
                    throw RegistrationRejected::duplicate();
                }

                // First line of the booking's history (no actor: the participant is not a user).
                AuditLog::record('booking.created', 'booking', $booking->id, ['phase' => $type->code->value]);

                return $booking;
            });
        } catch (Throwable $e) {
            $this->deleteQuietly($disk, $key);

            throw $e;
        }
    }

    private function deleteQuietly(Filesystem $disk, string $key): void
    {
        try {
            $disk->delete($key);
        } catch (Throwable $e) {
            Log::warning('Could not remove orphan proof object', ['key' => $key, 'exception' => $e::class]);
        }
    }
}
