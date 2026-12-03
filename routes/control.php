<?php

use App\Http\Controllers\Control;
use Illuminate\Support\Facades\Route;

/*
| Vendra Control. Registered only when CONTROL_PATH is set (or in the public demo), under that
| secret path and, if CONTROL_HOST is set, only on that host. Uses the 'control' middleware group:
| its own cookie, CSRF, strict headers, lockdown and probe blocking — never the 'web' group.
*/

Route::get('login', [Control\AuthController::class, 'show'])->name('login');
Route::post('login/options', [Control\AuthController::class, 'options'])->name('login.options')->middleware('throttle:control-login');
Route::post('login', [Control\AuthController::class, 'verify'])->name('login.verify')->middleware('throttle:control-login');
Route::post('demo', [Control\AuthController::class, 'demo'])->name('demo')->middleware('throttle:control-login');

Route::get('enrol/{token}', [Control\EnrolController::class, 'show'])->name('enrol')->where('token', '[A-Za-z0-9]{48}');
Route::post('enrol/{token}/options', [Control\EnrolController::class, 'options'])->name('enrol.options')->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:control-login');
Route::post('enrol/{token}', [Control\EnrolController::class, 'store'])->name('enrol.store')->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:control-login');

Route::get('recover', [Control\RecoveryController::class, 'show'])->name('recover');
Route::post('recover', [Control\RecoveryController::class, 'submit'])->name('recover.submit')->middleware('throttle:control-login');
Route::get('recover/cancel/{recovery}', [Control\RecoveryController::class, 'cancel'])->name('recover.cancel')->middleware('signed');
Route::post('recover/options', [Control\RecoveryController::class, 'options'])->name('recover.options')->middleware('throttle:control-login');
Route::post('recover/passkey', [Control\RecoveryController::class, 'register'])->name('recover.passkey')->middleware('throttle:control-login');

