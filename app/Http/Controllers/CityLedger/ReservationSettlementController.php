<?php

declare(strict_types=1);

namespace App\Http\Controllers\CityLedger;

use App\Actions\CityLedger\SettleToCityLedger;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\CityLedger\ArInvoiceRefusals;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Settles a company-paid folio to the city ledger and issues its invoice. Needs `city-ledger.invoice`.
 */
final class ReservationSettlementController extends Controller
{
    public function store(
        Request $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        SettleToCityLedger $settleToCityLedger,
        ArInvoiceRefusals $refusals,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $result = $settleToCityLedger($actor, $folio);

        if ($result->isRefused()) {
            return back()->withErrors(['folio' => $refusals->message((string) $result->refusal, $result->details)]);
        }

        Toast::success(__('Settled to the city ledger as invoice :number.', ['number' => (string) $result->invoice?->number]));

        if (! $actor->can(PermissionEnum::CompanyView->value)) {
            return back();
        }

        return to_route('finance.city-ledger.invoices.show', [
            'property' => $property->code,
            'invoice' => (int) $result->invoice?->id,
        ]);
    }
}
