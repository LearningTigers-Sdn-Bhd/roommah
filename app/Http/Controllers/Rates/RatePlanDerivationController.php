<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rates;

use App\Actions\Rates\CreateDerivedRatePlan;
use App\Actions\Rates\SaveRatePlanDerivation;
use App\Data\Rates\RatePlanDerivationPreviewRowData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rates\CreateDerivedRatePlanRequest;
use App\Http\Requests\Rates\SaveRatePlanDerivationRequest;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\User;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Rates\DerivedRatePlans;
use App\Services\Rates\DerivedRatePreview;
use App\Support\Toast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

final class RatePlanDerivationController extends Controller
{
    public function storeDerived(
        CreateDerivedRatePlanRequest $request,
        Property $property,
        RatePlan $ratePlan,
        CreateDerivedRatePlan $createDerivedRatePlan,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $derived = $createDerivedRatePlan(
            $actor,
            $ratePlan,
            (string) $request->validated('name'),
            $request->derivation(),
            $request->signedValue(),
            $request->roomTypeIds(),
        );

        Toast::success(__(':name created.', ['name' => $derived->name]));

        return to_route('settings.rate-plans.index', ['property' => $property->code]);
    }

    public function previewDerived(
        SaveRatePlanDerivationRequest $request,
        Property $property,
        RatePlan $ratePlan,
        DerivedRatePreview $derivedRatePreview,
        PropertyToday $propertyToday,
    ): JsonResponse {
        abort_if($ratePlan->archived_at !== null || $ratePlan->parent_rate_plan_id !== null, 404);

        $derivation = $request->derivation();
        $signedValue = $request->signedValue();

        if ($derivation === null || $signedValue === null) {
            return response()->json([]);
        }

        $currency = (string) ($property->settings()->value('currency') ?? 'MYR');
        $rows = $derivedRatePreview->preview($ratePlan, $ratePlan, $derivation, $signedValue, $propertyToday->date($property), $currency);

        return response()->json(array_map(
            static fn (array $row): RatePlanDerivationPreviewRowData => new RatePlanDerivationPreviewRowData(
                $row['room_type_id'],
                $row['name'],
                $row['parent_amount'],
                $row['derived_amount'],
            ),
            $rows,
        ));
    }

    public function update(
        SaveRatePlanDerivationRequest $request,
        Property $property,
        RatePlan $ratePlan,
        SaveRatePlanDerivation $saveDerivation,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $saveDerivation($actor, $ratePlan, $request->parentId(), $request->derivation(), $request->signedValue());
        Toast::success(__('Derivation saved.'));

        return to_route('settings.rate-plans.pricing.edit', ['property' => $property->code, 'ratePlan' => $ratePlan->id]);
    }

    public function preview(
        SaveRatePlanDerivationRequest $request,
        Property $property,
        RatePlan $ratePlan,
        DerivedRatePlans $derivedRatePlans,
        DerivedRatePreview $derivedRatePreview,
        PropertyToday $propertyToday,
    ): JsonResponse {
        $parentId = $request->parentId();
        $derivation = $request->derivation();
        $signedValue = $request->signedValue();

        if ($parentId === null || $derivation === null || $signedValue === null) {
            return response()->json([]);
        }

        $parent = $derivedRatePlans->eligibleParents($ratePlan)->firstWhere('id', $parentId);
        abort_if($parent === null, 422, (string) __('The chosen parent plan is not eligible.'));

        $currency = (string) ($property->settings()->value('currency') ?? 'MYR');
        $rows = $derivedRatePreview->preview($ratePlan, $parent, $derivation, $signedValue, $propertyToday->date($property), $currency);

        return response()->json(array_map(
            static fn (array $row): RatePlanDerivationPreviewRowData => new RatePlanDerivationPreviewRowData(
                $row['room_type_id'],
                $row['name'],
                $row['parent_amount'],
                $row['derived_amount'],
            ),
            $rows,
        ));
    }
}
