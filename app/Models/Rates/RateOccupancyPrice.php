<?php

declare(strict_types=1);

namespace App\Models\Rates;

use Carbon\CarbonImmutable;
use Database\Factories\Rates\RateOccupancyPriceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An explicit price for a specific adult count on one daily rate.
 *
 * @property int $id
 * @property int $rate_id
 * @property int $adults
 * @property string $amount
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Rate $rate
 */
#[Fillable(['adults', 'amount'])]
final class RateOccupancyPrice extends Model
{
    /** @use HasFactory<RateOccupancyPriceFactory> */
    use HasFactory;

    /** @return BelongsTo<Rate, $this> */
    public function rate(): BelongsTo
    {
        return $this->belongsTo(Rate::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rate_id' => 'integer',
            'adults' => 'integer',
            'amount' => 'decimal:2',
        ];
    }
}