Route::middleware('control.auth')->group(function () {
    Route::post('logout', [Control\AuthController::class, 'logout'])->name('logout');
    Route::get('codes', [Control\EnrolController::class, 'codes'])->name('codes');

    Route::get('step-up', [Control\StepUpController::class, 'show'])->name('step-up');
    Route::post('step-up/options', [Control\StepUpController::class, 'options'])->name('step-up.options')->middleware('throttle:control-login');
    Route::post('step-up', [Control\StepUpController::class, 'verify'])->name('step-up.verify')->middleware('throttle:control-login');

    Route::middleware('control.can:view')->group(function () {
        Route::get('/', [Control\OverviewController::class, 'index'])->name('overview');
        Route::get('more', [Control\OverviewController::class, 'more'])->name('more');

        Route::get('businesses', [Control\BusinessController::class, 'index'])->name('businesses');
        Route::get('businesses/{business}', [Control\BusinessController::class, 'show'])->name('businesses.show');
        Route::put('businesses/{business}/plan', [Control\BusinessController::class, 'plan'])->name('businesses.plan')->middleware('control.can:billing.manage');
        Route::post('businesses/{business}/payments', [Control\BusinessController::class, 'payment'])->name('businesses.payment')->middleware('control.can:billing.manage');
        Route::post('businesses/{business}/notes', [Control\BusinessController::class, 'note'])->name('businesses.note')->middleware('control.can:business.notes');
        Route::post('businesses/{business}/status', [Control\BusinessController::class, 'status'])->name('businesses.status')->middleware(['control.can:business.status', 'control.step-up']);
        Route::post('businesses/{business}/reveal', [Control\BusinessController::class, 'reveal'])->name('businesses.reveal')->middleware(['control.can:reveal', 'control.step-up']);

        Route::get('billing', [Control\BillingController::class, 'index'])->name('billing');
        Route::get('billing/proof/{submission}', [Control\BillingController::class, 'proof'])->name('billing.proof')->middleware('control.can:billing.manage');
        Route::post('billing/{submission}/approve', [Control\BillingController::class, 'approve'])->name('billing.approve')->middleware(['control.can:billing.manage', 'control.step-up']);
        Route::post('billing/{submission}/reject', [Control\BillingController::class, 'reject'])->name('billing.reject')->middleware('control.can:billing.manage');
        Route::post('billing/settings', [Control\BillingController::class, 'settings'])->name('billing.settings')->middleware(['control.can:billing.manage', 'control.step-up']);
        Route::put('billing/plans/{plan}', [Control\BillingController::class, 'plan'])->name('billing.plan')->middleware(['control.can:plans.manage', 'control.step-up']);

        Route::get('users', [Control\UserController::class, 'index'])->name('users');
        Route::post('users/{user}/reveal', [Control\UserController::class, 'reveal'])->name('users.reveal')->middleware(['control.can:reveal', 'control.step-up']);
        Route::post('users/{user}/lock', [Control\UserController::class, 'lock'])->name('users.lock')->middleware(['control.can:users.lock', 'control.step-up']);
        Route::post('users/{user}/unlock', [Control\UserController::class, 'unlock'])->name('users.unlock')->middleware(['control.can:users.manage', 'control.step-up']);
        Route::post('users/{user}/sign-out', [Control\UserController::class, 'signOut'])->name('users.sign-out')->middleware(['control.can:users.lock', 'control.step-up']);
        Route::post('users/{user}/reset-mfa', [Control\UserController::class, 'resetMfa'])->name('users.reset-mfa')->middleware(['control.can:users.manage', 'control.step-up']);

        Route::get('support', [Control\SupportController::class, 'index'])->name('support');
        Route::get('support/{grant}', [Control\SupportController::class, 'show'])->name('support.show')->middleware('control.can:support.view');

        Route::get('system', [Control\SystemController::class, 'index'])->name('system');
        Route::post('system/test-email', [Control\SystemController::class, 'testEmail'])->name('system.test-email')->middleware(['control.can:system.manage', 'throttle:5,1']);
        Route::post('system/failed/{id}/retry', [Control\SystemController::class, 'retry'])->name('system.retry')->middleware('control.can:system.manage')->whereNumber('id');
        Route::post('system/failed/{id}/forget', [Control\SystemController::class, 'forget'])->name('system.forget')->middleware('control.can:system.manage')->whereNumber('id');

        Route::get('security', [Control\SecurityController::class, 'index'])->name('security');
        Route::get('security/audit', [Control\SecurityController::class, 'audit'])->name('security.audit');
        Route::post('security/verify', [Control\SecurityController::class, 'verifyChain'])->name('security.verify');
        Route::post('security/sessions/{session}/end', [Control\SecurityController::class, 'endSession'])->name('security.sessions.end');
        Route::post('security/passkeys/options', [Control\SecurityController::class, 'passkeyOptions'])->name('security.passkeys.options')->middleware('control.step-up');
        Route::post('security/passkeys', [Control\SecurityController::class, 'addPasskey'])->name('security.passkeys.add')->middleware('control.step-up');
        Route::delete('security/passkeys/{passkey}', [Control\SecurityController::class, 'removePasskey'])->name('security.passkeys.remove')->middleware('control.step-up');
        Route::post('security/codes', [Control\SecurityController::class, 'newCodes'])->name('security.codes')->middleware('control.step-up');
        Route::post('security/pending/{pending}/cancel', [Control\SecurityController::class, 'cancelPending'])->name('security.pending.cancel');
        Route::post('security/admins', [Control\SecurityController::class, 'addAdmin'])->name('security.admins.add')->middleware(['control.can:admins.manage', 'control.step-up']);
        Route::post('security/admins/{admin}/role', [Control\SecurityController::class, 'changeRole'])->name('security.admins.role')->middleware(['control.can:admins.manage', 'control.step-up']);
        Route::post('security/admins/{admin}/remove', [Control\SecurityController::class, 'removeAdmin'])->name('security.admins.remove')->middleware(['control.can:admins.manage', 'control.step-up']);
    });
});
