<?php

use App\Http\Controllers\Api\AddressController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EmailVerificationController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\RouteController;
use App\Http\Controllers\Api\RouteReportController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:password-reset');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:password-update');

// Allowed before the email is verified: who am I (user.email_verified_at), a new link, signing out.
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:verification-email');
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/logout-all', [AuthController::class, 'logoutAll']);
});

// Everything else answers 403 "Your email address is not verified." until the user opens the link.
Route::middleware(['auth:sanctum', 'verified'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::patch('/profile', [ProfileController::class, 'update']);
    Route::get('/addresses/autocomplete', [AddressController::class, 'autocomplete'])
        ->middleware('throttle:address-autocomplete');
    Route::post('/addresses/validate', [AddressController::class, 'validateAddress'])
        ->middleware('throttle:address-validation');
    Route::apiResource('routes', RouteController::class)
        ->middlewareFor(['store', 'update'], 'throttle:route-write');
    Route::post('/reports/routes/pdf', [RouteReportController::class, 'download'])
        ->middleware('throttle:reports');
});
