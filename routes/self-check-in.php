<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\SelfCheckIn\AdminSelfCheckInFeatureController;
use App\Http\Controllers\SelfCheckIn\GuestArrivalController;
use App\Http\Controllers\SelfCheckIn\GuestRegistrationController;
use App\Http\Controllers\SelfCheckIn\GuestStayController;
use App\Http\Controllers\SelfCheckIn\StaffStayLinkController;
use App\Http\Middleware\EnsureSelfCheckInIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HandleSelfCheckInInertiaRequests;
use App\Http\Middleware\LogoutDeactivatedUsers;
use App\Http\Middleware\RequireStayAccess;
use App\Http\Middleware\ThrottleStayAccess;
use App\Http\Responses\StayAccessRefusal;
use Illuminate\Support\Facades\Route;

Route::prefix('self-check-in/{property:code}')
    ->name('self-check-in.')
    ->withoutMiddleware([HandleInertiaRequests::class, LogoutDeactivatedUsers::class])
    ->middleware(EnsureSelfCheckInIsActive::class)
    ->controller(GuestStayController::class)
    ->group(function (): void {
        Route::get('/', 'entry')->middleware(HandleSelfCheckInInertiaRequests::class)->name('entry');
        Route::post('/access', 'access')
            ->middleware(ThrottleStayAccess::class)
            ->missing(static fn () => StayAccessRefusal::response())
            ->name('access');
        Route::get('/stay', 'stay')
            ->middleware([RequireStayAccess::class, HandleSelfCheckInInertiaRequests::class])
            ->name('stay');

        Route::prefix('stay')->middleware(RequireStayAccess::class)->group(function (): void {
            Route::get('eligibility', [GuestArrivalController::class, 'eligibility'])->name('eligibility');
            Route::post('check-in', [GuestArrivalController::class, 'checkIn'])->name('check-in');
            Route::get('pin', [GuestArrivalController::class, 'pin'])->name('pin');

            Route::prefix('registration')->name('registration.')->controller(GuestRegistrationController::class)->group(function (): void {
                Route::get('/', 'show')->name('show');
                Route::post('details', 'details')->name('details');
                Route::post('identity', 'identity')->name('identity');
                Route::post('sign', 'sign')->name('sign');
            });
        });
    });

Route::prefix('p/{property:code}/reservations/{reservation}/units/{unit}/self-check-in')
    ->name('reservations.units.self-check-in.')
    ->middleware(['auth', 'property.access', EnsureSelfCheckInIsActive::class, 'can:'.PermissionEnum::RegistrationCardSendLink->value])
    ->where(['reservation' => '[0-9]{1,18}', 'unit' => '[0-9]{1,18}'])
    ->controller(StaffStayLinkController::class)
    ->group(function (): void {
        Route::post('/link', 'issue')->name('issue');
        Route::delete('/link', 'revoke')->name('revoke');
    });

Route::post('admin/properties/{property}/self-check-in/feature', AdminSelfCheckInFeatureController::class)
    ->middleware(['auth', 'can:admin', 'admin.2fa'])
    ->name('admin.properties.self-check-in.feature');
