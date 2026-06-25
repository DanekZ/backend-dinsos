<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Individual;
use App\Support\Audit\AuditLogger;
use App\Support\Pii\NikHasher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class RecipientLinkController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 900; // 15-minute lockout window

    private const GENERIC_MISMATCH = 'Data yang Anda masukkan tidak cocok dengan data bansos. Periksa kembali NIK, nama, dan tanggal lahir Anda.';

    public function bind(Request $request): JsonResponse
    {
        $user = $request->user();

        // Ability gate: only penerima tokens may bind.
        if ($user === null || ! $user->tokenCan('penerima')) {
            return response()->json([
                'message' => 'Anda tidak memiliki akses untuk menautkan data bansos.',
            ], 403);
        }

        $throttleKey = $this->throttleKey($request, $user);

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            return response()->json([
                'message' => 'Terlalu banyak percobaan. Coba lagi nanti.',
            ], 429);
        }

        $validated = $request->validate([
            'nik'       => ['required', 'string', 'regex:/^[0-9]{16}$/'],
            'nama'      => ['required', 'string', 'max:255'],
            'tgl_lahir' => ['required', 'date'],
        ]);

        $subject = $this->subjectKey($user);

        // This account is already linked → 409 (idempotency guard).
        $alreadyLinked = DB::table('recipient_links')
            ->where('sso_sub', $subject)
            ->exists();

        if ($alreadyLinked) {
            AuditLogger::record(
                'recipient.bind',
                'recipient_links',
                null,
                [],
                ['result' => 'already_linked', 'sso_sub' => $subject],
            );

            return response()->json([
                'message' => 'Akun Anda sudah ditautkan dengan data bansos.',
            ], 409);
        }

        $nikHash = NikHasher::hash($validated['nik']);

        $individual = Individual::query()->where('nik_hash', $nikHash)->first();

        $matches = $individual !== null
            && $this->namesMatch($individual->nama, $validated['nama'])
            && $this->datesMatch($individual->tgl_lahir, $validated['tgl_lahir']);

        if (! $matches) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

            AuditLogger::record(
                'recipient.bind',
                'recipient_links',
                null,
                [],
                ['result' => 'mismatch', 'sso_sub' => $subject, 'nik_hash' => $nikHash],
            );

            return response()->json([
                'message' => self::GENERIC_MISMATCH,
            ], 422);
        }

        // The bansos record is already claimed by another account → 409.
        $claimedByOther = DB::table('recipient_links')
            ->where('nik_hash', $nikHash)
            ->exists();

        if ($claimedByOther) {
            AuditLogger::record(
                'recipient.bind',
                'recipient_links',
                null,
                [],
                ['result' => 'already_claimed', 'sso_sub' => $subject, 'nik_hash' => $nikHash],
            );

            return response()->json([
                'message' => 'Data bansos ini sudah ditautkan dengan akun lain.',
            ], 409);
        }

        try {
            DB::table('recipient_links')->insert([
                'user_id'     => $user->getKey(),
                'sso_sub'     => $subject,
                'nik_hash'    => $nikHash,
                'linked_via'  => 'manual',
                'verified_at' => Carbon::now(),
                'created_at'  => Carbon::now(),
                'updated_at'  => Carbon::now(),
            ]);
        } catch (\Illuminate\Database\QueryException) {
            // Race condition: nik_hash unique constraint fired between the check and insert.
            AuditLogger::record(
                'recipient.bind',
                'recipient_links',
                null,
                [],
                ['result' => 'already_claimed', 'sso_sub' => $subject, 'nik_hash' => $nikHash],
            );

            return response()->json([
                'message' => 'Data bansos ini sudah ditautkan dengan akun lain.',
            ], 409);
        }

        // Clear the throttle on successful bind.
        RateLimiter::clear($throttleKey);

        AuditLogger::record(
            'recipient.bind',
            'recipient_links',
            null,
            [],
            ['result' => 'success', 'sso_sub' => $subject, 'nik_hash' => $nikHash],
        );

        return response()->json([
            'message' => 'Akun berhasil ditautkan dengan data bansos Anda.',
        ]);
    }

    /**
     * Stable subject for recipient_links. Prefer SSO sub; fall back to a
     * deterministic local key for NIK+PIN-provisioned penerima who have no sub.
     */
    private function subjectKey(\App\Models\User $user): string
    {
        return $user->sso_sub ?: 'local:' . $user->getKey();
    }

    private function throttleKey(Request $request, \App\Models\User $user): string
    {
        return 'recipient-bind:' . $user->getKey() . ':' . $request->ip();
    }

    private function namesMatch(?string $stored, string $input): bool
    {
        $a = $this->normalize($stored);
        $b = $this->normalize($input);

        return $a !== '' && $a === $b;
    }

    private function datesMatch(mixed $stored, string $input): bool
    {
        try {
            $storedDate = Carbon::parse((string) $stored)->toDateString();
            $inputDate  = Carbon::parse($input)->toDateString();
        } catch (\Throwable) {
            return false;
        }

        return $storedDate === $inputDate;
    }

    private function normalize(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        // Lowercase, collapse internal whitespace, trim.
        return (string) preg_replace('/\s+/', ' ', Str::lower(trim($value)));
    }
}
