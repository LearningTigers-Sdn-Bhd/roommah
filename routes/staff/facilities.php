<?php

declare(strict_types=1);

use App\Enums\Facilities\FacilityKind;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Events\EventFacilityBookingController;
use App\Http\Controllers\Facilities\ActivityCalendarController;
use App\Http\Controllers\Facilities\FacilityBoatController;
use App\Http\Controllers\Facilities\FacilityBookingController;
use App\Http\Controllers\Facilities\FacilityController;
use App\Http\Controllers\Facilities\FacilityGuideController;
use App\Http\Controllers\Facilities\FacilityOrderController;
use App\Http\Controllers\Facilities\FacilitySessionController;
use App\Http\Controllers\Facilities\ReservationFacilitiesController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/settings')->name('settings.')
    ->middleware(['auth', 'property.access', 'facilities', 'can:'.PermissionEnum::SettingsManage->value])
    ->scopeBindings()->group(function (): void {
        Route::resource('activities/guides', FacilityGuideController::class)->names('activities.guides')
            ->parameters(['guides' => 'facilityGuide'])->only(['index', 'store', 'update', 'destroy']);
        Route::resource('activities/boats', FacilityBoatController::class)->names('activities.boats')
            ->parameters(['boats' => 'facilityBoat'])->only(['index', 'store', 'update', 'destroy']);

        foreach (['facilities' => FacilityKind::Facility, 'activities' => FacilityKind::Activity] as $path => $kind) {
            Route::prefix($path)->name("{$path}.")->group(function () use ($kind): void {
                Route::get('/', [FacilityController::class, 'index'])->defaults('kind', $kind->value)->name('index');
                Route::post('/', [FacilityController::class, 'store'])->defaults('kind', $kind->value)->name('store');
                Route::put('order', [FacilityOrderController::class, 'reorder'])->defaults('kind', $kind->value)->name('reorder');
                Route::get('{facility}', [FacilityController::class, 'show'])->defaults('kind', $kind->value)->name('show');
                Route::put('{facility}', [FacilityController::class, 'update'])->defaults('kind', $kind->value)->name('update');
                Route::patch('{facility}/active', [FacilityController::class, 'active'])->defaults('kind', $kind->value)->name('active');
                Route::patch('{facility}/kind', [FacilityOrderController::class, 'move'])->defaults('kind', $kind->value)->name('move');
                Route::get('{facility}/sessions', [FacilitySessionController::class, 'index'])->defaults('kind', $kind->value)->name('sessions.index');
                Route::post('{facility}/sessions', [FacilitySessionController::class, 'store'])->defaults('kind', $kind->value)->name('sessions.store');
                Route::put('{facility}/sessions/{facilitySession}', [FacilitySessionController::class, 'update'])->defaults('kind', $kind->value)->name('sessions.update');
                Route::delete('{facility}/sessions/{facilitySession}', [FacilitySessionController::class, 'destroy'])->defaults('kind', $kind->value)->name('sessions.destroy');
            });
        }
    });

Route::prefix('p/{property:code}')->middleware(['auth', 'property.access', 'facilities'])->scopeBindings()->group(function (): void {
    $view = 'can:'.PermissionEnum::ReservationsView->value;
    $book = 'can:'.PermissionEnum::FacilitiesBook->value;

    Route::get('activities', [ActivityCalendarController::class, 'index'])->middleware($view)->name('activities.index');
    Route::put('activities/{facility}/crew', [ActivityCalendarController::class, 'assign'])->middleware($book)->name('activities.assign');
    Route::get('facilities/timeline', [ActivityCalendarController::class, 'timeline'])->middleware($view)->name('facilities.timeline');
    Route::get('facilities/{facility}/day', [ActivityCalendarController::class, 'day'])->middleware($view)->name('facilities.day');

    Route::get('reservations/{reservation}/facilities', [ReservationFacilitiesController::class, 'show'])->middleware($view)->name('reservations.facilities');
    Route::post('facility-bookings/quote', [ReservationFacilitiesController::class, 'quote'])->middleware($book)->name('facility-bookings.quote');
    Route::post('facility-bookings', [FacilityBookingController::class, 'store'])->middleware($book)->name('facility-bookings.store');
    Route::put('facility-bookings/{facilityBooking}', [FacilityBookingController::class, 'update'])->middleware($book)->name('facility-bookings.update');
    Route::post('facility-bookings/{facilityBooking}/post', [FacilityBookingController::class, 'post'])
        ->middleware([$book, 'can:'.PermissionEnum::FolioPostCharge->value])->name('facility-bookings.post');
    Route::delete('facility-bookings/{facilityBooking}', [FacilityBookingController::class, 'cancel'])->middleware($book)->name('facility-bookings.cancel');

    Route::post('events/{event}/facility-bookings', [EventFacilityBookingController::class, 'store'])
        ->middleware([$book, 'can:'.PermissionEnum::EventsManage->value])->name('events.facility-bookings.store');
    Route::put('events/{event}/facility-bookings/{facilityBooking}', [EventFacilityBookingController::class, 'update'])
        ->middleware([$book, 'can:'.PermissionEnum::EventsManage->value])->name('events.facility-bookings.update');
});
