<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\FrontDesk\ArrivalImportController;
use App\Http\Controllers\Packages\PackageBookingController;
use App\Http\Controllers\Packages\PackageOptionsController;
use App\Http\Controllers\Reservations\BookingFormController;
use App\Http\Controllers\Reservations\BookingQuoteController;
use App\Http\Controllers\Reservations\GuestEmailSettingsController;
use App\Http\Controllers\Reservations\ReservationDetailsController;
use App\Http\Controllers\Reservations\ReservationDocumentController;
use App\Http\Controllers\Reservations\ReservationExportController;
use App\Http\Controllers\Reservations\ReservationGroupController;
use App\Http\Controllers\Reservations\ReservationListController;
use App\Http\Controllers\Reservations\ReservationPageController;
use App\Http\Controllers\Reservations\ReservationUnitAddOnController;
use App\Http\Controllers\Reservations\ReservationUnitController;
use App\Http\Controllers\Reservations\ReservationUnitGuestController;
use App\Http\Controllers\Reservations\ReservationUnitPriceController;
use App\Http\Controllers\Reservations\ReservationViewController;
use App\Http\Middleware\ReadFolioSnapshot;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/packages')->middleware(['auth', 'property.access', 'packages'])->scopeBindings()->name('packages.')->group(function (): void {
    Route::get('tours', [PackageOptionsController::class, 'tours'])->middleware(['facilities', 'can:facilities.book'])->name('tours');
    Route::get('tours/{reservation}', [PackageOptionsController::class, 'reservationTours'])
        ->middleware(['facilities', 'can:facilities.book', 'can:reservations.manage'])->name('reservation-tours');
    Route::get('tours/events/{event}', [PackageOptionsController::class, 'eventTours'])
        ->middleware(['facilities', 'can:facilities.book', 'can:events.view', 'can:events.manage'])->name('event-tours');
    Route::post('tours', [PackageBookingController::class, 'tour'])->middleware(['facilities', 'can:facilities.book'])->name('tour');
    Route::middleware('can:reservations.manage')->group(function (): void {
        Route::get('plans', [PackageOptionsController::class, 'index'])->name('plans');
        Route::get('plans/{ratePlan}', [PackageOptionsController::class, 'show'])->name('plan');
        Route::post('quote', [PackageBookingController::class, 'quote'])->name('quote');
        Route::post('/', [PackageBookingController::class, 'store'])->name('store');
        Route::put('{reservation}/dates', [PackageBookingController::class, 'move'])->name('dates');
        Route::post('{reservation}/cancel', [PackageBookingController::class, 'cancel'])->name('cancel');
    });
});

