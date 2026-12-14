<?php

declare(strict_types=1);

use App\Http\Controllers\Commissions\AdminCommissionController;
use Illuminate\Support\Facades\Route;

Route::get('commissions', [AdminCommissionController::class, 'index'])->middleware('admin.2fa')->name('commissions.index');
