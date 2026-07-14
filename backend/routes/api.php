<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\PinController;
use App\Http\Controllers\Auth\RecipientLinkController;
use App\Http\Controllers\Auth\SsoController;
use App\Http\Controllers\CekStatusController;
use App\Http\Controllers\DataRightRequestController;
use App\Http\Controllers\Public\PublicController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\Staff\AuditController;
use App\Http\Controllers\Staff\BansosDisbursementController;
use App\Http\Controllers\Staff\BansosProgramController;
use App\Http\Controllers\Staff\DashboardController;
use App\Http\Controllers\Staff\HouseholdController;
use App\Http\Controllers\Staff\ImportController;
use App\Http\Controllers\Staff\IndividualController;
use App\Http\Controllers\Staff\PenerimaPinController;
use App\Http\Controllers\Staff\UserController;
use App\Http\Controllers\Staff\WilayahController;
use Illuminate\Support\Facades\Route;

Route::prefix('public')->middleware('throttle:60,1')->group(function () {
    Route::get('/dashboard', [PublicController::class, 'dashboard']);
    Route::get('/privacy-notice', [PublicController::class, 'privacyNotice']);
    Route::get('/desil', [PublicController::class, 'desil']);
    Route::get('/difabel', [PublicController::class, 'difabel']);
    Route::get('/reports/aggregate.pdf', [ReportController::class, 'publicAggregate']);
    Route::get('/penerima', [PublicController::class, 'penerima'])->middleware(['no-store', 'captcha']);
});

Route::prefix('auth')->middleware('no-store')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
    Route::post('/refresh', [AuthController::class, 'refresh'])->middleware(['auth:sanctum', 'throttle:30,1']);
    Route::post('/password', [AuthController::class, 'changePassword'])->middleware(['auth:sanctum', 'ability:staff', 'throttle:10,1']);
    Route::get('/me', [AuthController::class, 'me'])->middleware('auth:sanctum');
    Route::get('/sso/redirect', [SsoController::class, 'redirect'])->name('auth.sso.redirect')->middleware('throttle:30,1');
    Route::get('/sso/callback', [SsoController::class, 'callback'])->name('auth.sso.callback')->middleware('throttle:30,1');
    Route::post('/sso/logout', [SsoController::class, 'logout'])->middleware('auth:sanctum');
    Route::post('/sso/backchannel', [SsoController::class, 'backchannel'])->middleware('throttle:60,1');
    Route::post('/pin/login', [PinController::class, 'login'])->middleware('throttle:pin-login');
    Route::post('/pin/set', [PinController::class, 'setPin'])->middleware(['auth:sanctum', 'ability:penerima', 'role:penerima', 'pin.must-change']);
    Route::post('/pin/change', [PinController::class, 'change'])
        ->middleware(['auth:sanctum', 'ability:penerima', 'role:penerima', 'throttle:pin-login']);
    Route::post('/recipient/bind', [RecipientLinkController::class, 'bind'])
        ->middleware(['auth:sanctum', 'ability:penerima', 'role:penerima', 'captcha', 'throttle:20,1'])
        ->name('auth.recipient.bind');
});

Route::middleware(['no-store', 'auth:sanctum', 'ability:penerima', 'role:penerima', 'pin.must-change'])
    ->prefix('penerima')
    ->group(function () {
        Route::get('cek-status', [CekStatusController::class, 'index'])->middleware('throttle:30,1');
        Route::get('data-right-requests', [DataRightRequestController::class, 'index']);
        Route::post('data-right-requests', [DataRightRequestController::class, 'store']);
    });

$staffBaseRoutes = function (): void {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('staff.dashboard');
    Route::get('data-right-requests', [DataRightRequestController::class, 'staffIndex']);
    Route::get('reports/aggregate.pdf', [ReportController::class, 'staffAggregate']);
    Route::get('/kecamatan', [WilayahController::class, 'index']);
    Route::get('/kelurahan', [WilayahController::class, 'kelurahan']);
};

$staffUserRoutes = function (): void {
    Route::middleware('role:admin')->group(function () {
        Route::get('users', [UserController::class, 'index']);
        Route::post('users', [UserController::class, 'store']);
        Route::get('users/{user}', [UserController::class, 'show']);
        Route::put('users/{user}', [UserController::class, 'update']);
        Route::delete('users/{user}', [UserController::class, 'destroy']);
    });
};

