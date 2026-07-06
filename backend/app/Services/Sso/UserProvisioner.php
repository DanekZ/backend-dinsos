<?php

namespace App\Services\Sso;

use App\Enums\UserRole;
use App\Models\User;

class UserProvisioner
{
    /**
     * Upsert a local User from validated SSO id_token / userinfo claims.
     *
     * AUTHORIZATION is owned locally: the SSO is identity-only. We read
     * sub/email/name from claims and NEVER trust the SSO for a role.
     * - New subjects are created with the configured default role (penerima).
     * - Existing subjects have nama/email refreshed but the role is left
     *   untouched, so staff promotions made by a DinSos admin survive logins.
     *
     * @param  array<string, mixed>  $claims  Validated claims (sub required).
     */
    public function fromClaims(array $claims): User
    {
        $sub = $this->subFromClaims($claims);

        $email = $this->normalizeEmail($claims['email'] ?? null);
        $nama = $this->resolveNama($claims, $email, $sub);
        $user = $this->findOrCreateUser($sub);

        $user->email = $email;
        $user->nama = $nama;
        $user->save();

        return $user;
    }

    /** @param array<string, mixed> $claims */
    private function subFromClaims(array $claims): string
    {
        $sub = $claims['sub'] ?? null;

        if (! is_string($sub) || $sub === '') {
            throw new \InvalidArgumentException('SSO claims must include a non-empty sub.');
        }

        return $sub;
    }

    private function findOrCreateUser(string $sub): User
    {
        $user = User::where('sso_sub', $sub)->first();

        return $user ?? $this->newUser($sub);
    }

    private function newUser(string $sub): User
    {
        $user = new User;
        $user->sso_sub = $sub;
        $user->role = UserRole::from((string) config('sso.default_new_user_role', 'penerima'));
        $user->aktif = true;
        $user->password = null;

        return $user;
    }

    private function normalizeEmail(mixed $email): ?string
    {
        if (! is_string($email)) {
            return null;
        }

        $email = trim($email);

        return $email === '' ? null : $email;
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function resolveNama(array $claims, ?string $email, string $sub): string
    {
        foreach (['name', 'given_name'] as $key) {
            $value = $claims[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        if ($email !== null && str_contains($email, '@')) {
            return strstr($email, '@', true);
        }

        return $sub;
    }
}
