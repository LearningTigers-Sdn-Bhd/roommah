<?php

declare(strict_types=1);

namespace App\Http\Controllers\Catalogues;

use App\Actions\Catalogues\CreateChargeItem;
use App\Actions\Catalogues\ReorderChargeItems;
use App\Actions\Catalogues\UpdateChargeItem;
use App\Data\Catalogues\ChargeItemData;
use App\Data\Catalogues\TaxOptionData;
use App\Data\Property\PropertyAgeGroupData;
use App\Enums\Catalogues\ChargingUnit;
use App\Enums\Catalogues\TransactionCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogues\CatalogueRules;
use App\Http\Requests\Catalogues\ReorderChargeItemsRequest;
use App\Http\Requests\Catalogues\StoreChargeItemRequest;
use App\Http\Requests\Catalogues\UpdateChargeItemRequest;
use App\Models\Catalogues\ChargeItem;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class ChargeItemController extends Controller
{
    public function index(Property $property): Response
    {
        $items = $property->chargeItems()->catalogueManaged()
            ->with([
                'transactionCode.versions.changedBy',
                'childPrices.ageGroup',
                'taxes',
            ])
            ->orderByDesc('active')
            ->ordered()
            ->get();

        return Inertia::render('catalogues/charge-items', [
            'items' => $items->map(static fn (ChargeItem $item): ChargeItemData => ChargeItemData::fromItem($item))->all(),
            'ageGroups' => $property->ageGroups()->orderBy('min_age')->get()
                ->map(static fn ($group): PropertyAgeGroupData => PropertyAgeGroupData::fromAgeGroup($group))->all(),
            'units' => ChargingUnit::options(),
            'categories' => TransactionCategory::chargeItemOptions(),
            'taxOptions' => $property->taxes()->orderBy('name')->get()
                ->map(static fn ($tax): TaxOptionData => TaxOptionData::fromTax($tax))->all(),
            'currency' => $property->settings()->value('currency'),
            'currencyDecimals' => CatalogueRules::currencyDecimals($property),
        ]);
    }

    public function store(
        StoreChargeItemRequest $request,
        Property $property,
        CreateChargeItem $createChargeItem,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{name: string, code: string, category: TransactionCategory} $validated */
        $validated = $request->validated();

        $createChargeItem($property, $actor, $validated);
        Toast::success(__('Charge item added.'));

        return to_route('catalogues.charge-items.index', ['property' => $property->code]);
    }

    public function update(
        UpdateChargeItemRequest $request,
        Property $property,
        ChargeItem $chargeItem,
        UpdateChargeItem $updateChargeItem,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $updateChargeItem($actor, $chargeItem, $validated);
        Toast::success(__('Charge item saved.'));

        return to_route('catalogues.charge-items.index', ['property' => $property->code]);
    }

    public function reorder(
        ReorderChargeItemsRequest $request,
        Property $property,
        ReorderChargeItems $reorderChargeItems,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{charge_item_ids: list<int>} $validated */
        $validated = $request->validated();

        $reorderChargeItems($property, $actor, array_map('intval', $validated['charge_item_ids']));
        Toast::success(__('Charge item order saved.'));

        return to_route('catalogues.charge-items.index', ['property' => $property->code]);
    }
}
