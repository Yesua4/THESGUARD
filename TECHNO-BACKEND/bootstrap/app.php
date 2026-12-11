<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        // This backend is API-only (no session-based 'login' web route
        // exists). Laravel's default guest-redirect points at route('login'),
        // which crashes with a 500 instead of a clean 401 whenever a client
        // omits an Accept: application/json header. Disable the redirect.
        $middleware->redirectGuestsTo(fn () => null);

        $middleware->alias([
            'enrolled' => \App\Http\Middleware\EnsureStudentEnrolled::class,
            'password.changed' => \App\Http\Middleware\EnsurePasswordChanged::class,
            'verified.email' => \App\Http\Middleware\EnsureEmailVerified::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn () => true);
    })->create();
