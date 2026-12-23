<?php

namespace App\Http\Controllers;

use App\Actions\RegisterFreeBooking;
use App\Exceptions\RegistrationRejected;
use App\Http\Requests\FreeRegisterRequest;
use App\Services\TurnstileVerifier;
use App\Support\AgencyCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class FreeRegistrationController extends Controller
{
    public function store(FreeRegisterRequest $request, TurnstileVerifier $turnstile, RegisterFreeBooking $register): RedirectResponse
    {
        if (! $turnstile->verify($request->input('turnstile_token'), 'register', $request->ip(), $request->getHost())) {
            throw ValidationException::withMessages(['turnstile_token' => 'Verifikasi keamanan gagal. Silakan coba lagi.']);
        }

        try {
            $register->handle(
                $request->string('agency_suffix')->toString(),
                $request->string('memorial_director_name')->toString(),
                $request->string('email')->toString(),
                $request->string('whatsapp_phone')->toString(),
                $request->whatsappOptIn(),
                $request->string('agency_prefix', AgencyCode::PREFIX)->toString(),
            );
        } catch (RegistrationRejected $e) {
            throw ValidationException::withMessages([$e->field => $e->getMessage()]);
        }

        return redirect()->route('registration.done')->with(['registered' => 'free', 'registered_whatsapp' => $request->whatsappOptIn()]);
    }
}
