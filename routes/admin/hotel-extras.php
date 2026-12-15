<?php

declare(strict_types=1);

use App\Http\Controllers\Facilities\AdminFacilitiesFeatureController;
use App\Http\Controllers\Meals\AdminMealsFeatureController;
use App\Http\Controllers\Packages\AdminPackagesFeatureController;
use App\Http\Controllers\Transportation\AdminTransportationFeatureController;
use Illuminate\Support\Facades\Route;

Route::post('properties/{property}/meals/feature', AdminMealsFeatureController::class)
    ->middleware('admin.2fa')
    ->name('properties.meals.feature');

Route::post('properties/{property}/transportation/feature', AdminTransportationFeatureController::class)
    ->middleware('admin.2fa')
    ->name('properties.transportation.feature');

Route::post('properties/{property}/facilities/feature', AdminFacilitiesFeatureController::class)
    ->middleware('admin.2fa')
    ->name('properties.facilities.feature');

Route::post('properties/{property}/packages/feature', AdminPackagesFeatureController::class)
    ->middleware('admin.2fa')
    ->name('properties.packages.feature');
