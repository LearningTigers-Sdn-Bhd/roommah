<?php

declare(strict_types=1);

use App\Http\Controllers\NightAudit\AuditExceptionController;
use App\Http\Controllers\NightAudit\NightAuditController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/night-audit')
    ->name('night-audit.')
    ->middleware(['auth', 'property.access', 'property.live', 'can:night-audit.run'])
    ->scopeBindings()
    ->group(function (): void {
        Route::get('/', [NightAuditController::class, 'show'])->name('show');
        Route::post('/run', [NightAuditController::class, 'run'])->name('run');
        Route::get('/results/{audit}', [NightAuditController::class, 'result'])->where('audit', '[0-9]{1,18}')->name('result');
        Route::post('/reservations/{reservation}/fix', [NightAuditController::class, 'fix'])->middleware('can:reservations.manage')->name('fix');
        Route::post('/exceptions/{exception}/retry', [AuditExceptionController::class, 'retry'])
            ->where('exception', '[0-9]{1,18}')->middleware('can:reservations.manage')->name('exceptions.retry');
        Route::post('/exceptions/{exception}/fix-price/preview', [AuditExceptionController::class, 'previewPrice'])
            ->where('exception', '[0-9]{1,18}')->middleware('can:reservations.manage')->name('exceptions.preview-price');
        Route::post('/exceptions/{exception}/fix-price', [AuditExceptionController::class, 'fixPrice'])
            ->where('exception', '[0-9]{1,18}')->middleware('can:reservations.manage')->name('exceptions.fix-price');
        Route::post('/exceptions/{exception}/dismiss', [AuditExceptionController::class, 'dismiss'])
            ->where('exception', '[0-9]{1,18}')->name('exceptions.dismiss');
    });
