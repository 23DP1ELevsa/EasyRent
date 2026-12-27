<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RentalAssistantController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\FaqController;
use App\Http\Controllers\AdminFaqController;
use App\Http\Controllers\AdminContentPageController;
use App\Http\Controllers\ContentPageController;
use App\Http\Controllers\IdentityController;
use App\Http\Middleware\RequireIdentity;
use App\Http\Controllers\TransportController;
use App\Http\Controllers\TransportVeidsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AccountDeletionController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProviderProfileController;
use App\Http\Controllers\ProviderProfilePhotoController;
use App\Http\Controllers\RezervacijaController;
use App\Http\Controllers\NomasLigumsController;
use App\Http\Controllers\NodosanasAktsController;
use App\Http\Controllers\ParakstsController;
use App\Http\Controllers\DepositController;
use App\Http\Controllers\ClaimController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\RentalNoticeController;
use App\Http\Controllers\AtsauksmeController;
use App\Http\Controllers\AdminBookingHistoryController;
use App\Http\Controllers\AdminDataController;
use App\Http\Controllers\AdminModerationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\InvoiceRecoveryController;
use App\Http\Controllers\VehiclePhotoController;
use App\Http\Controllers\VehicleCalendarController;
use App\Http\Middleware\RequireActiveAccount;
use App\Http\Middleware\RequireAdministrator;
use App\Http\Middleware\RequireCompletedProfile;
use App\Http\Middleware\RequireVerifiedEmail;
use App\Http\Middleware\VerifyTurnstile;

Route::post('/stripe/webhook', App\Http\Controllers\StripeWebhookController::class)
    ->withoutMiddleware(App\Http\Middleware\StatefulFrontendRequests::class);

Route::get('/health', function () {
    return response()->json(['status' => 'ok']);
});

Route::post('/contact', [ContactController::class, 'send'])->middleware(['throttle:5,1', VerifyTurnstile::class.':contact']);
Route::post('/support/invoice', [InvoiceRecoveryController::class, 'send'])->middleware(['throttle:5,1', VerifyTurnstile::class.':invoice_recovery']);
Route::get('/faq', FaqController::class)->name('faq.index');
Route::get('/content/{slug}', ContentPageController::class);

Route::get('/rental-assistant/status', [RentalAssistantController::class, 'status'])
    ->withoutMiddleware(App\Http\Middleware\StatefulFrontendRequests::class);
Route::post('/rental-assistant', RentalAssistantController::class)
    ->middleware([RequireCompletedProfile::class, 'throttle:rental-assistant']);

Route::get('/transport/{id}/public-photos', [VehiclePhotoController::class, 'publicIndex'])->whereNumber('id');
Route::get('/transport/{id}/public-photos/{photo}', [VehiclePhotoController::class, 'publicShow'])
    ->whereNumber(['id', 'photo'])->name('transport.public-photos.show');

Route::middleware([RequireCompletedProfile::class, 'throttle:120,1,public-catalog'])->group(function () {

    Route::prefix('transport')->group(function () {
        Route::get('/', [TransportController::class, 'index']);
        Route::get('/selection', [TransportController::class, 'selection']);
        Route::get('/{id}/availability', [VehicleCalendarController::class, 'availability'])->whereNumber('id')->middleware('throttle:60,1,availability');
        Route::get('/{id}/next-availability', [VehicleCalendarController::class, 'nextAvailability'])->whereNumber('id')
            ->middleware('throttle:60,1,next-availability');
        Route::get('/{id}/preview', [VehicleCalendarController::class, 'preview'])->whereNumber('id')->middleware('throttle:60,1,preview');
        Route::get('/veidi', [TransportVeidsController::class, 'index']);
        Route::get('/{id}', [TransportController::class, 'show'])->whereNumber('id');
    });

    Route::get('/atsauksmes', [AtsauksmeController::class, 'index']);
    Route::get('/providers/{id}', [ProviderProfileController::class, 'show'])->whereNumber('id');
    Route::get('/providers/{id}/reviews', [ProviderProfileController::class, 'reviews'])->whereNumber('id');
    Route::get('/providers/{id}/photo', [ProviderProfilePhotoController::class, 'show'])
        ->whereNumber('id')->name('providers.photo');
});

