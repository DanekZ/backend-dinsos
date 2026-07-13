<?php

use App\Enums\UserRole;
use App\Models\Individual;
use App\Models\PinCredential;
use App\Models\User;
use App\Support\Pii\NikHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

uses(RefreshDatabase::class);

function seedPinCredential(string $nik, string $pin, ?int $failed = 0, $lockedUntil = null): array
{
    $nikHash = NikHasher::hash($nik);

    $individual = Individual::factory()->create([
        'nik' => $nik,
        'nik_hash' => $nikHash,
    ]);

    PinCredential::create([
        'nik_hash' => $nikHash,
        'pin' => $pin,
        'failed_attempts' => $failed,
        'locked_until' => $lockedUntil,
    ]);

    return [$nikHash, $individual];
}

it('logs in with NIK + correct PIN and returns a penerima Sanctum token', function () {
    [$nikHash] = seedPinCredential('3274010101900001', '654321');

    $response = $this->postJson('/api/auth/pin/login', [
        'nik' => '3274010101900001',
        'pin' => '654321',
    ]);

    $response->assertOk()
        ->assertJsonStructure(['token', 'user' => ['id', 'role']]);

    expect($response->json('user.role'))->toBe('penerima');

    // failed_attempts reset on success
    expect(PinCredential::where('nik_hash', $nikHash)->first()->failed_attempts)->toBe(0);

    // a penerima user + recipient_link exist for this nik_hash
    $link = DB::table('recipient_links')->where('nik_hash', $nikHash)->first();
    expect($link)->not->toBeNull();
    $user = User::find($link->user_id);
    expect($user->role)->toBe(UserRole::penerima);

    // token carries only the 'penerima' ability
    $token = explode('|', $response->json('token'))[1] ?? $response->json('token');
    $accessToken = Laravel\Sanctum\PersonalAccessToken::findToken($token);
    expect($accessToken->abilities)->toBe(['penerima']);
});

it('reuses the existing penerima user on subsequent logins', function () {
    seedPinCredential('3274010101900001', '654321');

    $this->postJson('/api/auth/pin/login', ['nik' => '3274010101900001', 'pin' => '654321'])->assertOk();
    $this->postJson('/api/auth/pin/login', ['nik' => '3274010101900001', 'pin' => '654321'])->assertOk();

    expect(DB::table('recipient_links')->where('nik_hash', NikHasher::hash('3274010101900001'))->count())->toBe(1);
    expect(User::where('role', UserRole::penerima)->count())->toBe(1);
});

it('rejects a wrong PIN with a generic 422 and increments failed_attempts', function () {
    [$nikHash] = seedPinCredential('3274010101900001', '654321');

    $response = $this->postJson('/api/auth/pin/login', [
        'nik' => '3274010101900001',
        'pin' => '000000',
    ]);

    $response->assertStatus(422)->assertJson(['message' => 'NIK atau PIN salah.']);

    expect(PinCredential::where('nik_hash', $nikHash)->first()->failed_attempts)->toBe(1);
});

it('returns the same generic message when the NIK does not exist (no enumeration)', function () {
    $response = $this->postJson('/api/auth/pin/login', [
        'nik' => '9999999999999999',
        'pin' => '654321',
    ]);

    $response->assertStatus(422)->assertJson(['message' => 'NIK atau PIN salah.']);
});

it('locks the account after 5 failed attempts and rejects even a correct PIN while locked', function () {
    [$nikHash] = seedPinCredential('3274010101900001', '654321');

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/auth/pin/login', ['nik' => '3274010101900001', 'pin' => '000000'])
            ->assertStatus(422);
    }

    $cred = PinCredential::where('nik_hash', $nikHash)->first();
    expect($cred->failed_attempts)->toBeGreaterThanOrEqual(5);
    expect($cred->locked_until)->not->toBeNull();
    expect($cred->locked_until->isFuture())->toBeTrue();

    // Clear the per-NIK rate limit so the 6th request isn't throttled (we're testing lock logic, not throttle).
    // The throttle middleware stores the key as md5($limiterName . $limitKey).
    RateLimiter::clear(md5('pin-login'.'nik:'.NikHasher::hash('3274010101900001')));

    // correct PIN while locked -> generic 422 (no NIK enumeration via distinct locked response)
    $this->postJson('/api/auth/pin/login', ['nik' => '3274010101900001', 'pin' => '654321'])
        ->assertStatus(422)
        ->assertJson(['message' => 'NIK atau PIN salah.']);
});

it('validates that nik and pin are required', function () {
    $this->postJson('/api/auth/pin/login', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['nik', 'pin']);
});
