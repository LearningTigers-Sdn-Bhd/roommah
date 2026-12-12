<?php

declare(strict_types=1);

namespace App\Models\Rates;

use Carbon\CarbonImmutable;
use Database\Factories\Rates\RateHourPriceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The price of a day-use block of hours on one daily rate.
 *
 * @property int $id
 * @property int $rate_id
 * @property int $hours
 * @property string $amount
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Rate $rate
 */
#[Fillable(['hours', 'amount'])]
final class RateHourPrice extends Model
{
    /** @use HasFactory<RateHourPriceFactory> */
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
            'hours' => 'integer',
            'amount' => 'decimal:2',
        ];
    }
}
