<?php

declare(strict_types=1);

use App\Http\Controllers\BookingEngine\AdminBookingSiteController;
use App\Http\Controllers\BusinessDates\AdminPropertyGoLiveController;
use App\Http\Controllers\Channels\OtaAccountController;
use App\Http\Controllers\Notifications\AdminMailLogController;
use App\Http\Controllers\Onboarding\AdminDashboardController;
use App\Http\Controllers\Onboarding\AdminPropertySectionController;
use App\Http\Controllers\Platform\AdminAmenityCategoryController;
use App\Http\Controllers\Platform\AdminAmenityController;
use App\Http\Controllers\Platform\PlatformAdminController;
use App\Http\Controllers\Platform\PlatformSettingsController;
use App\Http\Controllers\Property\AdminPropertyController;
use App\Http\Controllers\Property\AdminPropertyFeatureController;
use App\Http\Controllers\Property\AdminPropertyMediaController;
use App\Http\Controllers\Staff\AdminPropertyGroupController;
use App\Http\Controllers\Staff\AdminPropertyOwnerController;
use App\Http\Controllers\Staff\AdminPropertyStoreController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'can:admin'])
    ->group(function (): void {
        Route::get('/', AdminDashboardController::class)->name('dashboard');
        Route::get('/search', [AdminDashboardController::class, 'search'])
            ->middleware(['verified', 'admin.2fa', 'throttle:60,1'])->name('search');

        Route::get('/admins', static fn () => to_route('admin.admins.index'));
        Route::get('/settings/administrators', [PlatformAdminController::class, 'index'])->name('admins.index');
        Route::post('/admins', [PlatformAdminController::class, 'store'])
            ->middleware('admin.2fa')
            ->name('admins.store');
        Route::delete('/admins/{user}', [PlatformAdminController::class, 'destroy'])
            ->middleware('admin.2fa')
            ->name('admins.destroy');

        Route::get('/settings', [PlatformSettingsController::class, 'edit'])->name('settings.edit');
        Route::put('/settings', [PlatformSettingsController::class, 'update'])
            ->middleware('admin.2fa')
            ->name('settings.update');

        Route::get('/properties', [AdminPropertyController::class, 'index'])->name('properties.index');
        Route::post('/properties', AdminPropertyStoreController::class)
            ->middleware('admin.2fa')
            ->name('properties.store');
        Route::get('/properties/{property}', [AdminPropertySectionController::class, 'show'])->name('properties.show');
        Route::get('/properties/{property}/staff', [AdminPropertySectionController::class, 'staff'])->name('properties.staff');
        Route::get('/properties/{property}/features', [AdminPropertySectionController::class, 'features'])->name('properties.features');
        Route::post('/properties/{property}/dorm-beds/feature', AdminPropertyFeatureController::class)
            ->middleware('admin.2fa')->name('properties.dorm-beds.feature');
        Route::post('/properties/{property}/e-invoicing/feature', AdminPropertyFeatureController::class)
            ->middleware('admin.2fa')->name('properties.e-invoicing.feature');
        Route::post('/properties/{property}/ota-accounts', [OtaAccountController::class, 'store'])->middleware(['admin.2fa', 'throttle:30,1'])->name('properties.ota-accounts.store');
        Route::put('/properties/{property}/ota-accounts/{account}', [OtaAccountController::class, 'update'])->where('account', '[1-9][0-9]{0,17}')->middleware(['admin.2fa', 'throttle:30,1'])->name('properties.ota-accounts.update');
        Route::delete('/properties/{property}/ota-accounts/{account}', [OtaAccountController::class, 'destroy'])->where('account', '[1-9][0-9]{0,17}')->middleware(['admin.2fa', 'throttle:30,1'])->name('properties.ota-accounts.destroy');
        Route::put('/properties/{property}/ota-accounts/{account}/process', [OtaAccountController::class, 'process'])->where('account', '[1-9][0-9]{0,17}')->middleware(['admin.2fa', 'throttle:30,1'])->name('properties.ota-accounts.process');
        Route::post('/properties/{property}/ota-accounts/{account}/reveal', [OtaAccountController::class, 'reveal'])->where('account', '[1-9][0-9]{0,17}')->middleware(['admin.2fa', 'throttle:30,1'])->name('properties.ota-accounts.reveal');
        Route::get('/properties/{property}/ota-checklist', [AdminPropertySectionController::class, 'otaChecklist'])->name('properties.ota-checklist');
        Route::get('/properties/{property}/chat-api', [AdminPropertySectionController::class, 'chatApi'])->middleware('admin.2fa')->name('properties.chat-api');
        Route::get('/properties/{property}/partner-options', [AdminPropertySectionController::class, 'partnerOptions'])->middleware('admin.2fa')->name('properties.partner.options');
        Route::post('/properties/{property}/suspend', [AdminPropertyController::class, 'suspend'])
            ->middleware('admin.2fa')
            ->name('properties.suspend');
        Route::post('/properties/{property}/reactivate', [AdminPropertyController::class, 'reactivate'])
            ->middleware('admin.2fa')
            ->name('properties.reactivate');
        Route::post('/properties/{property}/go-live', AdminPropertyGoLiveController::class)
            ->middleware('admin.2fa')
            ->name('properties.go-live');
        Route::put('/properties/{property}/booking-engine-mode', [AdminBookingSiteController::class, 'mode'])
            ->middleware('admin.2fa')->name('properties.booking-engine-mode.update');
        Route::get('/properties/{property}/owner', [AdminPropertyOwnerController::class, 'show'])
            ->name('properties.owner.show');
        Route::post('/properties/{property}/owner', [AdminPropertyOwnerController::class, 'invite'])
            ->middleware('admin.2fa')
            ->name('properties.owner.invite');
        Route::get('/properties/{property}/logo', [AdminPropertyMediaController::class, 'logo'])
            ->name('properties.logo');
        Route::get('/properties/{property}/photos/{media}', [AdminPropertyMediaController::class, 'photo'])
            ->name('properties.photos.show');

        Route::get('/property-groups', [AdminPropertyGroupController::class, 'index'])
            ->name('property-groups.index');
        Route::post('/property-groups', [AdminPropertyGroupController::class, 'store'])
            ->middleware('admin.2fa')
            ->name('property-groups.store');
        Route::put('/property-groups/{propertyGroup}', [AdminPropertyGroupController::class, 'update'])
            ->middleware('admin.2fa')
            ->name('property-groups.update');
        Route::delete('/property-groups/{propertyGroup}', [AdminPropertyGroupController::class, 'destroy'])
            ->middleware('admin.2fa')
            ->name('property-groups.destroy');
        Route::post('/property-groups/{propertyGroup}/properties/{property}', [AdminPropertyGroupController::class, 'addProperty'])
            ->middleware('admin.2fa')
            ->name('property-groups.properties.store');
        Route::delete('/property-groups/{propertyGroup}/properties/{property}', [AdminPropertyGroupController::class, 'removeProperty'])
            ->middleware('admin.2fa')
            ->name('property-groups.properties.destroy');

        Route::get('/amenities', [AdminAmenityController::class, 'index'])->name('amenities.index');
        Route::post('/amenities', [AdminAmenityController::class, 'store'])
            ->middleware('admin.2fa')
            ->name('amenities.store');
        Route::put('/amenities/order', [AdminAmenityController::class, 'reorder'])
            ->middleware('admin.2fa')
            ->name('amenities.reorder');
        Route::put('/amenities/{amenity}', [AdminAmenityController::class, 'update'])
            ->middleware('admin.2fa')
            ->name('amenities.update');
        Route::put('/amenities/{amenity}/active', [AdminAmenityController::class, 'active'])
            ->middleware('admin.2fa')
            ->name('amenities.active.update');
        Route::post('/amenities/categories', [AdminAmenityCategoryController::class, 'store'])
            ->middleware('admin.2fa')
            ->name('amenities.categories.store');
        Route::put('/amenities/categories/order', [AdminAmenityCategoryController::class, 'reorder'])
            ->middleware('admin.2fa')
            ->name('amenities.categories.reorder');
        Route::put('/amenities/categories/{amenityCategory}', [AdminAmenityCategoryController::class, 'update'])
            ->middleware('admin.2fa')
            ->name('amenities.categories.update');
        Route::delete('/amenities/categories/{amenityCategory}', [AdminAmenityCategoryController::class, 'destroy'])
            ->middleware('admin.2fa')
            ->name('amenities.categories.destroy');

        Route::get('/mail-log', [AdminMailLogController::class, 'index'])
            ->name('mail-log.index');
        Route::get('/mail-log/{mailEvent}', [AdminMailLogController::class, 'show'])
            ->name('mail-log.show');

        require __DIR__.'/admin/onboarding.php';
        require __DIR__.'/admin/partners.php';
        require __DIR__.'/admin/channels.php';
        require __DIR__.'/admin/hotel-extras.php';
        require __DIR__.'/admin/ota-channels.php';
        require __DIR__.'/admin/owners.php';
        require __DIR__.'/admin/commission-bookings.php';
        require __DIR__.'/admin/commission-vouchers.php';
        require __DIR__.'/admin/commission-settings.php';
    });
