<?php

declare(strict_types=1);

namespace App\Models\Rates;

use App\Models\Property\Property;
use App\Models\Rooms\RoomType;
use Carbon\CarbonImmutable;
use Database\Factories\Rates\RateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The price and selling restrictions of one property, rate plan, room type, and date.
 *
 * @property int $id
 * @property int $property_id
 * @property int $rate_plan_id
 * @property int $room_type_id
 * @property CarbonImmutable $date
 * @property string|null $amount
 * @property int|null $min_stay
 * @property int|null $max_stay
 * @property bool $closed_to_arrival
 * @property bool $closed_to_departure
 * @property bool $stop_sell
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Property $property
 * @property-read RatePlan $ratePlan
 * @property-read RoomType $roomType
 */
#[Fillable([
    'property_id',
    'rate_plan_id',
    'room_type_id',
    'date',
    'amount',
    'min_stay',
    'max_stay',
    'closed_to_arrival',
    'closed_to_departure',
    'stop_sell',
])]
final class Rate extends Model
{
    /** @use HasFactory<RateFactory> */
    use HasFactory;

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<RatePlan, $this> */
    public function ratePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class);
    }

    /** @return BelongsTo<RoomType, $this> */
    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    /** @return HasMany<RateOccupancyPrice, $this> */
    public function occupancyPrices(): HasMany
    {
        return $this->hasMany(RateOccupancyPrice::class);
    }

    /** @return HasMany<RateHourPrice, $this> */
    public function hourPrices(): HasMany
    {
        return $this->hasMany(RateHourPrice::class);
    }

    /**
     * Rates that carry a price: a nightly amount, or hour prices on a Day use plan.
     *
     * @param  Builder<Rate>  $query
     */
    public function scopePriced(Builder $query): void
    {
        $query->where(static fn (Builder $rates) => $rates
            ->whereNotNull('rates.amount')
            ->orWhereExists(static fn ($hours) => $hours
                ->selectRaw('1')
                ->from('rate_hour_prices')
                ->whereColumn('rate_hour_prices.rate_id', 'rates.id')));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'rate_plan_id' => 'integer',
            'room_type_id' => 'integer',
            'date' => 'immutable_date',
            'amount' => 'decimal:2',
            'min_stay' => 'integer',
            'max_stay' => 'integer',
            'closed_to_arrival' => 'boolean',
            'closed_to_departure' => 'boolean',
            'stop_sell' => 'boolean',
        ];
    }
}
