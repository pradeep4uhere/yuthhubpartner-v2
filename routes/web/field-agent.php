<?php

use App\Http\Controllers\FieldAgentPortalController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\FieldAgentPasswordResetController;
use App\Http\Controllers\FieldAgentMpinResetController;
use App\Http\Controllers\Admin\FieldAgentImpersonationController;

Route::prefix('field-agent')->name('field-agent.')->group(function (): void {

        // Exit Admin impersonation and return to the Admin panel.
        Route::post(
            '/impersonation/exit',
            [FieldAgentImpersonationController::class, 'stop']
        )->name('impersonation.exit');

        // Field Agent MPIN reset using registered mobile OTP.
        Route::get('/mpin-reset', [
            FieldAgentMpinResetController::class,
            'showRequest',
        ])->name('mpin.reset.request');

        Route::post('/mpin-reset/send-otp', [
            FieldAgentMpinResetController::class,
            'sendOtp',
        ])->middleware('throttle:3,1')->name('mpin.reset.send-otp');

        Route::get('/mpin-reset/verify-otp', [
            FieldAgentMpinResetController::class,
            'showVerifyOtp',
        ])->name('mpin.reset.otp');

        Route::post('/mpin-reset/verify-otp', [
            FieldAgentMpinResetController::class,
            'verifyOtp',
        ])->middleware('throttle:5,1')->name('mpin.reset.verify-otp');

        Route::get('/mpin-reset/new', [
            FieldAgentMpinResetController::class,
            'showResetMpin',
        ])->name('mpin.reset.new');

        Route::post('/mpin-reset/new', [
            FieldAgentMpinResetController::class,
            'updateMpin',
        ])->middleware('throttle:5,1')->name('mpin.reset.update');


    // =====================================================
    // FIELD AGENT FORGOT PASSWORD / OTP ROUTES
    // =====================================================

    // Display forgot password page.
    Route::get('/forgot-password', [
        FieldAgentPasswordResetController::class,
        'showForgotPassword',
    ])->middleware('guest:field_agent')
        ->name('password.request');

    // Send OTP to registered mobile number.
    Route::post('/forgot-password/send-otp', [
        FieldAgentPasswordResetController::class,
        'sendOtp',
    ])->middleware(['guest:field_agent', 'throttle:3,1'])
        ->name('password.send-otp');

    // Display OTP verification page.
    Route::get('/forgot-password/verify-otp', [
        FieldAgentPasswordResetController::class,
        'showVerifyOtp',
    ])->middleware('guest:field_agent')
        ->name('password.otp');

    // Verify OTP.
    Route::post('/forgot-password/verify-otp', [
        FieldAgentPasswordResetController::class,
        'verifyOtp',
    ])->middleware(['guest:field_agent', 'throttle:5,1'])
        ->name('password.verify-otp');

    // Display new password page.
    Route::get('/forgot-password/reset', [
        FieldAgentPasswordResetController::class,
        'showResetPassword',
    ])->middleware('guest:field_agent')
        ->name('password.reset');

    // Update password.
    Route::post('/forgot-password/reset', [
        FieldAgentPasswordResetController::class,
        'updatePassword',
    ])->middleware(['guest:field_agent', 'throttle:5,1'])
        ->name('password.update');




    // Field Agent login page.
    Route::get('/login', [FieldAgentPortalController::class, 'create'])
        ->middleware('guest:field_agent')
        ->name('login');

    // Authenticate Field Agent.
    Route::post('/login', [FieldAgentPortalController::class, 'store'])
        ->middleware(['guest:field_agent', 'throttle:5,1'])
        ->name('login.store');

    Route::middleware('auth:field_agent')->group(function (): void {

        // Display Field Agent MPIN verification page.
        Route::get('/mpin-verification', [
            FieldAgentPortalController::class,
            'showMpinVerification',
        ])->middleware('throttle:10,1')->name('mpin.verify');

        // Verify Field Agent MPIN.
        Route::post('/mpin-verification', [
            FieldAgentPortalController::class,
            'verifyMpin',
        ])->middleware('throttle:5,1')->name('mpin.verify.submit');

        // Field Agent dashboard.
        Route::get('/dashboard', [FieldAgentPortalController::class, 'dashboard'])
            ->name('dashboard');

        // Field Agent logout.
        Route::post('/logout', [FieldAgentPortalController::class, 'destroy'])
            ->name('logout');
    });
});
