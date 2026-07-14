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

    public function setPin(Request $request): JsonResponse
    {
        $user = $request->user();
        $pin = $this->validatedPin($request);
        $link = $this->verifiedLink($user->id);

        if ($link === null) {
            $this->rejectUnlinked();
        }

        $this->savePin($link->nik_hash, $pin);
        AuditLogger::record('pin.set', 'User', $user->id, [], ['nik_hash' => $link->nik_hash]);

        return response()->json(['message' => 'PIN berhasil disimpan.']);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $this->validatedLogin($request);
        $cred = $this->credentialFor($validated['nik']);
        $this->acceptCredential($cred, $validated['pin']);
        $this->rejectIfTempExpired($cred);
        $user = $this->resolvePenerima($cred->nik_hash);

        AuditLogger::record('pin.login.success', 'User', $user->id, [], []);

        return response()->json($this->tokenPayload($user) + ['must_change' => (bool) $cred->must_change]);
    }

    private function rejectIfTempExpired(PinCredential $cred): void
    {
        if ($cred->temp_expires_at !== null && $cred->temp_expires_at->isPast()) {
            throw ValidationException::withMessages([
                'nik' => ['PIN sementara sudah kedaluwarsa. Minta reset ke petugas.'],
            ])->status(422);
        }
    }

    public function change(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'old_pin' => ['required', 'string'],
            'new_pin' => ['required', 'string', 'regex:/^\d{6}$/'],
        ]);
        $cred = $this->credentialForUser($request->user()->id);
        $this->assertOldPin($cred, $validated['old_pin']);
        if ($this->isWeakPin($validated['new_pin'])) {
            $this->rejectWeakPin();
        }
        $cred->forceFill([
            'pin' => $validated['new_pin'],
            'must_change' => false,
            'temp_expires_at' => null,
        ])->save();
        return response()->json(['message' => 'PIN berhasil diganti.']);
    }

    private function credentialFor(string $nik): PinCredential
    {
        $cred = PinCredential::where('nik_hash', NikHasher::hash($nik))->first();

        if ($cred === null) {
            // Constant-time: one bcrypt verify so an unregistered NIK costs the
            // same as a registered one — otherwise latency enumerates PIN holders.
            $this->equalizePinTiming();

            $this->rejectPinLogin();
        }

        return $cred;
    }

    private function equalizePinTiming(): void
    {
        static $dummyHash;
        $dummyHash ??= Hash::make('pin-timing-equalizer');
        Hash::check('x', $dummyHash);
    }

    private function assertOldPin(?PinCredential $cred, string $oldPin): void
    {
        if ($cred === null) {
            // Same timing-equalizer rationale as credentialFor(): a penerima
            // session with no PIN set yet must cost the same as a wrong PIN.
            $this->equalizePinTiming();
            $this->rejectPinLogin();
        } elseif (! $this->pinMatches($cred, $oldPin)) {
            $this->rejectPinLogin();
        }
    }

    private function acceptCredential(PinCredential $cred, string $pin): void
    {
        $this->clearExpiredLock($cred);
        if ($cred->isLocked()) {
            $this->rejectPinLogin();
        }
        if (! $this->pinMatches($cred, $pin)) {
            $this->recordFailedLogin($cred);
        }

        $this->resetFailures($cred);
    }

    private function validatedPin(Request $request): string
    {
        return $request->validate([
            'pin' => ['required', 'string', 'regex:/^\d{6}$/'],
        ])['pin'];
    }

    private function validatedLogin(Request $request): array
    {
        return $request->validate([
            'nik' => ['required', 'string'],
            'pin' => ['required', 'string'],
        ]);
    }

    private function verifiedLink(int $userId): ?object
    {
        return DB::table('recipient_links')
            ->where('user_id', $userId)
            ->whereNotNull('verified_at')
            ->first();
    }

    private function savePin(string $nikHash, string $pin): void
    {
        PinCredential::updateOrCreate(
            ['nik_hash' => $nikHash],
            ['pin' => $pin, 'failed_attempts' => 0, 'locked_until' => null],
        );
    }

    private function rejectUnlinked(): never
    {
        throw ValidationException::withMessages([
            'nik' => ['NIK belum tertaut. Lakukan penautan terlebih dahulu.'],
        ])->status(422);
    }

    private function rejectPinLogin(): never
    {
        throw ValidationException::withMessages([
            'nik' => ['NIK atau PIN salah.'],
        ])->status(422);
    }

    private function credentialForUser(int $userId): ?PinCredential
    {
        $link = $this->verifiedLink($userId);

        return $link ? PinCredential::where('nik_hash', $link->nik_hash)->first() : null;
    }

    private function isWeakPin(string $pin): bool
    {
        $blocklist = ['000000', '111111', '123456', '654321', '121212', '112233'];

        return in_array($pin, $blocklist, true) || (bool) preg_match('/^(\d)\1{5}$/', $pin);
    }

    private function rejectWeakPin(): never
    {
        throw ValidationException::withMessages([
            'new_pin' => ['PIN terlalu mudah ditebak. Pilih kombinasi lain.'],
        ])->status(422);
    }

    private function clearExpiredLock(PinCredential $cred): void
    {
        if ($cred->locked_until === null || $cred->locked_until->isFuture()) {
            return;
        }

        $cred->forceFill(['failed_attempts' => 0, 'locked_until' => null])->save();
    }

    private function pinMatches(PinCredential $cred, string $pin): bool
    {
        return Hash::check($pin, $cred->getAttributes()['pin']);
    }

    private function recordFailedLogin(PinCredential $cred): never
    {
        $cred->failed_attempts++;
        if ($cred->failed_attempts >= self::MAX_ATTEMPTS) {
            $cred->locked_until = now()->addMinutes(self::LOCK_MINUTES);
        }
        $cred->save();
        $this->rejectPinLogin();
    }

    private function resetFailures(PinCredential $cred): void
    {
        $cred->forceFill(['failed_attempts' => 0, 'locked_until' => null])->save();
    }

    private function tokenPayload(User $user): array
    {
        return [
            'token' => $user->createToken('penerima-pin', ['penerima'])->plainTextToken,
            'user' => ['id' => $user->id, 'role' => $user->role->value],
        ];
    }

    private function resolvePenerima(string $nikHash): User
    {
        return DB::transaction(fn () => $this->existingPenerima($nikHash) ?? $this->newPenerima($nikHash));
    }

    private function existingPenerima(string $nikHash): ?User
    {
        $link = DB::table('recipient_links')->where('nik_hash', $nikHash)->first();

        return $link?->user_id ? User::findOrFail($link->user_id) : null;
    }

    private function newPenerima(string $nikHash): User
    {
        $user = User::create([
            'nama' => 'Penerima',
            'role' => UserRole::penerima,
            'aktif' => true,
            'password' => null,
        ]);

        $this->upsertRecipientLink($nikHash, $user);

        return $user;
    }

    private function upsertRecipientLink(string $nikHash, User $user): void
    {
        DB::table('recipient_links')->updateOrInsert(
            ['nik_hash' => $nikHash],
            $this->recipientLinkPayload($user),
        );
    }

    private function recipientLinkPayload(User $user): array
    {
        return [
            'user_id' => $user->id,
            'sso_sub' => null,
            'linked_via' => 'manual',
            'verified_at' => now(),
            'updated_at' => now(),
            'created_at' => now(),
        ];
    }
}