$staffHouseholdRoutes = function (): void {
    Route::get('households', [HouseholdController::class, 'index'])->name('staff.households.index');
    Route::get('households/{household}', [HouseholdController::class, 'show'])->name('staff.households.show');
    Route::middleware('role:admin,operator')->group(function () {
        Route::post('households', [HouseholdController::class, 'store'])->name('staff.households.store');
        Route::put('households/{household}', [HouseholdController::class, 'update'])->name('staff.households.update');
        Route::delete('households/{household}', [HouseholdController::class, 'destroy'])->name('staff.households.destroy');
    });
};

$staffIndividualRoutes = function (): void {
    Route::get('individuals', [IndividualController::class, 'index']);
    Route::get('individuals/{individual}', [IndividualController::class, 'show']);
    Route::middleware('role:admin,operator')->group(function () {
        Route::post('individuals', [IndividualController::class, 'store']);
        Route::put('individuals/{individual}', [IndividualController::class, 'update']);
        Route::delete('individuals/{individual}', [IndividualController::class, 'destroy']);
    });
};

$staffProgramRoutes = function (): void {
    Route::get('bansos-programs', [BansosProgramController::class, 'index']);
    Route::get('bansos-programs/{bansosProgram}', [BansosProgramController::class, 'show']);
    Route::middleware('role:admin,operator')->group(function () {
        Route::post('bansos-programs', [BansosProgramController::class, 'store']);
        Route::put('bansos-programs/{bansosProgram}', [BansosProgramController::class, 'update']);
        Route::delete('bansos-programs/{bansosProgram}', [BansosProgramController::class, 'destroy']);
    });
};

$staffDisbursementRoutes = function (): void {
    Route::get('disbursements', [BansosDisbursementController::class, 'index']);
    Route::get('disbursements/{disbursement}', [BansosDisbursementController::class, 'show']);
    Route::middleware('role:admin,operator')->group(function () {
        Route::post('disbursements', [BansosDisbursementController::class, 'store']);
        Route::put('disbursements/{disbursement}', [BansosDisbursementController::class, 'update']);
        Route::delete('disbursements/{disbursement}', [BansosDisbursementController::class, 'destroy']);
    });
};

$staffImportRoutes = function (): void {
    Route::get('imports', [ImportController::class, 'index']);
    Route::get('imports/{batch}', [ImportController::class, 'show']);
    Route::middleware('role:admin,operator')->group(function () {
        Route::post('imports', [ImportController::class, 'store']);
        Route::post('imports/{batch}/stage', [ImportController::class, 'stage']);
        Route::post('imports/{batch}/commit', [ImportController::class, 'commit']);
        Route::post('imports/{batch}/resolve-conflicts', [ImportController::class, 'resolveConflicts']);
        Route::put('data-right-requests/{dataRightRequest}', [DataRightRequestController::class, 'update']);
    });
};

$staffAuditRoutes = function (): void {
    Route::get('audit', [AuditController::class, 'index'])
        ->middleware('role:admin');
};

$staffPenerimaPinRoutes = function (): void {
    Route::middleware(['role:admin,operator'])->group(function () {
        Route::post('penerima/reset-pin', [PenerimaPinController::class, 'reset'])
            ->middleware('throttle:30,1');
    });
};

Route::prefix('staff')->middleware(['no-store', 'auth:sanctum', 'ability:staff', 'role:admin,operator,viewer'])->group(function () use ($staffAuditRoutes, $staffBaseRoutes, $staffDisbursementRoutes, $staffHouseholdRoutes, $staffImportRoutes, $staffIndividualRoutes, $staffPenerimaPinRoutes, $staffProgramRoutes, $staffUserRoutes): void {
    $staffBaseRoutes();
    $staffPenerimaPinRoutes();
    $staffUserRoutes();
    $staffHouseholdRoutes();
    $staffIndividualRoutes();
    $staffProgramRoutes();
    $staffDisbursementRoutes();
    $staffImportRoutes();
    $staffAuditRoutes();
});
