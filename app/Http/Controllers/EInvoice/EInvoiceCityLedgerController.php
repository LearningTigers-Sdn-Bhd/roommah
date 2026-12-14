<?php

declare(strict_types=1);

namespace App\Http\Controllers\EInvoice;

use App\Actions\EInvoice\SubmitCityLedgerEInvoice;
use App\Http\Controllers\Controller;
use App\Models\CityLedger\ArInvoice;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class EInvoiceCityLedgerController extends Controller
{
    public function store(Request $request, Property $property, string $arInvoice, SubmitCityLedgerEInvoice $submit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $invoice = ArInvoice::query()->where('property_id', $property->id)
            ->whereKey(filter_var($arInvoice, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0)->firstOrFail();
        $record = $submit($actor, $property, $invoice);
        Toast::success(__('City ledger e-invoice sent to LHDN. Its status is :status.', ['status' => $record->status->value]));

        return to_route('finance.e-invoices.show', [$property, $record->id]);
    }
}
