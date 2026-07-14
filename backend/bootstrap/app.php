<?php

use App\Http\Middleware\EnsurePinChanged;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureTokenAbility;
use App\Http\Middleware\NoStoreResponse;
use App\Http\Middleware\RequireCaptcha;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn (Request $request): ?string => null);
        $middleware->alias([
            'role' => EnsureRole::class,
            'captcha' => RequireCaptcha::class,
            'ability' => EnsureTokenAbility::class,
            'abilities' => CheckForAnyAbility::class,
            'no-store' => NoStoreResponse::class,
            'pin.must-change' => EnsurePinChanged::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->respond(function (Response $response, \Throwable $e, Request $request): Response {
            if (! $request->is(
                'api/auth/*',
                'api/penerima/*',
                'api/staff/*',
                'api/public/penerima',
                'api/public/dashboard',
                'api/public/desil',
                'api/public/difabel',
                'api/public/privacy-notice',
                'api/public/reports/aggregate.pdf',
            )) {
                return $response;
            }

            return NoStoreResponse::apply($response);
        });
    })->create();
