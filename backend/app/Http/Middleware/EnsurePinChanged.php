<?php

namespace App\Http\Middleware;

use App\Models\PinCredential;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsurePinChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->mustChange($request->user()?->id)) {
            return response()->json([
                'message' => 'Ganti PIN sementara Anda terlebih dahulu di /api/auth/pin/change.',
            ], 403);
        }

        return $next($request);
    }

    private function mustChange(?int $userId): bool
    {
        if ($userId === null) {
            return false;
        }

        $link = DB::table('recipient_links')
            ->where('user_id', $userId)
            ->whereNotNull('verified_at')
            ->first();

        return $link !== null
            && PinCredential::where('nik_hash', $link->nik_hash)->value('must_change') === true;
    }
}
