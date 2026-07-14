<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $this->credentials($request);
        $user = User::where('email', $credentials['email'])->first();

        if (! $this->validPassword($user, $credentials['password'])) {
            $this->rejectLogin();
        }
        if (! $user->aktif) {
            return $this->inactiveResponse();
        }

        // Token ability follows the LOCAL role — never the login method. A
        // penerima who happens to hold a password must not receive staff scope.
        $ability = $user->role->isStaff() ? 'staff' : 'penerima';
        $token = $user->createToken('staff-api', [$ability])->plainTextToken;
        $this->auditLogin($user);

        return response()->json(['token' => $token, 'user' => $this->userPayload($user)]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Berhasil keluar.',
        ]);
    }

    public function refresh(Request $request): JsonResponse
    {
        $user = $request->user();
        $current = $user->currentAccessToken();
        $token = $user->createToken($current->name, $this->tokenAbilities($current))->plainTextToken;
        $current->delete();

        return response()->json(['token' => $token, 'user' => $this->userPayload($user)]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->userPayload($request->user())]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $this->passwordRules($request);

        if (! Hash::check($data['current_password'], (string) $user->password)) {
            $this->rejectCurrentPassword();
        }

        $user->password = $data['new_password'];
        $user->save();
        $this->revokeOtherTokens($user, $user->currentAccessToken()->id);
        AuditLogger::record('auth.password.change', User::class, $user->id, [], ['role' => $user->role->value]);

        return response()->json(['message' => 'Kata sandi berhasil diperbarui.']);
    }

    /**
     * @return array<int, string>
     */
    private function tokenAbilities(\Laravel\Sanctum\PersonalAccessToken $token): array
    {
        // A real PAT always carries a concrete, non-empty ability list; return
        // it verbatim. No `?: ['*']` fallback — that would silently widen an
        // empty-ability token to full scope on refresh (privilege escalation).
        return $token->abilities;
    }

    private function credentials(Request $request): array
    {
        return $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], $this->credentialMessages());
    }

    private function credentialMessages(): array
    {
        return [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Kata sandi wajib diisi.',
        ];
    }

    private function validPassword(?User $user, string $password): bool
    {
        return $user?->password !== null && Hash::check($password, $user->password);
    }

    private function rejectLogin(): never
    {
        throw ValidationException::withMessages([
            'email' => ['Email atau kata sandi salah.'],
        ])->status(422);
    }

    private function inactiveResponse(): JsonResponse
    {
        return response()->json([
            'message' => 'Akun Anda tidak aktif.',
            'errors' => ['email' => ['Akun Anda tidak aktif.']],
        ], 403);
    }

    private function auditLogin(User $user): void
    {
        AuditLogger::record('auth.login', User::class, $user->id, [], [
            'role' => $user->role->value,
            'is_break_glass' => $user->is_break_glass,
        ]);
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'nama' => $user->nama,
            'email' => $user->email,
            'role' => $user->role->value,
            'is_break_glass' => $user->is_break_glass,
            'kelurahan_scope_id' => $user->kelurahan_scope_id,
        ];
    }

    private function passwordRules(Request $request): array
    {
        return $request->validate([
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'confirmed', 'different:current_password', Password::min(8)->letters()->numbers()],
        ]);
    }

    private function rejectCurrentPassword(): never
    {
        throw ValidationException::withMessages([
            'current_password' => ['Kata sandi saat ini salah.'],
        ])->status(422);
    }

    private function revokeOtherTokens(User $user, int $keepId): void
    {
        $user->tokens()->where('id', '!=', $keepId)->delete();
    }
}
