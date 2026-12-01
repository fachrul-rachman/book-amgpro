<?php

use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Answer only to the site's own host names (TRUSTED_HOSTS in .env). Empty means any host, which is fine locally.
        // Each name must match exactly (the framework treats entries as unanchored regular expressions). The web container's
        // own health check calls /up with Host 127.0.0.1, so loopback is accepted on that path only.
        $middleware->trustHosts(at: function () {
            $hosts = array_map(fn (string $host) => '^'.preg_quote($host).'$', config('app.trusted_hosts'));

            return $hosts !== [] && request()->is('up') ? [...$hosts, '^127\.0\.0\.1$'] : $hosts;
        }, subdomains: false);
        $middleware->authenticateSessions(); // password change signs out other sessions
        $middleware->alias(['role' => EnsureRole::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => route($request->user()->role->homeRoute()));
        $middleware->web(append: [
            EnsureActiveUser::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
