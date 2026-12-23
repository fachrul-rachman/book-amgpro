<?php

namespace App\Providers;

use App\Support\AgencyCode;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Timestamps are stored in UTC (config/app.php); convert to Asia/Jakarta only for display and exports.
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): Password => Password::min(12));

        // Public registration: bounded per IP, and per IP + code. Initial values, to tune with real traffic.
        // The per-IP ceilings are generous on purpose: several agents may register from the office Wi-Fi (one IP).
        RateLimiter::for('register', fn (Request $request) => [
            Limit::perMinute(50)->by('register-ip|'.$request->ip()),
            Limit::perMinute(5)->by('register-code|'.$this->agencyRateLimitKey($request)),
        ]);

        // Check-in at the door: generous (a queue of people), but per signed-in operator so nobody can hammer it.
        RateLimiter::for('scan', fn (Request $request) => Limit::perMinute(120)->by('scan|'.(Auth::id() ?? $request->ip())));
        RateLimiter::for('bulk-approve', fn (Request $request) => Limit::perMinute(12)->by('bulk-approve|'.(Auth::id() ?? $request->ip())));
        RateLimiter::for('bulk-check-in', fn (Request $request) => Limit::perMinute(12)->by('bulk-check-in|'.(Auth::id() ?? $request->ip())));

        // The code lookup (every registration starts with it) is a guessing target: tighter, and counted separately from submissions.
        RateLimiter::for('lookup', fn (Request $request) => [
            Limit::perMinute(100)->by('lookup-ip|'.$request->ip()),
            Limit::perMinute(5)->by('lookup-code|'.$this->agencyRateLimitKey($request)),
        ]);

        RateLimiter::for('completion-check', fn (Request $request) => Limit::perMinute(30)->by('completion-check|'.$request->ip()));
        RateLimiter::for('completion-save', fn (Request $request) => Limit::perMinute(15)->by('completion-save|'.$request->ip()));

        $proxies = config('app.trusted_proxies');
        if (is_string($proxies) && $proxies !== '') {
            TrustProxies::at($proxies === '*' ? '*' : explode(',', $proxies));
        }
    }

    private function agencyRateLimitKey(Request $request): string
    {
        $code = AgencyCode::fromFormInput(
            $request->input('agency_suffix'),
            $request->input('agency_prefix', AgencyCode::PREFIX),
        );

        return $request->ip().'|'.($code ?? 'invalid');
    }
}
