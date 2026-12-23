<?php

namespace App\Http\Controllers;

use App\Actions\CompleteBookingData;
use App\Http\Requests\CompleteBookingDataRequest;
use App\Http\Requests\LookupRequest;
use App\Services\TurnstileVerifier;
use App\Support\AgencyCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class BookingCompletionController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('registration/complete', [
            'turnstile_site_key' => config('services.turnstile.site_key'),
        ]);
    }

    public function check(LookupRequest $request, CompleteBookingData $completion, TurnstileVerifier $turnstile): JsonResponse
    {
        $this->verify($request, $turnstile, 'complete_lookup');

        return response()->json($completion->check(
            $request->string('agency_suffix')->toString(),
            $request->string('agency_prefix', AgencyCode::PREFIX)->toString(),
        ));
    }

    public function store(CompleteBookingDataRequest $request, CompleteBookingData $completion, TurnstileVerifier $turnstile): JsonResponse
    {
        $this->verify($request, $turnstile, 'complete_save');

        return response()->json([
            'status' => $completion->save(
                $request->string('agency_suffix')->toString(),
                $request->validated(),
                $request->string('agency_prefix', AgencyCode::PREFIX)->toString(),
            ),
        ]);
    }

    private function verify(LookupRequest $request, TurnstileVerifier $turnstile, string $action): void
    {
        if (! $turnstile->verify($request->string('turnstile_token')->toString(), $action, $request->ip(), $request->getHost())) {
            throw ValidationException::withMessages(['turnstile_token' => 'Verifikasi keamanan gagal. Silakan coba lagi.']);
        }
    }
}