Route::prefix('p/{property:code}/reservations')
    ->name('reservations.')
    ->middleware(['auth', 'property.access'])
    ->group(function (): void {
        Route::middleware('can:'.PermissionEnum::ReservationsView->value)->group(function (): void {
            Route::get('/', [ReservationListController::class, 'index'])->name('index');
            Route::get('export', [ReservationExportController::class, 'csv'])->name('export');
            Route::get('export/pdf', [ReservationExportController::class, 'pdf'])->name('export.pdf');
        });

        Route::middleware('can:'.PermissionEnum::SettingsManage->value)
            ->prefix('views')
            ->name('views.')
            ->group(function (): void {
                Route::post('/', [ReservationViewController::class, 'store'])->name('store');
                Route::scopeBindings()->group(function (): void {
                    Route::put('{reservationView}', [ReservationViewController::class, 'update'])->name('update');
                    Route::delete('{reservationView}', [ReservationViewController::class, 'destroy'])->name('destroy');
                });
            });

        Route::middleware('can:'.PermissionEnum::ReservationsManage->value)->group(function (): void {
            Route::get('new', [BookingFormController::class, 'create'])->name('new');
            Route::post('/', [BookingFormController::class, 'store'])->name('store');
            Route::post('quote', [BookingQuoteController::class, 'quote'])->name('quote');
            Route::get('free-units', [BookingQuoteController::class, 'freeUnits'])->name('free-units');
            Route::get('day-use-offers', [BookingQuoteController::class, 'dayUseOffers'])->name('day-use-offers');
            Route::get('import', [ArrivalImportController::class, 'create'])->name('import');
            Route::post('import/preview', [ArrivalImportController::class, 'preview'])->name('import.preview');
            Route::post('import', [ArrivalImportController::class, 'store'])->middleware('can:'.PermissionEnum::GuestsManage->value)->name('import.store');
            Route::get('import/template', [ArrivalImportController::class, 'template'])->name('import.template');
        });

        Route::scopeBindings()
            ->prefix('{reservation}')
            ->group(function (): void {
                Route::middleware('can:'.PermissionEnum::ReservationsView->value)->group(function (): void {
                    Route::get('/', [ReservationPageController::class, 'show'])->middleware(ReadFolioSnapshot::class)->name('show');
                    Route::get('confirmation-letter', [ReservationDocumentController::class, 'confirmationLetter'])->middleware('can:'.PermissionEnum::GuestsView->value)->middleware(ReadFolioSnapshot::class)->name('confirmation-letter.pdf');
                    Route::get('booking-summary', [ReservationDocumentController::class, 'bookingSummary'])->middleware('can:'.PermissionEnum::GuestsView->value)->middleware(ReadFolioSnapshot::class)->name('booking-summary.pdf');
                });

                Route::middleware('can:'.PermissionEnum::ReservationsManage->value)->group(function (): void {
                    Route::put('confirmation-letter', [ReservationDocumentController::class, 'updateConfirmationLetter'])->name('confirmation-letter.update');
                    Route::delete('confirmation-letter', [ReservationDocumentController::class, 'resetConfirmationLetter'])->name('confirmation-letter.reset');
                    Route::post('email', [ReservationDocumentController::class, 'sendEmail'])->middleware('can:'.PermissionEnum::GuestsView->value)->name('email.send');
                    Route::put('remarks', [ReservationDetailsController::class, 'updateRemarks'])->name('remarks.update');
                    Route::put('company', [ReservationDetailsController::class, 'updateCompany'])->name('company.update');
                    Route::put('group', [ReservationGroupController::class, 'update'])->name('group.update');
                    Route::post('group/add-ons', [ReservationGroupController::class, 'addAddOn'])->name('group.add-ons.store');

                    Route::post('units', [ReservationUnitController::class, 'store'])->name('units.store');
                    Route::delete('units/{unit}', [ReservationUnitController::class, 'destroy'])->name('units.destroy');
                    Route::post('units/{unit}/party/preview', [ReservationUnitController::class, 'previewParty'])->name('units.party.preview');
                    Route::put('units/{unit}/party', [ReservationUnitController::class, 'updateParty'])->name('units.party.update');

                    Route::post('units/{unit}/guests', [ReservationUnitGuestController::class, 'attach'])->name('units.guests.attach');
                    Route::delete('units/{unit}/guests/{guestId}', [ReservationUnitGuestController::class, 'detach'])->name('units.guests.detach');

                    Route::post('units/{unit}/add-ons', [ReservationUnitAddOnController::class, 'store'])->name('units.add-ons.store');
                    Route::delete('units/{unit}/add-ons/{addOn}', [ReservationUnitAddOnController::class, 'destroy'])->name('units.add-ons.destroy');
                });

                Route::middleware('can:'.PermissionEnum::ReservationsChangePrice->value)->group(function (): void {
                    Route::post('units/{unit}/price/preview', [ReservationUnitPriceController::class, 'preview'])->name('units.price.preview');
                    Route::put('units/{unit}/price', [ReservationUnitPriceController::class, 'update'])->name('units.price.update');
                    Route::put('group/price', [ReservationGroupController::class, 'changePrice'])->name('group.price.update');
                });
            });
    });

Route::prefix('p/{property:code}/settings/guest-emails')
    ->name('settings.guest-emails.')
    ->middleware(['auth', 'property.access', 'can:'.PermissionEnum::SettingsManage->value])
    ->group(function (): void {
        Route::get('/', [GuestEmailSettingsController::class, 'index'])->name('index');
        Route::put('{email}', [GuestEmailSettingsController::class, 'update'])->name('update');
        Route::delete('{email}', [GuestEmailSettingsController::class, 'reset'])->name('reset');
    });
