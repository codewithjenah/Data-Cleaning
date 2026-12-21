<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\WorkbookController;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check() ? redirect()->route('workbooks.index') : view('landing');
})->name('landing');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.store');
Route::get('/register', [AuthController::class, 'showRegistration'])->name('register');
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1')->name('register.store');
Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
Route::post('/forgot-password', [AuthController::class, 'sendPasswordResetLink'])
    ->middleware('throttle:5,1')
    ->name('password.email');
Route::post('/reset-password/otp', [AuthController::class, 'resetPasswordWithOtp'])
    ->middleware('throttle:5,1')
    ->name('password.otp.verify');
Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
Route::post('/reset-password', [AuthController::class, 'resetPassword'])
    ->middleware('throttle:5,1')
    ->name('password.update');

Route::middleware(['auth', EnsureActiveAccount::class])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::patch('/profile/avatar', [ProfileController::class, 'updateAvatar'])->name('profile.avatar.update');
    Route::get('/profile/avatar', [ProfileController::class, 'avatar'])->name('profile.avatar');

    Route::middleware(EnsureAdmin::class)->prefix('admin')->name('admin.')->group(function (): void {
        Route::get('/', [AdminController::class, 'index'])->name('index');
        Route::get('/staff', [AdminController::class, 'staff'])->name('staff.index');
        Route::patch('/staff/{user}/status', [AdminController::class, 'updateStaffStatus'])->name('staff.status');
        Route::get('/activity', [AdminController::class, 'activity'])->name('activity');
        Route::get('/archive', [AdminController::class, 'archive'])->name('archive.index');
        Route::patch('/archive/{workbookId}', [AdminController::class, 'updateArchive'])->name('archive.update');
        Route::get('/audit/export', [AdminController::class, 'exportAudit'])->name('audit.export');
        Route::get('/audit', [AdminController::class, 'audit'])->name('audit');
        Route::patch('/staff/{user}/approve', [AdminController::class, 'approve'])->name('staff.approve');
    });

    Route::get('/workbooks', [WorkbookController::class, 'index'])->name('workbooks.index');
    Route::post('/workbooks', [WorkbookController::class, 'upload'])->name('workbooks.upload');
    Route::get('/workbooks/{jobId}/next-unresolved', [WorkbookController::class, 'nextUnresolved'])->name('workbooks.next-unresolved');
    Route::get('/workbooks/{jobId}/audit', [AdminController::class, 'workbookAudit'])
        ->middleware(EnsureAdmin::class)
        ->name('workbooks.audit');
    Route::get('/workbooks/{jobId}/export', [WorkbookController::class, 'exportPage'])->name('workbooks.export');
    Route::post('/workbooks/{jobId}/review', [WorkbookController::class, 'review'])->name('workbooks.review');
    Route::get('/workbooks/{jobId}/download', [WorkbookController::class, 'download'])->name('workbooks.download');
    Route::post('/workbooks/reset', [WorkbookController::class, 'reset'])->name('workbooks.reset');
});
