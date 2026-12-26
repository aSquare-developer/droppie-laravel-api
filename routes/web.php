<?php

use App\Http\Controllers\Web\AccountController;
use App\Http\Controllers\Web\AddressController;
use App\Http\Controllers\Web\AdminController;
use App\Http\Controllers\Web\AdminSupportController;
use App\Http\Controllers\Web\AdminUserController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\EmailVerificationController;
use App\Http\Controllers\Web\GoogleAuthController;
use App\Http\Controllers\Web\LegalController;
use App\Http\Controllers\Web\PasswordResetController;
use App\Http\Controllers\Web\ProfileController;
use App\Http\Controllers\Web\RouteController;
use App\Http\Controllers\Web\RouteReportController;
use App\Http\Controllers\Web\RouteStatusController;
use App\Http\Controllers\Web\SupportController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route(auth()->check() ? 'dashboard' : 'login');
});

// Public for guests and signed-in users, verified or not; 404 in production until configured.
Route::get('/terms', [LegalController::class, 'terms'])->name('terms');
Route::get('/privacy', [LegalController::class, 'privacy'])->name('privacy');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login.store');

    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:register')
        ->name('register.store');

    // The names password.request and password.reset are what Laravel's reset email links to.
    Route::get('/forgot-password', [PasswordResetController::class, 'showRequestForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])
        ->middleware('throttle:password-reset')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:password-update')
        ->name('password.update');

    Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])
        ->middleware('throttle:10,1')
        ->name('oauth.google.redirect');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])
        ->middleware('throttle:30,1')
        ->name('oauth.google.callback');
});

// The link from the verification email. It does not need a session (it may be opened on another
// device): the signature proves it came from our email. The name is what Laravel's email links to.
Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:6,1'])
    ->whereNumber('id')
    ->name('verification.verify');

Route::middleware('auth')->group(function () {
    // Signed in but not verified yet: only this page, a new link and signing out.
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:verification-email')
        ->name('verification.send');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/account', AccountController::class)->name('account');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('/addresses/autocomplete', [AddressController::class, 'autocomplete'])
        ->middleware('throttle:address-autocomplete')
        ->name('web.addresses.autocomplete');
    Route::post('/addresses/validate', [AddressController::class, 'validateAddress'])
        ->middleware('throttle:address-validation')
        ->name('web.addresses.validate');

    Route::get('/routes/status', [RouteStatusController::class, 'index'])->name('web.routes.status');
    Route::post('/routes', [RouteController::class, 'store'])
        ->middleware('throttle:route-write')
        ->name('web.routes.store');
    Route::put('/routes/{route}', [RouteController::class, 'update'])
        ->middleware('throttle:route-write')
        ->name('web.routes.update');
    Route::delete('/routes/{route}', [RouteController::class, 'destroy'])->name('web.routes.destroy');

    Route::get('/reports', [RouteReportController::class, 'index'])->name('reports');
    Route::post('/reports/routes/pdf', [RouteReportController::class, 'download'])
        ->middleware('throttle:reports')
        ->name('web.reports.routes.pdf');
    Route::delete('/reports/{report}', [RouteReportController::class, 'destroy'])
        ->whereNumber('report')
        ->name('web.reports.destroy');
    Route::get('/reports/{report}/pdf', [RouteReportController::class, 'show'])
        ->middleware('throttle:reports')
        ->whereNumber('report')
        ->name('web.reports.pdf');

    // Support: a user reaches only their own threads; others answer 404 (SupportThreadPolicy).
    Route::get('/support', [SupportController::class, 'index'])->name('support');
    Route::post('/support', [SupportController::class, 'store'])
        ->middleware('throttle:support-thread')
        ->name('support.store');
    Route::get('/support/{thread}', [SupportController::class, 'show'])
        ->whereNumber('thread')
        ->can('view', 'thread')
        ->name('support.show');
    Route::post('/support/{thread}/messages', [SupportController::class, 'storeMessage'])
        ->whereNumber('thread')
        ->middleware('throttle:support-message')
        ->can('reply', 'thread')
        ->name('support.messages.store');
});

// Answers 404 to guests and non-admins alike, so the page does not reveal it exists.
Route::middleware('admin')->group(function () {
    Route::get('/admin', AdminController::class)->name('admin');
    Route::get('/admin/users', AdminUserController::class)->name('admin.users');
});

// Support messages for moderators and admins; 404 for everyone else, like the admin pages.
Route::middleware('staff')->prefix('admin/messages')->name('admin.messages')->group(function () {
    Route::get('/', [AdminSupportController::class, 'index']);
    Route::get('/{thread}', [AdminSupportController::class, 'show'])
        ->whereNumber('thread')
        ->can('staffView', 'thread')
        ->name('.show');
    Route::post('/{thread}/messages', [AdminSupportController::class, 'reply'])
        ->whereNumber('thread')
        ->can('staffReply', 'thread')
        ->name('.reply');
    Route::post('/{thread}/close', [AdminSupportController::class, 'close'])
        ->whereNumber('thread')
        ->can('close', 'thread')
        ->name('.close');
    Route::post('/{thread}/reopen', [AdminSupportController::class, 'reopen'])
        ->whereNumber('thread')
        ->can('reopen', 'thread')
        ->name('.reopen');
});
