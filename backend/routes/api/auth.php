<?php

use App\Http\Controllers\Auth\AdminUserController;
use App\Http\Controllers\Auth\AdminReportController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\ProfileController;
use Illuminate\Support\Facades\Route;

// Identity/Auth - TEAM_MEMBER_A (AUTH-01)
Route::post('/auth/register', [AuthController::class, 'register'])
    ->middleware('turnstile');
Route::post('/auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:auth-login');
Route::post('/auth/logout', [AuthController::class, 'logout'])
    ->middleware('auth:sanctum');
Route::post('/activity/visit', [AdminReportController::class, 'visit'])->middleware('auth:sanctum');
Route::get('/admin/reports', [AdminReportController::class, 'show'])->middleware('auth:sanctum');

// Identity/Auth - TEAM_MEMBER_A (AUTH-09 email verification)
Route::post('/auth/email/verification-notification', [EmailVerificationController::class, 'resend'])
    ->middleware('turnstile');
Route::post('/auth/email/verify', [EmailVerificationController::class, 'verify'])
    ->name('verification.verify');

// Identity/Auth - TEAM_MEMBER_A (AUTH-09 password recovery)
Route::post('/auth/forgot-password', [PasswordResetController::class, 'forgot'])
    ->middleware('turnstile');
Route::post('/auth/reset-password/check', [PasswordResetController::class, 'check'])
    ->name('password.check');
Route::post('/auth/reset-password', [PasswordResetController::class, 'reset']);

// Identity/Auth - TEAM_MEMBER_A (AUTH-02 profile)
Route::middleware('auth:sanctum')->prefix('me')->group(function () {
    Route::get('/', [ProfileController::class, 'show']);
    Route::patch('/', [ProfileController::class, 'update']);
    Route::delete('/', [ProfileController::class, 'destroy'])->middleware('throttle:6,1');
    Route::put('/password', [ProfileController::class, 'changePassword'])->middleware('throttle:6,1');
});

// Identity/Auth - TEAM_MEMBER_A (AUTH-02 admin user management)
Route::middleware('auth:sanctum')->prefix('admin/users')->group(function () {
    Route::get('/', [AdminUserController::class, 'index']);
    Route::get('/{user}', [AdminUserController::class, 'show'])->whereUuid('user');
    Route::patch('/{user}/status', [AdminUserController::class, 'updateStatus'])->whereUuid('user');
    // Granting/revoking admin checks the actor's password, so cap guessing like PUT /me/password.
    Route::put('/{user}/role', [AdminUserController::class, 'updateRole'])->whereUuid('user')->middleware('throttle:6,1');
});
