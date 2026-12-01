<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Server-side Cloudflare Turnstile check. Fails closed: any doubt means "not verified". */
class TurnstileVerifier
{
    public function verify(?string $token, string $expectedAction, ?string $ip, string $host): bool
    {
        $secret = config('services.turnstile.secret_key');

        if (blank($token) || blank($secret) || strlen($token) > 2048) {
            return false;
        }

        try {
            $response = Http::asForm()->timeout(5)->post(config('services.turnstile.verify_url'), [
                'secret' => $secret,
                'response' => $token,
                'remoteip' => $ip,
            ]);
        } catch (ConnectionException) {
            return false;
        }

        if (! $response->ok() || $response->json('success') !== true) {
            return false;
        }

        $action = $response->json('action');
        if (filled($action) && $action !== $expectedAction) {
            return false;
        }

        $hostname = $response->json('hostname');

        return ! (config('services.turnstile.check_hostname') && filled($hostname) && $hostname !== $host);
    }
}
