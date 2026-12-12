<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rates;

use App\Actions\Rates\SyncRatePlanRoomTypes;
use App\Data\Rates\RatePlanData;
use App\Data\Rates\RatePlanRoomTypeChoiceData;
use App\Data\Rates\RatePlanSwitchData;
use App\Enums\Rooms\SellUnit;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rates\SyncRatePlanRoomTypesRequest;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class RatePlanRoomTypeController extends Controller
{
    public function edit(Property $property, RatePlan $ratePlan): Response
    {
        $ratePlan->load(['roomTypes', 'parent', 'arrivalWeekdays']);

        $roomTypes = $property->roomTypes()
            ->active()
            ->ordered()
            ->get()
            ->map(static fn (RoomType $roomType): RatePlanRoomTypeChoiceData => RatePlanRoomTypeChoiceData::forPlan($roomType, $ratePlan))
            ->values()
            ->all();

        return Inertia::render('settings/rate-plans/room-types', [
            'ratePlan' => RatePlanData::fromModel($ratePlan),
            'ratePlanSwitch' => RatePlanSwitchData::forProperty($property),
            'roomTypes' => $roomTypes,
            'sellUnits' => SellUnit::options(),
        ]);
    }

    public function update(
        SyncRatePlanRoomTypesRequest $request,
        Property $property,
        RatePlan $ratePlan,
        SyncRatePlanRoomTypes $syncRatePlanRoomTypes,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $syncRatePlanRoomTypes($actor, $ratePlan, $request->roomTypeIds());
        Toast::success(__('Room types saved.'));

        return to_route('settings.rate-plans.room-types.edit', ['property' => $property->code, 'ratePlan' => $ratePlan->id]);
    }
}
