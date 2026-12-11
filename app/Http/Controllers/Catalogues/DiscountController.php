<?php

declare(strict_types=1);

namespace App\Http\Controllers\Catalogues;

use App\Actions\Catalogues\CreateDiscount;
use App\Actions\Catalogues\ReorderDiscounts;
use App\Actions\Catalogues\UpdateDiscount;
use App\Data\Catalogues\DiscountData;
use App\Data\Catalogues\TransactionCodeOptionData;
use App\Enums\Catalogues\DiscountScope;
use App\Enums\Catalogues\DiscountType;
use App\Enums\Catalogues\TransactionKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogues\CatalogueRules;
use App\Http\Requests\Catalogues\DiscountRequest;
use App\Http\Requests\Catalogues\ReorderDiscountsRequest;
use App\Models\Catalogues\Discount;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class DiscountController extends Controller
{
    public function index(Property $property): Response
    {
        $discounts = $property->discounts()
            ->with(['transactionCode.versions.changedBy', 'selectedTransactionCodes'])
            ->orderByDesc('active')
            ->ordered()
            ->get();

        return Inertia::render('catalogues/discounts', [
            'discounts' => $discounts->map(static fn (Discount $discount): DiscountData => DiscountData::fromModel($discount))->all(),
            'types' => DiscountType::options(),
            'scopes' => DiscountScope::options(),
            'charges' => $property->transactionCodes()
                ->where('kind', TransactionKind::Charge)
                ->orderBy('code')
                ->get()
                ->map(static fn ($code): TransactionCodeOptionData => TransactionCodeOptionData::fromCode($code))->all(),
            'currency' => $property->settings()->value('currency'),
            'currencyDecimals' => CatalogueRules::currencyDecimals($property),
        ]);
    }

    public function store(
        DiscountRequest $request,
        Property $property,
        CreateDiscount $createDiscount,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();
        $createDiscount($property, $actor, $validated);
        Toast::success(__('Discount added.'));

        return to_route('catalogues.discounts.index', ['property' => $property->code]);
    }

    public function update(
        DiscountRequest $request,
        Property $property,
        Discount $discount,
        UpdateDiscount $updateDiscount,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();
        $updateDiscount($actor, $discount, $validated);
        Toast::success(__('Discount saved.'));

        return to_route('catalogues.discounts.index', ['property' => $property->code]);
    }

    public function reorder(
        ReorderDiscountsRequest $request,
        Property $property,
        ReorderDiscounts $reorderDiscounts,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $reorderDiscounts($property, $actor, $request->orderedIds());
        Toast::success(__('Discount order saved.'));

        return to_route('catalogues.discounts.index', ['property' => $property->code]);
    }
}
