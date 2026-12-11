<?php

declare(strict_types=1);

namespace App\Http\Controllers\Catalogues;

use App\Actions\Catalogues\SaveRoomRevenuePolicy;
use App\Data\Catalogues\RoomRevenuePolicyData;
use App\Data\Catalogues\TaxOptionData;
use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Catalogues\PolicyRateBasis;
use App\Enums\Catalogues\PolicyTab;
use App\Enums\Property\Locale;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogues\CatalogueRules;
use App\Http\Requests\Catalogues\RoomRevenuePolicyRequest;
use App\Models\Catalogues\Tax;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Catalogues\CancellationSteps;
use App\Services\Catalogues\RoomRevenuePolicyPreview;
use App\Services\Catalogues\RoomRevenueTaxIds;
use App\Support\Toast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class RoomRevenuePolicyController extends Controller
{
    public function show(
        Property $property,
        PolicyTab $tab,
        RoomRevenuePolicyPreview $preview,
        RoomRevenueTaxIds $roomRevenueTaxIds,
        CancellationSteps $cancellationSteps,
    ): Response {
        abort_if($property->settings === null, 404);

        $policy = $property->roomRevenuePolicies()
            ->where('code', $tab->code()->value)
            ->with('steps')
            ->first();

        if ($policy === null) {
            throw ActionRefused::because(
                __('The :policy policy is missing for this property. Run catalogue seeding and try again.', ['policy' => $tab->label()]),
                'policy_missing',
            );
        }

        if (! $property->transactionCodes()->where('system_key', $tab->code()->value)->exists()) {
            throw ActionRefused::because(
                __('The :policy transaction code is missing for this property. Run catalogue seeding and try again.', ['policy' => $tab->label()]),
                'transaction_code_missing',
            );
        }

        $taxes = $property->taxes()
            ->orderByDesc('enabled')
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $roomTaxIds = $roomRevenueTaxIds->forRoom($property);
        $policyTaxIds = $policy->own_taxes
            ? $roomRevenueTaxIds->linkedTo($property, $policy->code)
            : $roomTaxIds;

        return Inertia::render('catalogues/room-revenue/policy', [
            'tab' => $tab->value,
            'policy' => RoomRevenuePolicyData::fromModel($policy, $policyTaxIds, $cancellationSteps->of($policy)),
            'roomTaxIds' => $roomTaxIds,
            'taxes' => $taxes->map(static fn (Tax $tax): TaxOptionData => TaxOptionData::fromTax($tax))->all(),
            'preview' => $preview->calculate($property, $policy, $policyTaxIds, $taxes),
            'currency' => $property->settings->currency,
            'currencyDecimals' => CatalogueRules::currencyDecimals($property),
            'chargeModes' => PolicyChargeMode::options(),
            'rateBases' => PolicyRateBasis::options(),
            'scopes' => $tab->scopeOptions(),
            'locales' => array_map(
                static fn (Locale $locale): array => ['value' => $locale->value, 'label' => $locale->label()],
                Locale::cases(),
            ),
        ]);
    }

    public function preview(
        RoomRevenuePolicyRequest $request,
        Property $property,
        PolicyTab $tab,
        RoomRevenuePolicyPreview $preview,
    ): JsonResponse {
        abort_if($property->settings === null, 404);

        return response()->json($preview->calculate($property, $request->unsavedPolicy(), $request->ownTaxIds()));
    }

    public function update(
        RoomRevenuePolicyRequest $request,
        Property $property,
        PolicyTab $tab,
        SaveRoomRevenuePolicy $saveRoomRevenuePolicy,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $saveRoomRevenuePolicy($property, $actor, $tab->code(), $request->validated());
        Toast::success(__(':policy policy saved.', ['policy' => $tab->label()]));

        return to_route('catalogues.room-revenue.policies.show', ['property' => $property->code, 'tab' => $tab->value]);
    }
}
