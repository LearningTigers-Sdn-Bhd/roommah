<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rates;

use App\Actions\Rates\CreateRatePlan;
use App\Actions\Rates\UpdateRatePlan;
use App\Data\Rates\NewRatePlanRoomTypeData;
use App\Data\Rates\RatePlanData;
use App\Data\Rates\RatePlanSwitchData;
use App\Enums\Rates\EarlyDeparturePolicy;
use App\Enums\Rates\PricingBasis;
use App\Enums\Rates\RateDerivation;
use App\Enums\Rates\RatePlanStatus;
use App\Enums\Rates\Weekday;
use App\Features\Packages;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rates\CreateRatePlanRequest;
use App\Http\Requests\Rates\UpdateRatePlanRequest;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Pennant\Feature;

final class RatePlanController extends Controller
{
    public function index(Property $property): Response
    {
        $ratePlans = $property->ratePlans()
            ->when(! Feature::for($property)->active(Packages::class), fn ($query) => $query->whereNull('fixed_nights'))
            ->with(['roomTypes', 'parent', 'arrivalWeekdays'])
            ->orderByRaw('archived_at IS NOT NULL')
            ->ordered()
            ->get()
            ->map(static fn (RatePlan $plan): RatePlanData => RatePlanData::fromModel($plan))
            ->values()
            ->all();

        $roomTypes = $property->roomTypes()
            ->active()
            ->ordered()
            ->get()
            ->map(static fn (RoomType $roomType): NewRatePlanRoomTypeData => NewRatePlanRoomTypeData::fromModel($roomType))
            ->values()
            ->all();

        return Inertia::render('settings/rate-plans/index', [
            'ratePlans' => $ratePlans,
            'statuses' => RatePlanStatus::options(),
            'pricingBases' => PricingBasis::options(PricingBasis::availableFor($property)),
            'derivations' => RateDerivation::options(),
            'roomTypes' => $roomTypes,
            'currency' => (string) ($property->settings()->value('currency') ?? 'MYR'),
        ]);
    }

    public function store(
        CreateRatePlanRequest $request,
        Property $property,
        CreateRatePlan $createRatePlan,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $ratePlan = $createRatePlan(
            $property,
            $actor,
            $request->ratePlanAttributes(),
            $request->roomTypeIds(),
        );

        Toast::success(__(':name created.', ['name' => $ratePlan->name]));

        return $request->roomTypeIds() === []
            ? to_route('settings.rate-plans.room-types.edit', ['property' => $property->code, 'ratePlan' => $ratePlan->id])
            : to_route('settings.rate-plans.edit', ['property' => $property->code, 'ratePlan' => $ratePlan->id]);
    }

    public function edit(Property $property, RatePlan $ratePlan): Response
    {
        $ratePlan->load(['roomTypes', 'parent', 'arrivalWeekdays']);

        $groupRateOptions = $property->ratePlans()
            ->active()
            ->whereKeyNot($ratePlan->id)
            ->whereNotNull('min_rooms')
            ->whereNotIn('pricing_basis', [PricingBasis::PerBed->value, PricingBasis::DayUse->value])
            ->ordered()
            ->get(['id', 'name', 'min_rooms'])
            ->map(static fn (RatePlan $plan): array => [
                'value' => (string) $plan->id,
                'label' => __(':name (from :count rooms)', ['name' => $plan->name, 'count' => $plan->min_rooms]),
            ])
            ->values()
            ->all();

        return Inertia::render('settings/rate-plans/edit', [
            'ratePlan' => RatePlanData::fromModel($ratePlan),
            'ratePlanSwitch' => RatePlanSwitchData::forProperty($property),
            'earlyDeparturePolicies' => EarlyDeparturePolicy::options(),
            'weekdays' => Weekday::options(),
            'groupRateOptions' => $groupRateOptions,
            'currency' => (string) ($property->settings()->value('currency') ?? 'MYR'),
        ]);
    }

    public function update(
        UpdateRatePlanRequest $request,
        Property $property,
        RatePlan $ratePlan,
        UpdateRatePlan $updateRatePlan,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $updateRatePlan($actor, $ratePlan, $request->validated());

        Toast::success(__(':name saved.', ['name' => $ratePlan->refresh()->name]));

        return to_route('settings.rate-plans.edit', ['property' => $property->code, 'ratePlan' => $ratePlan->id]);
    }
}
