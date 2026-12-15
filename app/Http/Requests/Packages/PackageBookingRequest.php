<?php

declare(strict_types=1);

namespace App\Http\Requests\Packages;

use App\Features\Facilities;
use App\Models\Property\Property;
use App\Models\Rates\RatePlanActivity;
use Illuminate\Foundation\Http\FormRequest;
use Laravel\Pennant\Feature;

final class PackageBookingRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function booking(): array
    {
        $input = $this->validated();
        $property = $this->route('property');
        abort_unless($property instanceof Property, 404);

        // Freeze the default selection so a concurrent settings change cannot add unauthorized activities.
        $ids = $input['activity_ids'] ?? RatePlanActivity::query()
            ->where('property_id', $property->id)->where('rate_plan_id', $input['rate_plan_id'])
            ->where('is_default_selected', true)->pluck('id')->all();
        if ($ids !== []) {
            abort_unless(Feature::for($property)->active(Facilities::class), 404);
            abort_unless($this->user()?->can('facilities.book'), 403);
        }

        return [...$input, 'activity_ids' => $ids];
    }

    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'rate_plan_id' => 'required|integer|min:1',
            'arrival' => 'required|date_format:Y-m-d',
            'guest_id' => 'required|integer|min:1',
            'rooms' => 'required|array|list|min:1|max:30',
            'rooms.*' => 'array:room_type_id,adults,child_ages,partner_rooms',
            'rooms.*.room_type_id' => 'required|integer|min:1',
            'rooms.*.adults' => 'required|integer|between:1,99',
            'rooms.*.child_ages' => 'sometimes|array|list|max:30',
            'rooms.*.child_ages.*' => 'integer|between:0,17',
            'rooms.*.partner_rooms' => 'sometimes|array|max:30',
            'rooms.*.partner_rooms.*' => 'integer|min:1',
            'activity_ids' => 'sometimes|array|list|max:100',
            'activity_ids.*' => 'integer|distinct|min:1',
        ];
    }
}
