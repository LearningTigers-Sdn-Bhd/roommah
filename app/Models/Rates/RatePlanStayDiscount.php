<?php

declare(strict_types=1);

namespace App\Models\Rates;

use App\Enums\Rates\StayDiscountType;
use Carbon\CarbonImmutable;
use Database\Factories\Rates\RatePlanStayDiscountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Long-stay discount rule on a rate plan: "stay at least min_nights, get value off from from_night".
 *
 * @property int $id
 * @property int $rate_plan_id
 * @property int $min_nights
 * @property StayDiscountType $discount_type
 * @property string $value
 * @property bool $per_room
 * @property int $from_night
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read RatePlan $ratePlan
 */
#[Fillable(['min_nights', 'discount_type', 'value', 'per_room', 'from_night'])]
final class RatePlanStayDiscount extends Model
{
    /** @use HasFactory<RatePlanStayDiscountFactory> */
    use HasFactory;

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
            'min_nights' => 'integer',
            'discount_type' => StayDiscountType::class,
            'value' => 'decimal:2',
            'per_room' => 'boolean',
            'from_night' => 'integer',
        ];
    }
}
