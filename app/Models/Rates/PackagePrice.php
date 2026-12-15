<?php

declare(strict_types=1);

namespace App\Models\Rates;

use App\Models\Rooms\RoomType;
use Carbon\CarbonImmutable;
use Database\Factories\Rates\PackagePriceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One stay price of a package for an arrival period and a room type, optionally for a party size. A day package has no room type.
 *
 * @property int $id
 * @property int $property_id
 * @property int $rate_plan_id
 * @property int|null $room_type_id
 * @property CarbonImmutable $arrival_from
 * @property CarbonImmutable $arrival_to
 * @property int|null $min_pax
 * @property int|null $max_pax
 * @property int|null $min_guests
 * @property string $amount
 */
#[Fillable(['room_type_id', 'arrival_from', 'arrival_to', 'min_pax', 'max_pax', 'min_guests', 'amount'])]
final class PackagePrice extends Model
{
    /** @use HasFactory<PackagePriceFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['arrival_from' => 'immutable_date', 'arrival_to' => 'immutable_date', 'amount' => 'decimal:2'];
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

    /** @return HasMany<PackagePriceChildAmount, $this> */
    public function childAmounts(): HasMany
    {
        return $this->hasMany(PackagePriceChildAmount::class);
    }
}
