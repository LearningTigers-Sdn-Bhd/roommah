<?php

declare(strict_types=1);

namespace App\Models\Rates;

use App\Enums\Rates\Weekday;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A weekday a rate plan can start on. A plan with no rows can start on any day.
 *
 * @property int $id
 * @property int $rate_plan_id
 * @property Weekday $weekday
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read RatePlan $ratePlan
 */
#[Fillable(['weekday'])]
final class RatePlanArrivalWeekday extends Model
{
    /** @return BelongsTo<RatePlan, $this> */
    public function ratePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rate_plan_id' => 'integer',
            'weekday' => Weekday::class,
        ];
    }
}
