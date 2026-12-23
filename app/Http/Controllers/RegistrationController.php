<?php

namespace App\Http\Controllers;

use App\Actions\RegisterPaidBooking;
use App\Enums\TicketCode;
use App\Exceptions\InvalidImage;
use App\Exceptions\RegistrationRejected;
use App\Http\Requests\RegisterRequest;
use App\Models\EventSetting;
use App\Models\TicketType;
use App\Services\TurnstileVerifier;
use App\Support\AgencyCode;
use App\Support\ImageSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RegistrationController extends Controller
{
    public function show(): Response
    {
        $settings = EventSetting::current();
        $phase = TicketType::activeAt(now());

        return Inertia::render('registration/show', [
            'event' => [
                'name' => $settings->event_name,
                'banner_url' => BannerController::url($settings),
            ],
            // null = registration closed.
            'phase' => $phase ? [
                'code' => $phase->code->value,
                'label' => $phase->code->label(),
                'price_idr' => $phase->price_idr,
                'paid' => $phase->code->isPaid(),
            ] : null,
            'bank' => $phase?->code->isPaid() ? [
                'name' => $settings->bank_name,
                'account_number' => $settings->bank_account_number,
                'account_holder' => $settings->bank_account_holder,
            ] : null,
            'turnstile_site_key' => config('services.turnstile.site_key'),
            'whatsapp_enabled' => (bool) config('services.whatsapp.enabled'),
        ]);
    }

    public function store(RegisterRequest $request, TurnstileVerifier $turnstile, RegisterPaidBooking $register): RedirectResponse
    {
        if (! $turnstile->verify($request->input('turnstile_token'), 'register', $request->ip(), $request->getHost())) {
            throw ValidationException::withMessages([
                'turnstile_token' => 'Verifikasi keamanan gagal. Silakan coba lagi.',
            ]);
        }

        try {
            $proof = ImageSanitizer::sanitize($request->file('proof')->getRealPath(), [IMAGETYPE_JPEG, IMAGETYPE_PNG]);
        } catch (InvalidImage $e) {
            throw ValidationException::withMessages(['proof' => $e->getMessage()]);
        }

        try {
            $register->handle(
                TicketCode::from($request->input('phase')),
                $request->input('agency_suffix'),
                preg_replace('/\s+/', ' ', $request->input('full_name')),
                $request->string('memorial_director_name')->toString(),
                $request->input('email'),
                $request->string('sender_account_name')->toString(),
                $proof,
                $request->string('whatsapp_phone')->toString(),
                $request->whatsappOptIn(),
                $request->string('agency_prefix', AgencyCode::PREFIX)->toString(),
            );
        } catch (RegistrationRejected $e) {
            throw ValidationException::withMessages([$e->field => $e->getMessage()]);
        }

        return redirect()->route('registration.done')->with(['registered' => 'paid', 'registered_whatsapp' => $request->whatsappOptIn()]);
    }

    public function done(): Response|RedirectResponse
    {
        if (! session()->has('registered')) {
            return redirect()->route('home');
        }

        return Inertia::render('registration/done', [
            'kind' => session('registered'),
            'whatsapp' => (bool) session('registered_whatsapp'),
            'event' => ['name' => EventSetting::current()->event_name],
            'info' => Arr::only(config('event'), ['date', 'location', 'help_contact']),
        ]);
    }
}
