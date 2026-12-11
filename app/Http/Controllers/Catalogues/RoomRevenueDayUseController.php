<?php

declare(strict_types=1);

namespace App\Http\Controllers\Catalogues;

use App\Actions\Catalogues\UpdateDayUseTaxes;
use App\Data\Catalogues\RoomRevenuePreviewData;
use App\Data\Catalogues\TaxOptionData;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogues\CatalogueRules;
use App\Http\Requests\Catalogues\RoomRevenueTaxesRequest;
use App\Models\Catalogues\Tax;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Catalogues\RoomRevenuePreview;
use App\Support\Toast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class RoomRevenueDayUseController extends Controller
{
    public function show(Property $property, RoomRevenuePreview $roomRevenuePreview): Response
    {
        abort_if($property->settings === null, 404);

        $dayUse = $property->transactionCodes()
            ->where('system_key', SystemTransactionCode::DayUseRevenue->value)
            ->with('applicableTaxes')
            ->first();

        if ($dayUse === null) {
            throw ActionRefused::because(
                __('The Day use transaction code is missing for this property. Run catalogue seeding and try again.'),
                'transaction_code_missing',
            );
        }

        $taxes = $property->taxes()
            ->orderByDesc('enabled')
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $taxIds = array_values($dayUse->applicableTaxes
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->sort()
            ->all());

        return Inertia::render('catalogues/room-revenue/day-use', [
            'taxes' => $taxes->map(static fn (Tax $tax): TaxOptionData => TaxOptionData::fromTax($tax))->all(),
            'taxIds' => $taxIds,
            'preview' => RoomRevenuePreviewData::fromCalculation(
                $roomRevenuePreview->calculateTaxes($property, $taxes->whereIn('id', $taxIds)->values()),
            ),
            'currency' => $property->settings->currency,
            'currencyDecimals' => CatalogueRules::currencyDecimals($property),
        ]);
    }

    public function preview(RoomRevenueTaxesRequest $request, Property $property, RoomRevenuePreview $roomRevenuePreview): JsonResponse
    {
        abort_if($property->settings === null, 404);

        return response()->json(
            RoomRevenuePreviewData::fromCalculation($roomRevenuePreview->calculate($property, $request->taxIds())),
        );
    }

    public function update(
        RoomRevenueTaxesRequest $request,
        Property $property,
        UpdateDayUseTaxes $updateDayUseTaxes,
    ): RedirectResponse {
        abort_if($property->settings === null, 404);

        /** @var User $actor */
        $actor = $request->user();
        $updateDayUseTaxes($property, $actor, $request->taxIds());
        Toast::success(__('Day use taxes saved.'));

        return to_route('catalogues.room-revenue.day-use.show', ['property' => $property->code]);
    }
}
