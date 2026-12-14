<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\CityLedger\PaymentProof;
use App\Services\CityLedger\CityLedgerFolioLock;
use App\Services\CityLedger\CityLedgerReservationInvoiceLookup;
use App\Services\CityLedger\CompanyCreditLimit;
use App\Services\CityLedger\CompanySettlement;
use App\Services\Companies\Contracts\CreditLimitCheck;
use App\Services\Folio\Contracts\CityLedgerSettlement;
use App\Services\Folio\Contracts\FolioLock;
use App\Services\Folio\Contracts\ReservationInvoiceLookup;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the city ledger answers into the contracts owned by the lower modules.
 */
final class CityLedgerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CityLedgerSettlement::class, CompanySettlement::class);
        $this->app->bind(CreditLimitCheck::class, CompanyCreditLimit::class);
        $this->app->bind(FolioLock::class, CityLedgerFolioLock::class);
        $this->app->bind(ReservationInvoiceLookup::class, CityLedgerReservationInvoiceLookup::class);
    }

    public function boot(): void
    {
        Route::patterns(array_fill_keys(['allocation', 'company', 'invoice', 'proof'], '[0-9]{1,18}'));

        Relation::morphMap([
            'payment_proof' => PaymentProof::class,
        ]);
    }
}
