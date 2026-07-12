<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Individual;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Pii\NikHasher;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RecipientLinkController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 900; // 15-minute lockout window

    private const GENERIC_MISMATCH = 'Data yang Anda masukkan tidak cocok dengan data bansos. Periksa kembali NIK, nama, dan tanggal lahir Anda.';

    public function bind(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $this->canBind($user)) {
            return $this->forbiddenResponse();
        }

        $context = $this->bindContext($request, $user);

        if ($context instanceof JsonResponse) {
            return $context;
        }

        return $this->bindWithContext($user, ...$context);
    }

    private function bindWithContext(User $user, string $throttleKey, string $subject, string $nikHash, array $validated): JsonResponse
    {
        if ($this->alreadyLinked($user, $subject)) {
            return $this->alreadyLinkedResponse($subject);
        }
        if (! $this->matchesIndividual($nikHash, $validated)) {
            return $this->mismatchResponse($throttleKey, $subject, $nikHash);
        }
        if ($this->claimedByOther($nikHash)) {
            return $this->alreadyClaimedResponse($subject, $nikHash);
        }

        return $this->insertLink($user, $subject, $nikHash)
            ? $this->successResponse($throttleKey, $subject, $nikHash, $validated['privacy_notice_version'])
            : $this->alreadyClaimedResponse($subject, $nikHash);
    }

    private function bindContext(Request $request, User $user): array|JsonResponse
    {
        $throttleKey = $this->throttleKey($request, $user);
        if ($this->throttled($throttleKey)) {
            return $this->throttledResponse();
        }

        $validated = $this->validatedBind($request);

        return [
            $throttleKey,
            $this->subjectKey($user),
            NikHasher::hash($validated['nik']),
            $validated,
        ];
    }

    private function canBind(?User $user): bool
    {
        return $user !== null && $user->tokenCan('penerima');
    }

    private function forbiddenResponse(): JsonResponse
    {
        return response()->json([
            'message' => 'Anda tidak memiliki akses untuk menautkan data bansos.',
        ], 403);
    }

    private function throttled(string $key): bool
    {
        return RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS);
    }

    private function throttledResponse(): JsonResponse
    {
        return response()->json([
            'message' => 'Terlalu banyak percobaan. Coba lagi nanti.',
        ], 429);
    }

    private function validatedBind(Request $request): array
    {
        return $request->validate([
            'nik' => ['required', 'string', 'regex:/^[0-9]{16}$/'],
            'nama' => ['required', 'string', 'max:255'],
            'tgl_lahir' => ['required', 'date'],
            'privacy_notice_version' => ['required', 'string', Rule::in([config('dinsos.privacy_notice.version')])],
        ]);
    }

    private function alreadyLinked(User $user, string $subject): bool
    {
        // Key on user_id (set by every writer) OR sso_sub: a NIK+PIN penerima's
        // onboarding row has sso_sub = NULL, so an sso_sub-only guard would be
        // blind to it and let them bind a second person's record.
        return DB::table('recipient_links')
            ->where(function ($q) use ($user, $subject) {
                $q->where('user_id', $user->getKey())->orWhere('sso_sub', $subject);
            })
            ->exists();
    }

    private function alreadyLinkedResponse(string $subject): JsonResponse
    {
        $this->audit('already_linked', $subject);

        return response()->json([
            'message' => 'Akun Anda sudah ditautkan dengan data bansos.',
        ], 409);
    }

    private function matchesIndividual(string $nikHash, array $input): bool
    {
        $individual = Individual::query()->where('nik_hash', $nikHash)->first();

        return $individual !== null
            && $this->namesMatch($individual->nama, $input['nama'])
            && $this->datesMatch($individual->tgl_lahir, $input['tgl_lahir']);
    }

    private function mismatchResponse(string $key, string $subject, string $nikHash): JsonResponse
    {
        RateLimiter::hit($key, self::DECAY_SECONDS);
        $this->audit('mismatch', $subject, $nikHash);

        return response()->json(['message' => self::GENERIC_MISMATCH], 422);
    }

    private function claimedByOther(string $nikHash): bool
    {
        return DB::table('recipient_links')->where('nik_hash', $nikHash)->exists();
    }

    private function alreadyClaimedResponse(string $subject, string $nikHash): JsonResponse
    {
        $this->audit('already_claimed', $subject, $nikHash);

        return response()->json([
            'message' => 'Data bansos ini sudah ditautkan dengan akun lain.',
        ], 409);
    }

    private function insertLink(User $user, string $subject, string $nikHash): bool
    {
        try {
            DB::table('recipient_links')->insert($this->linkPayload($user, $subject, $nikHash));
        } catch (QueryException) {
            return false;
        }

        return true;
    }

    private function linkPayload(User $user, string $subject, string $nikHash): array
    {
        return [
            'user_id' => $user->getKey(),
            'sso_sub' => $subject,
            'nik_hash' => $nikHash,
            'linked_via' => 'manual',
            'verified_at' => Carbon::now(),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ];
    }

    private function successResponse(
        string $key,
        string $subject,
        string $nikHash,
        string $noticeVersion
    ): JsonResponse {
        RateLimiter::clear($key);
        $this->audit('success', $subject, $nikHash, $noticeVersion);

        return response()->json([
            'message' => 'Akun berhasil ditautkan dengan data bansos Anda.',
        ]);
    }

    private function audit(
        string $result,
        string $subject,
        ?string $nikHash = null,
        ?string $noticeVersion = null
    ): void {
        $after = ['result' => $result, 'sso_sub' => $subject, 'nik_hash' => $nikHash];

        if ($noticeVersion !== null) {
            $after['privacy_notice_version'] = $noticeVersion;
        }

        AuditLogger::record('recipient.bind', 'recipient_links', null, [], $after);
    }

    /**
     * Stable subject for recipient_links. Prefer SSO sub; fall back to a
     * deterministic local key for NIK+PIN-provisioned penerima who have no sub.
     */
    private function subjectKey(User $user): string
    {
        return $user->sso_sub ?: 'local:'.$user->getKey();
    }

    private function throttleKey(Request $request, User $user): string
    {
        return 'recipient-bind:'.$user->getKey().':'.$request->ip();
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
            $inputDate = Carbon::parse($input)->toDateString();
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
