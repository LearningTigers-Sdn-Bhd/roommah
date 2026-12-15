<?php

declare(strict_types=1);

namespace App\Models\Rates;

use App\Models\Property\PropertyAgeGroup;
use Database\Factories\Rates\PackagePriceChildAmountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A child's price for the stay on one package price row. It wins over the plan's child price for that age group.
 *
 * @property int $id
 * @property int $package_price_id
 * @property int $property_age_group_id
 * @property string $amount
 */
#[Fillable(['property_age_group_id', 'amount'])]
final class PackagePriceChildAmount extends Model
{
    /** @use HasFactory<PackagePriceChildAmountFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    /** @return BelongsTo<PackagePrice, $this> */
    public function packagePrice(): BelongsTo
    {
        return $this->belongsTo(PackagePrice::class);
    }

    /** @return BelongsTo<PropertyAgeGroup, $this> */
    public function ageGroup(): BelongsTo
    {
        return $this->belongsTo(PropertyAgeGroup::class, 'property_age_group_id');
    }
}
