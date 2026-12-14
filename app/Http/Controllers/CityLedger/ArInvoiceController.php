<?php

declare(strict_types=1);

namespace App\Http\Controllers\CityLedger;

use App\Enums\CityLedger\ArInvoiceStatus;
use App\Enums\CityLedger\ArInvoiceType;
use App\Http\Controllers\Controller;
use App\Http\Requests\CityLedger\ListFilterRequest;
use App\Models\CityLedger\ArInvoice;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\CityLedger\ArInvoiceDetail;
use App\Services\CityLedger\ArInvoiceDirectory;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The city ledger document list and one document page.
 */
final class ArInvoiceController extends Controller
{
    public function index(
        ListFilterRequest $request,
        Property $property,
        ArInvoiceDirectory $directory,
        PropertyBusinessDate $businessDate,
    ): Response {
        return Inertia::render('city-ledger/invoices/index', [
            'invoices' => $directory->forProperty(
                $property,
                $request->filter('search'),
                $request->filter('type'),
                $request->filter('status'),
                $businessDate->date($property),
            ),
            'types' => [
                ['value' => ArInvoiceType::Invoice->value, 'label' => ArInvoiceType::Invoice->label()],
                ['value' => ArInvoiceType::CreditNote->value, 'label' => ArInvoiceType::CreditNote->label()],
            ],
            'statuses' => [
                ['value' => ArInvoiceStatus::Open->value, 'label' => ArInvoiceStatus::Open->label()],
                ['value' => ArInvoiceStatus::Settled->value, 'label' => ArInvoiceStatus::Settled->label()],
                ['value' => ArInvoiceStatus::Void->value, 'label' => ArInvoiceStatus::Void->label()],
            ],
            'filters' => [
                'search' => $request->filter('search'),
                'type' => $request->filter('type'),
                'status' => $request->filter('status'),
            ],
            'currency' => (string) ($property->settings()->value('currency') ?? 'MYR'),
        ]);
    }

    public function show(
        Request $request,
        Property $property,
        ArInvoice $invoice,
        ArInvoiceDetail $detail,
        PropertyBusinessDate $businessDate,
    ): Response {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('city-ledger/invoices/show', [
            'invoice' => $detail->build($invoice, $businessDate->date($property)),
            'canCreditNote' => $user->can('city-ledger.credit-note'),
            'canVoidInvoice' => $user->can('city-ledger.invoice'),
            'canVoidCreditNote' => $user->can('city-ledger.credit-note'),
            'canReverseAllocations' => $user->can('city-ledger.allocate'),
            'openCreditDialog' => $request->boolean('credit'),
            'currency' => (string) ($property->settings()->value('currency') ?? 'MYR'),
        ]);
    }
}
