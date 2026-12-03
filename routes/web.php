<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\Dashboard;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PublicController;
use App\Models\Business;
use Illuminate\Support\Facades\Route;

Route::get('webhooks/messenger', [\App\Http\Controllers\MessengerWebhookController::class, 'verify'])->name('webhooks.messenger')->middleware('throttle:60,1');
Route::post('webhooks/messenger', [\App\Http\Controllers\MessengerWebhookController::class, 'receive'])->middleware('throttle:600,1');
Route::get('robots.txt', [\App\Http\Controllers\SeoController::class, 'robots'])->name('robots');
Route::get('sitemap.xml', [\App\Http\Controllers\SeoController::class, 'sitemap'])->name('sitemap');
Route::get('/', fn () => view('landing', [
    'demos' => Business::whereNotNull('activated_at')->where('status', 'active')->orderBy('name')->get(),
]))->name('landing')->middleware('page.language');

Route::view('privacy', 'legal.privacy')->name('legal.privacy');
Route::view('terms', 'legal.terms')->name('legal.terms');

// ------------------------------------------------------------------ Auth
Route::middleware('guest')->group(function () {
    Route::get('login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:20,1');
    Route::get('register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('register', [AuthController::class, 'register'])->middleware(['throttle:10,1', 'spam.guard']);
    Route::get('forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('forgot-password', [PasswordResetController::class, 'email'])->name('password.email')->middleware(['throttle:6,1', 'demo.lock', 'spam.guard']);
    Route::get('reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('reset-password', [PasswordResetController::class, 'update'])->name('password.update')->middleware(['throttle:6,1', 'demo.lock']);
});
Route::middleware('auth')->group(function () {
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('mfa/setup', [AuthController::class, 'showMfaSetup'])->name('mfa.setup');
    Route::post('mfa/setup', [AuthController::class, 'confirmMfaSetup']);
    Route::get('mfa', [AuthController::class, 'showMfaChallenge'])->name('mfa.challenge');
    Route::post('mfa', [AuthController::class, 'verifyMfa']);
    Route::get('email/verify', [AccountController::class, 'verifyNotice'])->name('verification.notice');
    Route::get('email/verify/{id}/{hash}', [AccountController::class, 'verify'])->name('verification.verify')->middleware(['signed', 'throttle:6,1']);
    Route::post('email/verification-notification', [AccountController::class, 'resendVerification'])->name('verification.send')->middleware('throttle:6,1');
    Route::get('start', [OnboardingController::class, 'showBusiness'])->name('onboarding.business');
    Route::post('start', [OnboardingController::class, 'storeBusiness'])->middleware('mfa');
});

// ------------------------------------------------------------------ Customer page
Route::prefix('b/{business}')->name('public.')->middleware('page.language')->group(function () {
    Route::get('/', [PublicController::class, 'home'])->name('home');
    Route::get('book', [PublicController::class, 'book'])->name('book');
    Route::get('slots', [PublicController::class, 'slots'])->name('slots')->middleware('throttle:60,1');
    Route::post('book/review', [PublicController::class, 'reviewBooking'])->name('book.review')->middleware('spam.guard');
    Route::post('book', [PublicController::class, 'storeBooking'])->name('book.store')->middleware(['throttle:10,1', 'spam.guard']);
    Route::get('order', [PublicController::class, 'order'])->name('order');
    Route::post('order/review', [PublicController::class, 'reviewOrder'])->name('order.review')->middleware('spam.guard');
    Route::post('order', [PublicController::class, 'storeOrder'])->name('order.store')->middleware(['throttle:10,1', 'spam.guard']);
    Route::get('quote', [PublicController::class, 'quote'])->name('quote');
    Route::post('quote/review', [PublicController::class, 'reviewQuote'])->name('quote.review')->middleware('spam.guard');
    Route::post('quote', [PublicController::class, 'storeQuote'])->name('quote.store')->middleware(['throttle:10,1', 'spam.guard']);
    Route::get('request', [PublicController::class, 'serviceRequest'])->name('request');
    Route::post('request/review', [PublicController::class, 'reviewServiceRequest'])->name('request.review')->middleware('spam.guard');
    Route::post('request', [PublicController::class, 'storeServiceRequest'])->name('request.store')->middleware(['throttle:10,1', 'spam.guard']);
    Route::get('r/{reference}', [PublicController::class, 'result'])->name('result');
    Route::get('track', [PublicController::class, 'track'])->name('track');
    Route::post('track', [PublicController::class, 'sendTrackLink'])->name('track.send')->middleware('spam.guard');
    Route::get('access/{token}', [PublicController::class, 'access'])->name('access');
    Route::get('my', [PublicController::class, 'my'])->name('my');
    Route::get('my/appointments/{reference}/calendar.ics', [PublicController::class, 'appointmentCalendar'])->name('my.appointment.ics');
    Route::post('my/appointments/{reference}/cancel', [PublicController::class, 'cancelAppointment'])->name('my.appointment.cancel');
    Route::post('my/orders/{reference}/cancel', [PublicController::class, 'cancelOrder'])->name('my.order.cancel');
    Route::post('my/quotations/{reference}/respond', [PublicController::class, 'respondQuote'])->name('my.quote.respond');
    Route::get('my/files/{attachment}', [PublicController::class, 'attachment'])->name('my.file');
    Route::get('my/data', [PublicController::class, 'myData'])->name('my.data')->middleware('throttle:10,1');
    Route::post('my/privacy-request', [PublicController::class, 'storePrivacyRequest'])->name('my.privacy')->middleware(['throttle:5,1', 'spam.guard']);
    Route::get('privacy', [PublicController::class, 'privacy'])->name('privacy');
    Route::get('chat', [ChatController::class, 'history'])->name('chat.history');
    Route::post('chat', [ChatController::class, 'send'])->name('chat.send')->middleware('throttle:20,1');
    Route::post('chat/handoff', [ChatController::class, 'handoff'])->name('chat.handoff');
});

// ------------------------------------------------------------------ Business dashboard
Route::prefix('app')->name('dashboard.')->middleware(['auth', 'mfa', 'business'])->group(function () {
    Route::get('/', [Dashboard\OverviewController::class, 'index'])->name('overview');
    Route::post('switch', [Dashboard\OverviewController::class, 'switch'])->name('switch');
    Route::post('notifications/read', [Dashboard\OverviewController::class, 'readNotifications'])->name('notifications.read');
    // Device alerts (installable dashboard): only this user's own devices; no business data is sent through push servers.
    Route::post('push/subscribe', [Dashboard\PushController::class, 'subscribe'])->name('push.subscribe')->middleware('throttle:10,1');
    Route::post('push/unsubscribe', [Dashboard\PushController::class, 'unsubscribe'])->name('push.unsubscribe');
    Route::get('push/latest', [Dashboard\PushController::class, 'latest'])->name('push.latest');
    Route::get('setup', [Dashboard\OverviewController::class, 'onboarding'])->name('onboarding');
    Route::post('setup/activate', [Dashboard\OverviewController::class, 'activate'])->name('activate');

    Route::controller(Dashboard\ConversationController::class)->prefix('conversations')->name('conversations.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{id}', 'show')->name('show');
        Route::post('{id}/reply', 'reply')->name('reply');
        Route::post('{id}/take-over', 'takeOver')->name('takeover');
        Route::post('{id}/resume', 'resume')->name('resume');
        Route::post('{id}/assign', 'assign')->name('assign');
        Route::post('{id}/close', 'close')->name('close');
    });

    Route::get('customers', [Dashboard\CustomerController::class, 'index'])->name('customers.index');
    Route::get('customers/{id}', [Dashboard\CustomerController::class, 'show'])->name('customers.show');
    Route::post('customers/{id}/anonymize', [Dashboard\CustomerController::class, 'anonymize'])->name('customers.anonymize')->middleware('demo.lock');
    Route::post('customers/{id}/privacy/{requestId}', [Dashboard\CustomerController::class, 'resolvePrivacy'])->name('customers.privacy');

    Route::controller(Dashboard\CatalogController::class)->prefix('catalog')->name('catalog.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('new', 'create')->name('create');
        Route::get('import', 'importForm')->name('import')->middleware('plan.feature:csv_import');
        Route::post('import', 'import')->name('import.store')->middleware(['plan.feature:csv_import', 'demo.lock', 'throttle:10,1']);
        Route::get('import/template.csv', 'template')->name('import.template')->middleware('plan.feature:csv_import');
        Route::post('/', 'store')->name('store')->middleware('demo.lock');
        Route::get('{id}/edit', 'edit')->name('edit');
        Route::put('{id}', 'update')->name('update')->middleware('demo.lock');
        Route::post('{id}/stock', 'adjustStock')->name('stock');
    });

    Route::controller(Dashboard\AppointmentController::class)->prefix('appointments')->name('appointments.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('new', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('{id}', 'show')->name('show');
        Route::post('{id}/action', 'action')->name('action');
        Route::post('{id}/reschedule', 'reschedule')->name('reschedule');
        Route::post('{id}/assign', 'assign')->name('assign');
    });

    Route::controller(Dashboard\OrderController::class)->prefix('orders')->name('orders.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('new', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('{id}', 'show')->name('show');
        Route::post('{id}/action', 'action')->name('action');
        Route::post('{id}/delivery-fee', 'deliveryFee')->name('fee');
        Route::post('{id}/verify-payment', 'verifyPayment')->name('verify');
        Route::post('{id}/assign', 'assign')->name('assign');
    });

    Route::controller(Dashboard\QuotationController::class)->prefix('quotations')->name('quotations.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{id}', 'show')->name('show');
        Route::post('{id}/versions', 'draft')->name('draft');
        Route::post('{id}/approve', 'approve')->name('approve');
        Route::post('{id}/status', 'status')->name('status');
        Route::post('{id}/assign', 'assign')->name('assign');
        Route::post('{id}/convert', 'convert')->name('convert');
        Route::get('{id}/files/{attachment}', 'attachment')->name('file');
    });

    Route::controller(Dashboard\ServiceRequestController::class)->prefix('service-requests')->name('service-requests.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{id}', 'show')->name('show');
        Route::post('{id}/action', 'action')->name('action');
        Route::post('{id}/assign', 'assign')->name('assign');
    });

    Route::get('reports', [Dashboard\ReportController::class, 'index'])->name('reports')->middleware('plan.feature:reports');
    Route::get('activity', [Dashboard\ReportController::class, 'logs'])->name('logs');

    Route::get('account', [AccountController::class, 'edit'])->name('account');
    Route::put('account', [AccountController::class, 'update'])->name('account.update')->middleware('demo.lock');
    Route::put('account/password', [AccountController::class, 'updatePassword'])->name('account.password')->middleware(['throttle:6,1', 'demo.lock']);
    Route::post('account/avatar', [AccountController::class, 'updateAvatar'])->name('account.avatar')->middleware(['throttle:20,1', 'demo.lock']);
    Route::delete('account/avatar', [AccountController::class, 'removeAvatar'])->name('account.avatar.remove')->middleware('demo.lock');

    Route::get('team', [Dashboard\TeamController::class, 'index'])->name('team.index');
    Route::post('team', [Dashboard\TeamController::class, 'store'])->name('team.store')->middleware('demo.lock');
    Route::put('team/{id}', [Dashboard\TeamController::class, 'update'])->name('team.update')->middleware('demo.lock');
    Route::post('team/security', [Dashboard\TeamController::class, 'security'])->name('team.security')->middleware('demo.lock');
    Route::post('team/{id}/reset-mfa', [Dashboard\TeamController::class, 'resetMfa'])->name('team.reset_mfa')->middleware('demo.lock');
    Route::post('team/{userId}/schedule', [Dashboard\TeamController::class, 'schedule'])->name('team.schedule')->middleware('demo.lock');

    // Photos (logo, cover, gallery). Uploads are turned off in the public demo so visitors can't post pictures for everyone.
    Route::controller(Dashboard\PhotoController::class)->prefix('settings/photos')->name('settings.photos')->group(function () {
        Route::get('/', 'index');
        Route::post('gallery', 'storeGallery')->name('.gallery')->middleware(['plan.feature:gallery', 'demo.lock', 'throttle:20,1']);
        Route::put('gallery/{id}', 'updateGallery')->name('.gallery.update')->middleware('demo.lock');
        Route::delete('gallery/{id}', 'destroyGallery')->name('.gallery.destroy')->middleware('demo.lock');
        Route::post('{kind}', 'upload')->name('.upload')->whereIn('kind', ['logo', 'cover'])->middleware(['demo.lock', 'throttle:20,1']);
        Route::delete('{kind}', 'remove')->name('.remove')->whereIn('kind', ['logo', 'cover'])->middleware('demo.lock');
    });
    Route::get('settings/messenger', [Dashboard\MessengerSettingsController::class, 'show'])->name('settings.messenger');
    Route::post('settings/messenger', [Dashboard\MessengerSettingsController::class, 'connect'])->middleware(['plan.feature:messenger', 'demo.lock', 'throttle:10,1']);
    // Plan & billing: owners pay Vendra by GCash/bank and send the reference; Vendra Control confirms it.
    Route::get('settings/billing', [Dashboard\BillingController::class, 'show'])->name('settings.billing');
    Route::post('settings/billing/pay', [Dashboard\BillingController::class, 'submit'])->name('settings.billing.pay')->middleware(['demo.lock', 'throttle:10,1']);
    Route::post('settings/billing/libre', [Dashboard\BillingController::class, 'downgrade'])->name('settings.billing.libre')->middleware('demo.lock');
    Route::get('settings/billing/qr', [Dashboard\BillingController::class, 'qr'])->name('settings.billing.qr');
    Route::post('settings/messenger/disconnect', [Dashboard\MessengerSettingsController::class, 'disconnect'])->name('settings.messenger.disconnect')->middleware('demo.lock');
    // Questions the auto-assistant couldn't answer → FAQ.
    Route::get('settings/unanswered', [Dashboard\AssistantGapController::class, 'index'])->name('settings.unanswered');
    Route::post('settings/unanswered/{id}/answer', [Dashboard\AssistantGapController::class, 'answer'])->name('settings.unanswered.answer')->middleware('demo.lock');
    Route::post('settings/unanswered/{id}/dismiss', [Dashboard\AssistantGapController::class, 'dismiss'])->name('settings.unanswered.dismiss')->middleware('demo.lock');
    Route::controller(Dashboard\SettingsController::class)->prefix('settings')->name('settings.')->group(function () {
        Route::get('profile', 'profile')->name('profile');
        Route::put('profile', 'updateProfile')->middleware('demo.lock');
        Route::get('appearance', 'appearance')->name('appearance');
        Route::put('appearance', 'updateAppearance');
        Route::get('workflow', 'workflow')->name('workflow');
        Route::put('workflow', 'updateWorkflow')->middleware('demo.lock');
        Route::get('hours', 'hours')->name('hours');
        Route::put('hours', 'updateHours')->middleware('demo.lock');
        Route::get('knowledge', 'knowledge')->name('knowledge');
        Route::post('knowledge', 'storeKnowledge')->middleware('demo.lock');
        Route::put('knowledge/{id}', 'updateKnowledge')->name('knowledge.update')->middleware('demo.lock');
        Route::get('assistant', 'assistant')->name('assistant');
        Route::put('assistant', 'updateAssistant')->middleware('demo.lock');
        Route::post('assistant/test', 'testAssistant')->name('assistant.test')->middleware('throttle:20,1');
        Route::get('data', 'data')->name('data');
        Route::post('support', 'grantSupport')->name('support.grant')->middleware('demo.lock');
        Route::post('support/{id}/revoke', 'revokeSupport')->name('support.revoke');
        Route::get('export/{type}', 'export')->name('export');
        Route::post('close', 'close')->name('close')->middleware('demo.lock');
    });
});

// ------------------------------------------------------------------ Decoys
// The old admin address and common scanner targets. Every hit is logged for Vendra Control, and an
// address that keeps probing is refused by Control for a day. Real administration is Vendra Control.
foreach (config('control.decoys') as $decoy) {
    if (strtok($decoy, '/') === config('control.path')) {
        continue; // never shadow Control itself
    }
    Route::any(str_ends_with($decoy, '/*') ? substr($decoy, 0, -2).'/{rest}' : $decoy, \App\Http\Controllers\DecoyController::class)
        ->where('rest', '.*')
        ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class]);
}

