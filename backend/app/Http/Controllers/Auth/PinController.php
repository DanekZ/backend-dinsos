<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\PinCredential;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Pii\NikHasher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class PinController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const LOCK_MINUTES = 15;

    /**
     * Authenticated penerima sets/updates the PIN bound to their linked nik_hash.
     */
    public function setPin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pin' => ['required', 'string', 'regex:/^\d{6}$/'],
        ]);

        $user = $request->user();

        $link = DB::table('recipient_links')
            ->where('user_id', $user->id)
            ->whereNotNull('verified_at')
            ->first();

        if ($link === null) {
            throw ValidationException::withMessages([
                'nik' => ['NIK belum tertaut. Lakukan penautan terlebih dahulu.'],
            ])->status(422);
        }

        PinCredential::updateOrCreate(
            ['nik_hash' => $link->nik_hash],
            [
                'pin' => $validated['pin'],
                'failed_attempts' => 0,
                'locked_until' => null,
            ],
        );

        AuditLogger::record('pin.set', 'User', $user->id, [], ['nik_hash' => $link->nik_hash]);

        return response()->json(['message' => 'PIN berhasil disimpan.']);
    }

    /**
     * NIK + PIN -> mint a penerima Sanctum token. Generic errors, lockout after 5 fails.
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nik' => ['required', 'string'],
            'pin' => ['required', 'string'],
        ]);

        $nikHash = NikHasher::hash($validated['nik']);
        $cred = PinCredential::where('nik_hash', $nikHash)->first();

        // No credential: generic failure, never reveal existence.
        if ($cred === null) {
            // Intentional: same generic error whether NIK exists or not.
            throw ValidationException::withMessages([
                'nik' => ['NIK atau PIN salah.'],
            ])->status(422);
        }

        // Lock expiry: reset counters so a post-expiry wrong PIN doesn't immediately re-lock.
        if ($cred->locked_until !== null && ! $cred->locked_until->isFuture()) {
            $cred->failed_attempts = 0;
            $cred->locked_until = null;
            $cred->save();
        }

        // Locked: reject with generic message — do NOT reveal lock state per NIK.
        if ($cred->isLocked()) {
            throw ValidationException::withMessages([
                'nik' => ['NIK atau PIN salah.'],
            ])->status(422);
        }

        // Wrong PIN: increment + maybe lock. Use raw attribute to bypass 'hashed' cast.
        if (! Hash::check($validated['pin'], $cred->getAttributes()['pin'])) {
            $cred->failed_attempts++;

            if ($cred->failed_attempts >= self::MAX_ATTEMPTS) {
                $cred->locked_until = now()->addMinutes(self::LOCK_MINUTES);
            }

            $cred->save();

            throw ValidationException::withMessages([
                'nik' => ['NIK atau PIN salah.'],
            ])->status(422);
        }

        // Success: reset counters, resolve/create penerima user + link, mint token.
        $cred->failed_attempts = 0;
        $cred->locked_until = null;
        $cred->save();

        $user = $this->resolvePenerima($nikHash);

        $token = $user->createToken('penerima-pin', ['penerima'])->plainTextToken;

        AuditLogger::record('pin.login.success', 'User', $user->id, [], []);

        return response()->json([
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'role' => $user->role->value,
            ],
        ]);
    }

    /**
     * Find or create the penerima User linked to the given nik_hash via recipient_links.
     */
    private function resolvePenerima(string $nikHash): User
    {
        return DB::transaction(function () use ($nikHash) {
            $link = DB::table('recipient_links')->where('nik_hash', $nikHash)->first();

            if ($link !== null && $link->user_id !== null) {
                return User::findOrFail($link->user_id);
            }

            $user = User::create([
                'nama' => 'Penerima',
                'role' => UserRole::penerima,
                'aktif' => true,
                'password' => null,
            ]);

            DB::table('recipient_links')->updateOrInsert(
                ['nik_hash' => $nikHash],
                [
                    'user_id' => $user->id,
                    'sso_sub' => null,
                    'linked_via' => 'manual',
                    'verified_at' => now(),
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );

            return $user;
        });
    }
}
