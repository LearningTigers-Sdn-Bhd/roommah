<?php

declare(strict_types=1);

use App\Http\Controllers\Channels\OtaAccountController;
use App\Http\Controllers\Onboarding\CompanySetupController;
use App\Http\Controllers\Onboarding\FinanceSetupController;
use App\Http\Controllers\Onboarding\InventorySetupController;
use App\Http\Controllers\Onboarding\OwnerGoLiveController;
use App\Http\Controllers\Onboarding\PricingSetupController;
use App\Http\Controllers\Onboarding\PropertySetupController;
use App\Http\Controllers\Onboarding\RecommendedSetupController;
use App\Http\Controllers\Onboarding\WizardController;
use App\Http\Middleware\EnsureCityLedgerScope;
use App\Http\Middleware\EnsureOnboardingOwner;
use App\Http\Middleware\RequireUnlockedOnboardingStep;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/onboarding')
    ->name('property.onboarding.')
    ->middleware(['auth', 'property.access', 'can:access-property,property', 'verified', EnsureOnboardingOwner::class])
    ->scopeBindings()
    ->group(function (): void {
        Route::post('/ota-accounts', [OtaAccountController::class, 'store'])->middleware(['throttle:30,1'])->name('ota-accounts.store');
        Route::put('/ota-accounts/{account}', [OtaAccountController::class, 'update'])->where('account', '[1-9][0-9]{0,17}')->middleware(['throttle:30,1'])->name('ota-accounts.update');
        Route::delete('/ota-accounts/{account}', [OtaAccountController::class, 'destroy'])->where('account', '[1-9][0-9]{0,17}')->middleware(['throttle:30,1'])->name('ota-accounts.destroy');
        Route::post('/go-live', [OwnerGoLiveController::class, 'submit'])->name('go-live.submit');
        Route::delete('/go-live', [OwnerGoLiveController::class, 'withdraw'])->name('go-live.withdraw');
        Route::get('/{step?}', [WizardController::class, 'show'])->name('show');
        Route::post('/{step}/skip', [WizardController::class, 'skip'])->name('skip');
        Route::delete('/{step}/skip', [WizardController::class, 'unskip'])->name('unskip');

        // Separate handlers preserve the existing settings action exports in Wayfinder.
        $unlocked = RequireUnlockedOnboardingStep::class;

        Route::put('/basics', [PropertySetupController::class, 'profile'])
            ->middleware(['can:settings.manage', $unlocked.':basics'])->name('basics.update');
        Route::put('/basics/settings', [PropertySetupController::class, 'settings'])
            ->middleware(['can:settings.manage', $unlocked.':basics'])->name('basics.settings.update');
        Route::put('/check-in-essentials', [PropertySetupController::class, 'settings'])
            ->middleware(['can:settings.manage', $unlocked.':check-in-essentials'])->name('check-in-essentials.update');
        Route::put('/check-in-essentials/registration-card', [PropertySetupController::class, 'registration'])
            ->middleware(['can:settings.manage', $unlocked.':check-in-essentials'])->name('check-in-essentials.registration-card.update');
        Route::post('/team', [PropertySetupController::class, 'inviteTeam'])
            ->middleware(['can:staff.manage', $unlocked.':team'])->name('team.store');
        Route::post('/room-types', [InventorySetupController::class, 'createRoomType'])
            ->middleware(['can:rooms.manage', $unlocked.':room-types'])->name('room-types.store');
        Route::put('/room-types/{roomType}', [InventorySetupController::class, 'updateRoomType'])
            ->middleware(['can:rooms.manage', $unlocked.':room-types'])->name('room-types.update');
        Route::post('/rooms', [InventorySetupController::class, 'createRoom'])
            ->middleware(['can:rooms.manage', $unlocked.':rooms'])->name('rooms.store');
        Route::put('/rooms/{room}', [InventorySetupController::class, 'updateRoom'])
            ->middleware(['can:rooms.manage', $unlocked.':rooms'])->name('rooms.update');
        Route::post('/taxes', [FinanceSetupController::class, 'createTax'])
            ->middleware(['can:settings.manage', $unlocked.':taxes'])->name('taxes.store');
        Route::put('/taxes/{tax}', [FinanceSetupController::class, 'updateTax'])
            ->middleware(['can:settings.manage', $unlocked.':taxes'])->name('taxes.update');
        Route::post('/payment-methods', [FinanceSetupController::class, 'createPaymentMethod'])
            ->middleware(['can:settings.manage', $unlocked.':payment-methods'])->name('payment-methods.store');
        Route::put('/payment-methods/{paymentMethod}', [FinanceSetupController::class, 'updatePaymentMethod'])
            ->middleware(['can:settings.manage', $unlocked.':payment-methods'])->name('payment-methods.update');
        Route::post('/companies', [CompanySetupController::class, 'store'])
            ->middleware(['can:company.manage', $unlocked.':companies'])->name('companies.store');
        Route::put('/companies/{company}', [CompanySetupController::class, 'update'])
            ->withoutScopedBindings()->middleware([EnsureCityLedgerScope::class, 'can:company.manage', $unlocked.':companies'])->name('companies.update');
        Route::post('/basic-rate/plans', [PricingSetupController::class, 'createRatePlan'])
            ->middleware(['can:settings.manage', $unlocked.':basic-rate'])->name('basic-rate.plans.store');
        Route::put('/basic-rate', [PricingSetupController::class, 'saveRates'])
            ->middleware(['can:rates.manage', $unlocked.':basic-rate'])->name('basic-rate.update');
        Route::post('/charge-items', [PricingSetupController::class, 'createChargeItem'])
            ->middleware(['can:settings.manage', $unlocked.':charge-items'])->name('charge-items.store');
        Route::put('/charge-items/{chargeItem}', [PricingSetupController::class, 'updateChargeItem'])
            ->middleware(['can:settings.manage', $unlocked.':charge-items'])->name('charge-items.update');
        Route::post('/discounts', [PricingSetupController::class, 'createDiscount'])
            ->middleware(['can:settings.manage', $unlocked.':discounts'])->name('discounts.store');
        Route::put('/discounts/{discount}', [PricingSetupController::class, 'updateDiscount'])
            ->middleware(['can:settings.manage', $unlocked.':discounts'])->name('discounts.update');
    });

Route::prefix('p/{property:code}/setup-recommendations')
    ->name('property.setup-recommendations.')
    ->middleware(['auth', 'property.access', 'can:access-property,property', 'verified', 'property.live', 'can:settings.manage'])
    ->group(function (): void {
        Route::get('/', [RecommendedSetupController::class, 'index'])->name('index');
        Route::post('/{item}/dismiss', [RecommendedSetupController::class, 'dismiss'])
            ->where('item', '[a-z:-]{1,64}')->name('dismiss');
    });
