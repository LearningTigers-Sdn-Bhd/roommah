<?php

declare(strict_types=1);

namespace App\Models\Rates;

use App\Enums\Catalogues\AgeBandPricing;
use App\Models\Property\PropertyAgeGroup;
use Carbon\CarbonImmutable;
use Database\Factories\Rates\RatePlanChildPriceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a per-guest rate plan charges for one property age group.
 *
 * @property int $id
 * @property int $rate_plan_id
 * @property int $property_age_group_id
 * @property AgeBandPricing $pricing
 * @property string|null $value
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read RatePlan $ratePlan
 * @property-read PropertyAgeGroup $ageGroup
 */
#[Fillable(['property_age_group_id', 'pricing', 'value'])]
final class RatePlanChildPrice extends Model
{
    /** @use HasFactory<RatePlanChildPriceFactory> */
    use HasFactory;

    /** @return BelongsTo<RatePlan, $this> */
    public function ratePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class);
    }

    /** @return BelongsTo<PropertyAgeGroup, $this> */
    public function ageGroup(): BelongsTo
    {
        return $this->belongsTo(PropertyAgeGroup::class, 'property_age_group_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rate_plan_id' => 'integer',
            'property_age_group_id' => 'integer',
            'pricing' => AgeBandPricing::class,
            'value' => 'decimal:2',
        ];
    }
}
