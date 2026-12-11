<?php

declare(strict_types=1);

namespace App\Http\Controllers\Catalogues;

use App\Actions\Catalogues\CreateTax;
use App\Actions\Catalogues\UpdateTax;
use App\Data\Catalogues\TaxData;
use App\Enums\Catalogues\TaxRateType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogues\CatalogueRules;
use App\Http\Requests\Catalogues\TaxRequest;
use App\Models\Catalogues\Tax;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class TaxController extends Controller
{
    public function index(Property $property): Response
    {
        abort_if($property->settings === null, 404);

        $taxes = $property->taxes()
            ->with(['transactionCode', 'applicableTransactionCodes.chargeItem'])
            ->orderByDesc('enabled')
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        return Inertia::render('catalogues/taxes', [
            'taxes' => $taxes->map(static fn (Tax $tax): TaxData => TaxData::fromTax($tax))->all(),
            'rateTypes' => TaxRateType::options(),
            'currency' => $property->settings->currency,
            'currencyDecimals' => CatalogueRules::currencyDecimals($property),
        ]);
    }

    public function store(TaxRequest $request, Property $property, CreateTax $createTax): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $tax = $createTax($property, $actor, $request->toAttributes());
        Toast::success(__(':name created.', ['name' => $tax->name]));

        return to_route('catalogues.taxes.index', ['property' => $property->code]);
    }

    public function update(TaxRequest $request, Property $property, Tax $tax, UpdateTax $updateTax): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $updateTax($actor, $tax, $request->toAttributes());
        Toast::success(__(':name saved.', ['name' => $tax->name]));

        return to_route('catalogues.taxes.index', ['property' => $property->code]);
    }
}
