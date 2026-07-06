<?php

namespace App\Http\Middleware;

use App\Services\Hardening\CaptchaVerifier;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireCaptcha
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app(CaptchaVerifier::class)->verify($request)) {
            return $next($request);
        }

        return response()->json([
            'message' => 'Captcha tidak valid.',
            'errors' => ['captcha_token' => ['Captcha tidak valid.']],
        ], 422);
    }
}
