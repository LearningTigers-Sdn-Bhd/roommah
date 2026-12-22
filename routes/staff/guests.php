<?php

declare(strict_types=1);

use App\Enums\Guests\GuestBulkAction;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Guests\GuestAnonymizeController;
use App\Http\Controllers\Guests\GuestBulkController;
use App\Http\Controllers\Guests\GuestController;
use App\Http\Controllers\Guests\GuestDocumentSearchController;
use App\Http\Controllers\Guests\GuestIdentityDocumentController;
use App\Http\Controllers\Guests\GuestMatchController;
use App\Http\Controllers\Guests\GuestMergeController;
use App\Http\Controllers\Guests\GuestNoteController;
use App\Http\Controllers\Guests\GuestStatusController;
use App\Http\Controllers\Guests\MykadReaderDownloadController;
use App\Http\Middleware\EnsureGuestIsNotMerged;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/guests')
    ->name('guests.')
    ->middleware(['auth', 'property.access'])
    ->group(function (): void {
        Route::get('/', [GuestController::class, 'index'])
            ->middleware('can:'.PermissionEnum::GuestsView->value)
            ->name('index');

        Route::post('document-search', GuestDocumentSearchController::class)
            ->middleware(['can:'.PermissionEnum::GuestsView->value, 'can:'.PermissionEnum::GuestsViewDocuments->value])
            ->name('document-search');

        Route::get('mykad-reader/{platform}', MykadReaderDownloadController::class)
            ->whereIn('platform', ['windows', 'mac'])
            ->middleware('can:'.PermissionEnum::GuestsView->value)
            ->name('mykad-reader.download');

        Route::post('matches', GuestMatchController::class)
            ->middleware('can:'.PermissionEnum::GuestsView->value)
            ->name('matches');

        Route::post('/', [GuestController::class, 'store'])
            ->middleware('can:'.PermissionEnum::GuestsManage->value)
            ->name('store');

        foreach (GuestBulkAction::cases() as $action) {
            Route::post('bulk/'.$action->value, GuestBulkController::class)
                ->middleware('can:'.$action->permission()->value)
                ->defaults('action', $action->value)
                ->name('bulk.'.$action->value);
        }

        Route::scopeBindings()
            ->prefix('{guest}')
            ->middleware(EnsureGuestIsNotMerged::class)
            ->group(function (): void {
                Route::middleware('can:'.PermissionEnum::GuestsView->value)->group(function (): void {
                    Route::get('/', [GuestController::class, 'show'])->name('show');
                    Route::get('notes', [GuestController::class, 'notes'])->name('notes.index');
                    Route::get('stays', [GuestController::class, 'stays'])->middleware('can:'.PermissionEnum::ReservationsView->value)->name('stays.index');
                });

                Route::middleware('can:'.PermissionEnum::GuestsManage->value)->group(function (): void {
                    Route::put('/', [GuestController::class, 'update'])->name('update');
                    Route::post('vip', [GuestStatusController::class, 'markVip'])->name('vip.store');
                    Route::delete('vip', [GuestStatusController::class, 'unmarkVip'])->name('vip.destroy');
                    Route::post('notes', [GuestNoteController::class, 'store'])->name('notes.store');
                });

                Route::prefix('documents')
                    ->name('documents.')
                    ->middleware('can:'.PermissionEnum::GuestsViewDocuments->value)
                    ->group(function (): void {
                        Route::get('/', [GuestController::class, 'documents'])->name('index');
                        Route::get('{document}/scans/{scan}', [GuestIdentityDocumentController::class, 'scan'])
                            ->whereIn('scan', ['front', 'back'])
                            ->name('scan');
                        Route::post('{document}/reveal', [GuestIdentityDocumentController::class, 'reveal'])->name('reveal');

                        Route::middleware('can:'.PermissionEnum::GuestsManage->value)->group(function (): void {
                            Route::post('/', [GuestIdentityDocumentController::class, 'store'])->name('store');
                            Route::put('{document}', [GuestIdentityDocumentController::class, 'update'])->name('update');
                            Route::delete('{document}', [GuestIdentityDocumentController::class, 'destroy'])->name('destroy');
                        });
                    });

                Route::post('anonymize', [GuestAnonymizeController::class, 'store'])
                    ->middleware('can:'.PermissionEnum::GuestsAnonymize->value)
                    ->name('anonymize.store');

                Route::post('merge', [GuestMergeController::class, 'store'])
                    ->middleware('can:'.PermissionEnum::GuestsMerge->value)
                    ->name('merge.store');

                Route::middleware('can:'.PermissionEnum::GuestsBlacklist->value)->group(function (): void {
                    Route::post('blacklist', [GuestStatusController::class, 'blacklist'])->name('blacklist.store');
                    Route::delete('blacklist', [GuestStatusController::class, 'unblacklist'])->name('blacklist.destroy');
                });
            });
    });
