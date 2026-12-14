<?php

declare(strict_types=1);

use App\Http\Controllers\Meals\AdminMealsFeatureController;
use Illuminate\Support\Facades\Route;

Route::post('properties/{property}/meals/feature', AdminMealsFeatureController::class)
    ->middleware('admin.2fa')
    ->name('properties.meals.feature');
