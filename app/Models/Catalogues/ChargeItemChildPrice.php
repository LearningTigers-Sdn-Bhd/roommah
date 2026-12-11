<?php

declare(strict_types=1);

namespace App\Models\Catalogues;

use App\Enums\Catalogues\AgeBandPricing;
use App\Models\Property\PropertyAgeGroup;
use Database\Factories\Catalogues\ChargeItemChildPriceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $charge_item_id
 * @property int $property_age_group_id
 * @property AgeBandPricing $pricing
 * @property string|null $value
 */
#[Fillable(['property_age_group_id', 'pricing', 'value'])]
final class ChargeItemChildPrice extends Model
{
    /** @use HasFactory<ChargeItemChildPriceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pricing' => AgeBandPricing::class,
            'value' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<ChargeItem, $this>
     */
    public function chargeItem(): BelongsTo
    {
        return $this->belongsTo(ChargeItem::class);
    }

    /**
     * @return BelongsTo<PropertyAgeGroup, $this>
     */
    public function ageGroup(): BelongsTo
    {
        return $this->belongsTo(PropertyAgeGroup::class, 'property_age_group_id');
    }
}
