<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    /**
     * @param  string  ...$roles  Allowed role values, e.g. 'admin', 'operator'.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $this->unauthenticatedResponse();
        }

        if (! in_array($user->role->value, $roles, true)) {
            return $this->forbiddenResponse();
        }

        return $next($request);
    }

    private function unauthenticatedResponse(): Response
    {
        return response()->json([
            'message' => 'Tidak terautentikasi.',
            'errors' => [],
        ], 401);
    }

    private function forbiddenResponse(): Response
    {
        return response()->json([
            'message' => 'Anda tidak memiliki hak akses untuk tindakan ini.',
        ], 403);
    }
}
