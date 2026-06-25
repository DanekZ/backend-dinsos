<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\PinController;
use App\Http\Controllers\Auth\RecipientLinkController;
use App\Http\Controllers\Auth\SsoController;
use App\Http\Controllers\CekStatusController;
use App\Http\Controllers\Public\PublicController;
use App\Http\Controllers\Staff\AuditController;
use App\Http\Controllers\Staff\BansosDisbursementController;
use App\Http\Controllers\Staff\BansosProgramController;
use App\Http\Controllers\Staff\HouseholdController;
use App\Http\Controllers\Staff\ImportController;
use App\Http\Controllers\Staff\UserController;
use App\Http\Controllers\Staff\DashboardController;
use App\Http\Controllers\Staff\WilayahController;
use Illuminate\Support\Facades\Route;

Route::prefix('public')->middleware('throttle:60,1')->group(function () {
    Route::get('/dashboard', [PublicController::class, 'dashboard']);
    Route::get('/penerima', [PublicController::class, 'penerima']);
});

Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
    Route::get('/me', [AuthController::class, 'me'])->middleware('auth:sanctum');

    // SSO Authorization Code + PKCE flow — no auth required (starts the login).
    Route::get('/sso/redirect', [SsoController::class, 'redirect'])->name('auth.sso.redirect')->middleware('throttle:30,1');
    Route::get('/sso/callback', [SsoController::class, 'callback'])->name('auth.sso.callback')->middleware('throttle:30,1');

    // SSO logout — revokes current Sanctum token, returns SSO end_session URL.
    Route::post('/sso/logout', [SsoController::class, 'logout'])->middleware('auth:sanctum');

    // SSO back-channel logout — public, called by SSO server directly.
    Route::post('/sso/backchannel', [SsoController::class, 'backchannel'])->middleware('throttle:60,1');

    // NIK + PIN fallback auth.
    Route::post('/pin/login', [PinController::class, 'login'])->middleware('throttle:pin-login');
    Route::post('/pin/set', [PinController::class, 'setPin'])->middleware(['auth:sanctum', 'ability:penerima', 'role:penerima']);

    // Penerima: one-time NIK+nama+tgl_lahir binding to bansos record.
    Route::post('/recipient/bind', [RecipientLinkController::class, 'bind'])
        ->middleware(['auth:sanctum', 'ability:penerima', 'role:penerima', 'throttle:20,1'])
        ->name('auth.recipient.bind');
});

Route::middleware(['auth:sanctum', 'ability:penerima', 'role:penerima'])
    ->prefix('penerima')
    ->group(function () {
        Route::get('cek-status', [CekStatusController::class, 'index']);
    });

Route::prefix('staff')->middleware(['auth:sanctum', 'ability:staff'])->group(function (): void {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('staff.dashboard');

    // Wilayah reference read endpoints (any authenticated role — no role restriction).
    Route::get('/kecamatan', [WilayahController::class, 'index']);
    Route::get('/kelurahan', [WilayahController::class, 'kelurahan']);

    // Read route: any authenticated staff (no role restriction).
    Route::get('/_probe/read', fn () => response()->json(['ok' => true, 'scope' => 'read']));

    // Data-write route: admin + operator (data CRUD + import).
    Route::post('/_probe/data', fn () => response()->json(['ok' => true, 'scope' => 'data']))
        ->middleware('role:admin,operator');

    // Admin-only route: user management tier.
    Route::post('/_probe/admin', fn () => response()->json(['ok' => true, 'scope' => 'admin']))
        ->middleware('role:admin');

    // Users CRUD — admin only.
    Route::middleware('role:admin')->group(function () {
        Route::get('users', [UserController::class, 'index']);
        Route::post('users', [UserController::class, 'store']);
        Route::get('users/{user}', [UserController::class, 'show']);
        Route::put('users/{user}', [UserController::class, 'update']);
        Route::delete('users/{user}', [UserController::class, 'destroy']);
    });

    // Households CRUD — read: any authenticated role; write: admin + operator.
    Route::get('households', [HouseholdController::class, 'index'])->name('staff.households.index');
    Route::get('households/{household}', [HouseholdController::class, 'show'])->name('staff.households.show');

    Route::middleware('role:admin,operator')->group(function () {
        Route::post('households', [HouseholdController::class, 'store'])->name('staff.households.store');
        Route::put('households/{household}', [HouseholdController::class, 'update'])->name('staff.households.update');
        Route::delete('households/{household}', [HouseholdController::class, 'destroy'])->name('staff.households.destroy');
    });

    // Individuals CRUD — read: any authenticated role; write: admin + operator.
    Route::get('individuals', [\App\Http\Controllers\Staff\IndividualController::class, 'index']);
    Route::get('individuals/{individual}', [\App\Http\Controllers\Staff\IndividualController::class, 'show']);

    Route::middleware('role:admin,operator')->group(function () {
        Route::post('individuals', [\App\Http\Controllers\Staff\IndividualController::class, 'store']);
        Route::put('individuals/{individual}', [\App\Http\Controllers\Staff\IndividualController::class, 'update']);
        Route::delete('individuals/{individual}', [\App\Http\Controllers\Staff\IndividualController::class, 'destroy']);
    });

    // Bansos Programs CRUD — read: any authenticated role; write: admin + operator.
    Route::get('bansos-programs', [BansosProgramController::class, 'index']);
    Route::get('bansos-programs/{bansosProgram}', [BansosProgramController::class, 'show']);

    Route::middleware('role:admin,operator')->group(function () {
        Route::post('bansos-programs', [BansosProgramController::class, 'store']);
        Route::put('bansos-programs/{bansosProgram}', [BansosProgramController::class, 'update']);
        Route::delete('bansos-programs/{bansosProgram}', [BansosProgramController::class, 'destroy']);
    });

    // Bansos Disbursements CRUD — read: any authenticated role; write: admin + operator.
    Route::get('disbursements', [BansosDisbursementController::class, 'index']);
    Route::get('disbursements/{disbursement}', [BansosDisbursementController::class, 'show']);

    Route::middleware('role:admin,operator')->group(function () {
        Route::post('disbursements', [BansosDisbursementController::class, 'store']);
        Route::put('disbursements/{disbursement}', [BansosDisbursementController::class, 'update']);
        Route::delete('disbursements/{disbursement}', [BansosDisbursementController::class, 'destroy']);
    });

    // Imports — read: any authenticated role; write: admin + operator.
    Route::get('imports', [ImportController::class, 'index']);
    Route::get('imports/{batch}', [ImportController::class, 'show']);

    Route::middleware('role:admin,operator')->group(function () {
        Route::post('imports', [ImportController::class, 'store']);
        Route::post('imports/{batch}/stage', [ImportController::class, 'stage']);
        Route::post('imports/{batch}/commit', [ImportController::class, 'commit']);
    });

    // Audit log viewer — admin only.
    Route::get('audit', [AuditController::class, 'index'])
        ->middleware('role:admin');
});
