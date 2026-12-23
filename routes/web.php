<?php

use App\Http\Controllers\Admin\BookingController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EligibilityImportController;
use App\Http\Controllers\Admin\EligibleAgencyController;
use App\Http\Controllers\Admin\EventAdminController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BannerController;
use App\Http\Controllers\BookingCompletionController;
use App\Http\Controllers\CheckIn\AssistedController;
use App\Http\Controllers\CheckIn\ScannerController;
use App\Http\Controllers\FreeRegistrationController;
use App\Http\Controllers\LookupController;
use App\Http\Controllers\RegistrationController;
use App\Http\Middleware\NoStore;
use App\Support\AgencyCode;
use Illuminate\Support\Facades\Route;

// Public: one URL serves every ticket phase.
Route::get('/', [RegistrationController::class, 'show'])->name('home');
Route::post('/register', [RegistrationController::class, 'store'])->middleware('throttle:register')->name('registration.store');
Route::post('/register/free', [FreeRegistrationController::class, 'store'])->middleware('throttle:register')->name('registration.free');
Route::post('/lookup', LookupController::class)->middleware('throttle:lookup')->name('lookup');
Route::get('/registered', [RegistrationController::class, 'done'])->name('registration.done');
Route::get('/banner', BannerController::class)->name('banner');

Route::prefix('lengkapi-data')->name('booking-completion.')->middleware(NoStore::class)->group(function () {
    Route::get('/', [BookingCompletionController::class, 'show'])->name('show');
    Route::post('/cek', [BookingCompletionController::class, 'check'])->middleware('throttle:completion-check')->name('check');
    Route::post('/', [BookingCompletionController::class, 'store'])->middleware('throttle:completion-save')->name('store');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'role:main_admin', NoStore::class])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/export', [ReportController::class, 'export'])->middleware('throttle:10,1')->name('reports.export');
    Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
    Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');

    Route::get('/bookings', [BookingController::class, 'index'])->name('bookings.index');
    Route::post('/bookings/bulk-approve', [BookingController::class, 'bulkApprove'])->middleware('throttle:bulk-approve')->name('bookings.bulk-approve');
    Route::get('/bookings/{booking}', [BookingController::class, 'show'])->name('bookings.show');
    Route::get('/bookings/{booking}/proof', [BookingController::class, 'proof'])->name('bookings.proof');
    Route::patch('/bookings/{booking}', [BookingController::class, 'update'])->name('bookings.update');
    Route::post('/bookings/{booking}/approve', [BookingController::class, 'approve'])->name('bookings.approve');
    Route::post('/bookings/{booking}/reject', [BookingController::class, 'reject'])->name('bookings.reject');
    Route::post('/bookings/{booking}/cancel', [BookingController::class, 'cancel'])->name('bookings.cancel');
    Route::post('/bookings/{booking}/resend', [BookingController::class, 'resend'])->name('bookings.resend');
    Route::post('/bookings/{booking}/undo-check-in', [BookingController::class, 'undoCheckIn'])->name('bookings.undo-check-in');

    Route::get('/eligibility', [EligibleAgencyController::class, 'index'])->name('eligibility.index');
    Route::get('/eligibility/create', [EligibleAgencyController::class, 'create'])->name('eligibility.create');
    Route::get('/eligibility/template', [EligibilityImportController::class, 'template'])->name('eligibility.template');
    Route::post('/eligibility/import', [EligibilityImportController::class, 'store'])->name('eligibility.import');
    Route::post('/eligibility', [EligibleAgencyController::class, 'store'])->name('eligibility.store');
    Route::get('/eligibility/{agency}/edit', [EligibleAgencyController::class, 'edit'])->where('agency', AgencyCode::ROUTE_PATTERN)->name('eligibility.edit');
    Route::put('/eligibility/{agency}', [EligibleAgencyController::class, 'update'])->where('agency', AgencyCode::ROUTE_PATTERN)->name('eligibility.update');
    Route::delete('/eligibility/{agency}', [EligibleAgencyController::class, 'destroy'])->where('agency', AgencyCode::ROUTE_PATTERN)->name('eligibility.destroy');

    Route::get('/accounts', [EventAdminController::class, 'index'])->name('accounts.index');
    Route::get('/accounts/create', [EventAdminController::class, 'create'])->name('accounts.create');
    Route::post('/accounts', [EventAdminController::class, 'store'])->name('accounts.store');
    Route::get('/accounts/{user}/edit', [EventAdminController::class, 'edit'])->name('accounts.edit');
    Route::put('/accounts/{user}', [EventAdminController::class, 'update'])->name('accounts.update');
    Route::post('/accounts/{user}/deactivate', [EventAdminController::class, 'deactivate'])->name('accounts.deactivate');
    Route::post('/accounts/{user}/reactivate', [EventAdminController::class, 'reactivate'])->name('accounts.reactivate');
});

Route::middleware(['auth', 'role:event_admin', NoStore::class])->prefix('checkin')->name('checkin.')->group(function () {
    Route::get('/', [ScannerController::class, 'index'])->name('index');
    Route::post('/scan', [ScannerController::class, 'scan'])->middleware('throttle:scan')->name('scan');
    Route::get('/search', [AssistedController::class, 'index'])->name('search');
    Route::post('/bookings/bulk-check-in', [AssistedController::class, 'bulkStore'])->middleware('throttle:bulk-check-in')->name('bulk');
    Route::post('/bookings/{booking}', [AssistedController::class, 'store'])->where('booking', '[0-9]+')->middleware('throttle:scan')->name('manual');
});
