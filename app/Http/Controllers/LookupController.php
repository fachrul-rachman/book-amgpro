<?php

namespace App\Http\Controllers;

use App\Http\Requests\LookupRequest;
use App\Services\FreeEligibility;
use App\Services\TurnstileVerifier;
use App\Support\AgencyCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class LookupController extends Controller
{
    /** Own Turnstile action ("lookup"): a registration token cannot be replayed here, nor the other way round. */
    public function __invoke(LookupRequest $request, TurnstileVerifier $turnstile, FreeEligibility $eligibility): JsonResponse
    {
        if (! $turnstile->verify($request->input('turnstile_token'), 'lookup', $request->ip(), $request->getHost())) {
            throw ValidationException::withMessages(['turnstile_token' => 'Verifikasi keamanan gagal. Silakan coba lagi.']);
        }

        return response()->json($eligibility->check(
            $request->string('agency_suffix')->toString(),
            $request->string('agency_prefix', AgencyCode::PREFIX)->toString(),
        ), headers: ['Cache-Control' => 'no-store']);
    }
}