Route::middleware(['auth:sanctum', RequireActiveAccount::class, RequireVerifiedEmail::class, RequireCompletedProfile::class])->group(function () {
    Route::prefix('messages')->group(function () {
        Route::get('/updates', [ChatController::class, 'updates'])->middleware('throttle:90,1,chat-updates');
        Route::get('/conversations', [ChatController::class, 'index'])->middleware('throttle:90,1,chat-list');
        Route::post('/conversations', [ChatController::class, 'store'])->middleware('throttle:12,1,chat-start');
        Route::prefix('conversations/{id}')->whereNumber('id')->group(function () {
            Route::get('/messages', [ChatController::class, 'history'])->middleware('throttle:90,1,chat-history');
            Route::post('/messages', [ChatController::class, 'send'])->middleware('throttle:20,1,chat-send');
            Route::patch('/read', [ChatController::class, 'read'])->middleware('throttle:90,1,chat-read');
            Route::patch('/archive', [ChatController::class, 'archive'])->middleware('throttle:30,1,chat-archive');
            Route::get('/messages/{message}/photo', [ChatController::class, 'photo'])
                ->whereNumber('message')->middleware('throttle:180,1,chat-photo')->name('messages.photo');
        });
    });

    Route::prefix('notifications')->middleware('throttle:90,1,notifications')->group(function () {
        Route::get('/', [RentalNoticeController::class, 'index']);
        Route::patch('/read/{id?}', [RentalNoticeController::class, 'read'])->whereNumber('id');
        Route::match(['get', 'put'], '/preferences', [RentalNoticeController::class, 'preferences']);
    });

    Route::prefix('profile/identity')->group(function () {
        Route::get('/', [IdentityController::class, 'show'])->middleware('throttle:60,1,identity-read');
        Route::post('/sessions', [IdentityController::class, 'store'])->middleware('throttle:10,1,identity-start');
        Route::post('/sessions/{session}/decision', [IdentityController::class, 'decide'])
            ->whereUuid('session')->middleware('throttle:30,1,identity-decision');
    });

    Route::get('/favorites', [TransportController::class, 'favorites']);
    Route::put('/favorites/{id}', [TransportController::class, 'addFavorite'])->whereNumber('id');
    Route::delete('/favorites/{id}', [TransportController::class, 'removeFavorite'])->whereNumber('id');

    Route::prefix('transport')->group(function () {
        Route::get('/mine', [TransportController::class, 'mine']);
        Route::post('/', [TransportController::class, 'store']);
        Route::get('/{id}/calendar', [VehicleCalendarController::class, 'calendar'])->whereNumber('id')->middleware('throttle:60,1,calendar');
        Route::post('/{id}/blocks', [VehicleCalendarController::class, 'changeBlock'])->whereNumber('id')->middleware('throttle:30,1,blocks');
        Route::match(['put', 'delete'], '/{id}/blocks/{block}', [VehicleCalendarController::class, 'changeBlock'])
            ->whereNumber('id')->where('block', '[0-9]+|[0-9]{4}-[0-9]{2}-[0-9]{2}')->middleware('throttle:30,1,blocks');
        Route::put('/{id}', [TransportController::class, 'update'])->whereNumber('id');
        Route::delete('/{id}', [TransportController::class, 'destroy'])->whereNumber('id');
        Route::get('/{id}/photos', [VehiclePhotoController::class, 'index'])->whereNumber('id');
        Route::get('/{id}/photos/{photo}', [VehiclePhotoController::class, 'show'])->whereNumber(['id', 'photo'])->name('transport.owner-photos.show');
        Route::post('/{id}/photos', [VehiclePhotoController::class, 'store'])->middleware('throttle:10,1')->whereNumber('id');
        Route::post('/{id}/photos/{photo}', [VehiclePhotoController::class, 'replace'])->middleware('throttle:10,1')->whereNumber(['id', 'photo']);
        Route::patch('/{id}/photos/order', [VehiclePhotoController::class, 'reorder'])->whereNumber('id');
        Route::patch('/{id}/photos/{photo}/primary', [VehiclePhotoController::class, 'makePrimary'])->whereNumber(['id', 'photo']);
        Route::delete('/{id}/photos/{photo}', [VehiclePhotoController::class, 'destroy'])->whereNumber(['id', 'photo']);
    });

    Route::prefix('rezervacijas')->group(function () {
        Route::get('/{id}/claim', [ClaimController::class, 'show'])->whereNumber('id')->middleware('throttle:60,1,claim-read');
        Route::get('/{id}/claim/evidence/{file}', [ClaimController::class, 'evidence'])->whereNumber(['id', 'file']);
        Route::post('/{id}/claim/{action}', [ClaimController::class, 'change'])->whereNumber('id')
            ->whereIn('action', ['no_show', 'request', 'accept', 'partial', 'dispute', 'supplement',
                'request_cancel', 'withdraw_cancel', 'cancel_booking', 'approve_cancel', 'contest_cancel'])->middleware('throttle:30,1,claim');
        foreach (['nodosana' => 'handover', 'atdosana' => 'return'] as $segment => $name) {
            Route::prefix("{id}/$segment")->whereNumber('id')->name($name.'.')->group(function () {
                Route::get('/', [NodosanasAktsController::class, 'show'])->name('show')->middleware('throttle:90,1,handover-read');
                Route::post('/', [NodosanasAktsController::class, 'change'])->name('change')->middleware('throttle:60,1,handover-write');
                Route::get('/foto/{photo}', [NodosanasAktsController::class, 'photo'])->name('photo')->whereNumber('photo')->middleware('throttle:180,1,handover-photo');
                Route::get('/review', [NodosanasAktsController::class, 'review'])->name('review')->middleware('throttle:30,1,handover-review');
                Route::get('/versions/{version}/pdf', [NodosanasAktsController::class, 'original'])->name('original')->whereNumber('version')->middleware('throttle:30,1,handover-file');
                Route::get('/paraksti', [ParakstsController::class, 'show'])->name('signatures')->middleware('throttle:90,1,signing-read');
                Route::post('/paraksti/sessions/{session?}', [ParakstsController::class, 'change'])
                    ->whereUuid('session')->name('sign')->middleware('throttle:30,1,signing-change');
                Route::get('/paraksti/pdf', [ParakstsController::class, 'download'])->name('final')->middleware('throttle:30,1,signing-file');
            });
        }
        Route::get('/{id}/ligums/paraksti', [ParakstsController::class, 'show'])
            ->whereNumber('id')->middleware('throttle:90,1,signing-read');
        Route::post('/{id}/ligums/paraksti/sessions/{session?}', [ParakstsController::class, 'change'])
            ->whereNumber('id')->whereUuid('session')->middleware('throttle:30,1,signing-change');
        Route::get('/{id}/ligums/paraksti/pdf', [ParakstsController::class, 'download'])
            ->whereNumber('id')->middleware('throttle:30,1,signing-file');
        Route::get('/{id}/ligums/{locale}/{format?}', NomasLigumsController::class)
            ->whereNumber('id')->whereIn('locale', ['lv', 'ru', 'en'])->where('format', 'pdf')
            ->middleware('throttle:30,1,ligums');
        Route::get('/{id}/deposit/evidence/{file}', [DepositController::class, 'evidence'])->whereNumber(['id', 'file']);
        Route::post('/{id}/deposit/{action}', [DepositController::class, 'change'])
            ->whereNumber('id')->whereIn('action', ['complete', 'refund', 'request', 'accept', 'dispute'])->middleware('throttle:30,1,deposit');
        Route::get('/', [RezervacijaController::class, 'index']);
        Route::post('/quote', [RezervacijaController::class, 'quote'])->middleware('throttle:60,1,quotes');
        Route::post('/', [RezervacijaController::class, 'store'])->middleware([RequireIdentity::class.':klients', 'throttle:reservation-holds']);
        Route::get('/{id}', [RezervacijaController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/calendar', [RezervacijaController::class, 'calendar'])
            ->whereNumber('id')->middleware('throttle:30,1,booking-calendar');
        Route::post('/{id}/payment-intent', [RezervacijaController::class, 'paymentIntent'])->whereNumber('id')
            ->middleware([RequireIdentity::class.':klients,resume', 'throttle:30,1,pay']);
        Route::get('/{id}/invoice', [RezervacijaController::class, 'invoice'])->whereNumber('id');
        Route::delete('/{id}', [RezervacijaController::class, 'destroy'])->whereNumber('id');
    });

    Route::post('/reports', [ReportController::class, 'store'])->middleware(['throttle:5,1', VerifyTurnstile::class.':report']);

    Route::prefix('atsauksmes')->group(function () {
        Route::post('/', [AtsauksmeController::class, 'store']);
        Route::put('/{id}', [AtsauksmeController::class, 'update'])->whereNumber('id');
    });

    Route::post('/profile/provider-photo', [ProviderProfilePhotoController::class, 'store'])->middleware('throttle:10,1,provider-photo');
    Route::delete('/profile/provider-photo', [ProviderProfilePhotoController::class, 'destroy'])->middleware('throttle:10,1,provider-photo');
});

Route::prefix('profile')->middleware(['auth:sanctum', RequireActiveAccount::class])->group(function () {
    Route::get('/deletion-check', [AccountDeletionController::class, 'check'])->middleware(RequireVerifiedEmail::class);
    Route::delete('/me', [AccountDeletionController::class, 'destroy'])->middleware([RequireVerifiedEmail::class, 'throttle:5,1']);
    Route::get('/{personaId}', [ProfileController::class, 'show'])->whereNumber('personaId')->middleware(RequireVerifiedEmail::class.':onboarding');
    Route::put('/{personaId}', [ProfileController::class, 'update'])->whereNumber('personaId')
        ->middleware([RequireVerifiedEmail::class.':onboarding', 'throttle:10,1,profile-update']);
});

Route::middleware(['auth:sanctum', RequireVerifiedEmail::class, RequireAdministrator::class, RequireActiveAccount::class])->group(function () {
    // Keep the established write URLs restricted to verified administrators.
    Route::post('/transport/veidi', [TransportVeidsController::class, 'store']);
    Route::put('/transport/veidi/{id}', [TransportVeidsController::class, 'update'])->whereNumber('id');

    Route::prefix('admin')->group(function () {
        Route::get('/faq', [AdminFaqController::class, 'index']);
        Route::post('/faq/categories', [AdminFaqController::class, 'category']);
        Route::put('/faq/categories/{id}', [AdminFaqController::class, 'category'])->whereNumber('id');
        Route::post('/faq/entries', [AdminFaqController::class, 'entry']);
        Route::put('/faq/entries/{id}', [AdminFaqController::class, 'entry'])->whereNumber('id');
        Route::get('/content', [AdminContentPageController::class, 'index']);
        Route::put('/content/{page:slug}', [AdminContentPageController::class, 'update']);
        Route::post('/content/{page:slug}/publish', [AdminContentPageController::class, 'publish']);
        Route::get('/content/{page:slug}/versions', [AdminContentPageController::class, 'versions']);
        Route::get('/content/{page:slug}/versions/{number}', [AdminContentPageController::class, 'version'])->whereNumber('number');
        Route::get('/claims', [AdminDataController::class, 'claims']);
        Route::post('/claims/{id}/{action}', [ClaimController::class, 'change'])
            ->whereNumber('id')->whereIn('action', ['review', 'resolve', 'retry', 'grant_cancel', 'deny_cancel'])->middleware('throttle:30,1,claim');
        Route::get('/deposits', [AdminDataController::class, 'deposits']);
        Route::post('/deposits/{id}/{action}', [DepositController::class, 'change'])
            ->whereNumber('id')->whereIn('action', ['resolve', 'retry'])->middleware('throttle:30,1,deposit');
        Route::get('/dashboard', [AdminDataController::class, 'dashboard']);
        foreach (['users', 'vehicles', 'categories', 'bookings', 'payments', 'reviews', 'reports', 'audit'] as $resource) {
            Route::get('/'.$resource, [AdminDataController::class, $resource]);
        }
        Route::get('/bookings/{id}/history', AdminBookingHistoryController::class)->whereNumber('id');
        Route::get('/bookings/{id}', [AdminDataController::class, 'booking'])->whereNumber('id');
        Route::get('/payments/{id}/details', [AdminDataController::class, 'payment'])->whereNumber('id');
        Route::get('/deposits/{id}', [AdminDataController::class, 'deposit'])->whereNumber('id');
        Route::get('/users/{id}', [AdminDataController::class, 'user'])->whereNumber('id');
        Route::get('/vehicles/{id}', [AdminDataController::class, 'vehicle'])->whereNumber('id');
        Route::get('/vehicles/{id}/photos', [VehiclePhotoController::class, 'index'])->whereNumber('id')->name('admin.vehicle.photos.index');
        Route::get('/vehicles/{id}/photos/{photo}', [VehiclePhotoController::class, 'show'])->whereNumber(['id', 'photo'])->name('admin.vehicle.photos.show');
        Route::get('/reports/{id}', [AdminDataController::class, 'report'])->whereNumber('id');
        Route::get('/reports/{id}/photo', [AdminDataController::class, 'reportPhoto'])
            ->whereNumber('id')->middleware('throttle:90,1,admin-report-photo')->name('admin.reports.photo');
        Route::post('/users/{id}/restrictions', [AdminModerationController::class, 'restrict'])->whereNumber('id');
        Route::patch('/users/{id}/restrictions/{restrictionId}', [AdminModerationController::class, 'revoke'])->whereNumber(['id', 'restrictionId']);
        Route::post('/categories', [TransportVeidsController::class, 'store']);
        Route::put('/categories/{id}', [TransportVeidsController::class, 'update'])->whereNumber('id');
        Route::patch('/categories/{id}/availability', [TransportVeidsController::class, 'availability'])->whereNumber('id');
        Route::patch('/vehicles/{id}/visibility', [AdminModerationController::class, 'vehicle'])->whereNumber('id');
        Route::patch('/reviews/{id}/visibility', [AdminModerationController::class, 'review'])->whereNumber('id');
        Route::patch('/reports/{id}', [AdminModerationController::class, 'report'])->whereNumber('id');
    });
});

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->middleware(['throttle:10,1', VerifyTurnstile::class.':register']);
    Route::post('/login', [AuthController::class, 'login'])->middleware(['throttle:10,1', 'throttle:password-login']);
    Route::post('/forgot-password', [PasswordResetController::class, 'requestLink'])->middleware(['throttle:password-reset-request', VerifyTurnstile::class.':forgot_password']);
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:password-reset-submit');
    Route::post('/verification/confirm', [EmailVerificationController::class, 'confirm'])->middleware('throttle:email-verification-confirm');
    Route::post('/verification/resend', [EmailVerificationController::class, 'resend'])->middleware(['throttle:email-verification-resend', VerifyTurnstile::class.':verification_resend']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
});
