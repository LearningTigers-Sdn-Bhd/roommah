<?php

declare(strict_types=1);

namespace App\Models\FrontDesk;

use App\Enums\FrontDesk\OccupancyPosition;
use App\Enums\FrontDesk\TimelineOccupancyRows;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Property-scoped Timeline View display settings (occupancy rows/position and default rate plan).
 *
 * @property int $id
 * @property int $property_id
 * @property OccupancyPosition $occupancy_position
 * @property TimelineOccupancyRows $occupancy_rows
 * @property int|null $default_rate_plan_id
 */
#[Fillable(['property_id', 'occupancy_position', 'occupancy_rows', 'default_rate_plan_id'])]
final class TimelineSetting extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occupancy_position' => OccupancyPosition::class,
            'occupancy_rows' => TimelineOccupancyRows::class,
        ];
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<RatePlan, $this>
     */
    public function defaultRatePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class, 'default_rate_plan_id');
    }

    /**
     * Returns the saved setting for a property or an unsaved defaults instance (no write-on-GET).
     */
    public static function forProperty(Property $property): self
    {
        $saved = self::query()->where('property_id', $property->id)->first();

        if ($saved !== null) {
            return $saved;
        }

        return new self([
            'property_id' => $property->id,
            'occupancy_position' => OccupancyPosition::Bottom,
            'occupancy_rows' => TimelineOccupancyRows::Split,
            'default_rate_plan_id' => null,
        ]);
    }

    /**
     * @return array{occupancy_position: string, occupancy_rows: string, default_rate_plan_id: int|null}
     */
    public function toContract(): array
    {
        return [
            'occupancy_position' => $this->occupancy_position->value,
            'occupancy_rows' => $this->occupancy_rows->value,
            'default_rate_plan_id' => $this->default_rate_plan_id,
        ];
    }
}
