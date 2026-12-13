<?php

declare(strict_types=1);

namespace App\Http\Requests\FrontDesk;

use App\Enums\FrontDesk\OccupancyPosition;
use App\Enums\FrontDesk\TimelineOccupancyRows;
use App\Models\Property\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates property-level Timeline View display settings updates.
 */
final class UpdateTimelineSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('property');

        return [
            'occupancy_position' => ['required', 'string', Rule::in(array_map(static fn (OccupancyPosition $p): string => $p->value, OccupancyPosition::cases()))],
            'occupancy_rows' => ['required', 'string', Rule::in(array_map(static fn (TimelineOccupancyRows $r): string => $r->value, TimelineOccupancyRows::cases()))],
            'default_rate_plan_id' => [
                'nullable',
                'integer',
                Rule::exists('rate_plans', 'id')->where('property_id', $property->id)->whereNull('archived_at'),
            ],
        ];
    }
}
