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
            return response()->json([
                'message' => 'Tidak terautentikasi.',
                'errors' => [],
            ], 401);
        }

        $currentRole = $user->role->value;

        if (! in_array($currentRole, $roles, true)) {
            return response()->json([
                'message' => 'Anda tidak memiliki akses untuk tindakan ini.',
                'errors' => [],
            ], 403);
        }

        return $next($request);
    }
}
