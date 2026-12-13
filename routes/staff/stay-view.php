<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\FrontDesk\DashboardController;
use App\Http\Controllers\FrontDesk\StayViewController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}')
    ->middleware(['auth', 'property.access'])
    ->group(function (): void {
        Route::get('dashboard', [DashboardController::class, 'show'])
            ->middleware('can:'.PermissionEnum::FrontDeskView->value)
            ->name('front-desk.dashboard');

        Route::prefix('front-desk')->name('front-desk.')->group(function (): void {
            Route::middleware('can:'.PermissionEnum::FrontDeskView->value)->group(function (): void {
                Route::get('timeline', [StayViewController::class, 'timeline'])->name('timeline');
                Route::get('rooms', [StayViewController::class, 'rooms'])->name('rooms');
                Route::get('timeline/version', [StayViewController::class, 'version'])->name('timeline.version');
            });

            Route::scopeBindings()
                ->middleware(['can:'.PermissionEnum::FrontDeskView->value, 'can:'.PermissionEnum::ReservationsView->value])
                ->get('stays/{reservation}/folio', [StayViewController::class, 'folio'])
                ->name('stays.folio');
        });

        Route::put('settings/timeline', [StayViewController::class, 'updateSettings'])
            ->middleware('can:'.PermissionEnum::SettingsManage->value)
            ->name('settings.timeline.update');
    });
