<?php // backend/app/Http/Controllers/Staff/PenerimaPinController.php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\PinCredential;
use App\Support\Audit\AuditLogger;
use App\Support\Pii\NikHasher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PenerimaPinController extends Controller
{
    private const TEMP_TTL_HOURS = 72;

    public function reset(Request $request): JsonResponse
    {
        $nik = $request->validate(['nik' => ['required', 'string', 'regex:/^\d{16}$/']])['nik'];
        $nikHash = NikHasher::hash($nik);

        if (! $this->isOnboardedPenerima($nikHash)) {
            // Generic — never reveal whether a NIK is registered.
            throw ValidationException::withMessages(['nik' => ['NIK tidak dapat direset.']])->status(422);
        }

        $tempPin = $this->writeTempPin($nikHash);
        AuditLogger::record('pin.reset', 'PinCredential', null, [], ['nik_hash' => $nikHash]);

        return response()->json([
            'message' => 'PIN sementara dibuat. Sampaikan ke warga; berlaku 72 jam dan wajib diganti saat login.',
            'temp_pin' => $tempPin,
        ]);
    }

    private function isOnboardedPenerima(string $nikHash): bool
    {
        return DB::table('recipient_links')
            ->where('nik_hash', $nikHash)
            ->whereNotNull('verified_at')
            ->exists();
    }

    private function writeTempPin(string $nikHash): string
    {
        $tempPin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        PinCredential::updateOrCreate(
            ['nik_hash' => $nikHash],
            [
                'pin' => $tempPin, // 'hashed' cast hashes on assignment
                'must_change' => true,
                'temp_expires_at' => now()->addHours(self::TEMP_TTL_HOURS),
                'failed_attempts' => 0,
                'locked_until' => null,
            ],
        );

        return $tempPin;
    }
}
