<?php

declare(strict_types=1);

namespace App\Models\Catalogues;

use App\Models\Property\Property;
use Database\Factories\Catalogues\RoomRevenuePolicyStepFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One charge tier of a paid cancellation policy: "days_before or more days before arrival -> charge".
 *
 * @property int $id
 * @property int $property_id
 * @property int $room_revenue_policy_id
 * @property int $days_before
 * @property string|null $amount
 * @property string|null $percent
 */
#[Fillable(['property_id', 'days_before', 'amount', 'percent'])]
final class RoomRevenuePolicyStep extends Model
{
    /** @use HasFactory<RoomRevenuePolicyStepFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'days_before' => 'integer',
            'amount' => 'decimal:2',
            'percent' => 'decimal:2',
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
     * @return BelongsTo<RoomRevenuePolicy, $this>
     */
    public function policy(): BelongsTo
    {
        return $this->belongsTo(RoomRevenuePolicy::class, 'room_revenue_policy_id');
    }
}
