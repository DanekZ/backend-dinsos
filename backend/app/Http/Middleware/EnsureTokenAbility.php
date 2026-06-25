<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTokenAbility
{
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $user = $request->user();

        if ($user === null) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        // If no access token is present (e.g. session-based / TransientToken auth),
        // treat as wildcard — auth:sanctum already validated the principal.
        if ($user->currentAccessToken() === null) {
            return $next($request);
        }

        if (! $user->tokenCan($ability)) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        return $next($request);
    }
}
