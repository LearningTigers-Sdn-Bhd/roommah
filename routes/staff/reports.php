<?php

declare(strict_types=1);

use App\Enums\Reports\ReportKey;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Reports\DailyReportController;
use App\Http\Controllers\Reports\GuestListController;
use App\Http\Controllers\Reports\NightAuditPacketController;
use App\Http\Controllers\Reports\ReportExportController;
use App\Http\Controllers\Reports\ReportLayoutController;
use App\Http\Controllers\Reports\ReportPageController;
use App\Http\Middleware\EnsureReportIsAvailable;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/reports')
    ->name('reports.')
    ->middleware(['auth', 'property.access', 'can:'.PermissionEnum::ReportsView->value])
    ->group(function (): void {
        Route::get('guest-list', GuestListController::class)->name('guest-list');
        Route::get('daily-report', DailyReportController::class)->name('daily-report');
        Route::get('night-audit-history/{date}/packet', NightAuditPacketController::class)
            ->where('date', '[0-9]{4}-[0-9]{2}-[0-9]{2}')->middleware('property.live')->name('night-audit-packet');

        Route::middleware(EnsureReportIsAvailable::class)->group(function (): void {
            Route::get('{report}', ReportPageController::class)
                ->whereIn('report', ReportKey::slugs())
                ->name('show');

            Route::post('{report}/pdf', [ReportExportController::class, 'pdf'])
                ->whereIn('report', ReportKey::slugs())
                ->name('pdf');

            Route::post('{report}/spreadsheet', [ReportExportController::class, 'spreadsheet'])
                ->whereIn('report', ReportKey::slugs())
                ->name('spreadsheet');

            Route::prefix('{report}/layout')
                ->name('layout.')
                ->whereIn('report', ReportKey::slugs())
                ->middleware('can:'.PermissionEnum::SettingsManage->value)
                ->group(function (): void {
                    Route::put('/', [ReportLayoutController::class, 'update'])->name('update');
                    Route::delete('/', [ReportLayoutController::class, 'destroy'])->name('destroy');
                    Route::post('preview', [ReportLayoutController::class, 'preview'])->name('preview');
                });
        });
    });
