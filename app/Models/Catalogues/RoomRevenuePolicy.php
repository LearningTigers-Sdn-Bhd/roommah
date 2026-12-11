<?php

declare(strict_types=1);

namespace App\Models\Catalogues;

use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Catalogues\PolicyRateBasis;
use App\Enums\Catalogues\PolicyScope;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Models\Property\Property;
use Database\Factories\Catalogues\RoomRevenuePolicyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Charge rule and guest-facing text for no-show, cancellation, early departure or late check-out.
 *
 * @property int $id
 * @property int $property_id
 * @property SystemTransactionCode $code
 * @property PolicyChargeMode $charge_mode
 * @property string|null $amount
 * @property string|null $percent
 * @property PolicyRateBasis|null $percent_basis
 * @property PolicyScope $applies_to
 * @property bool $own_taxes
 * @property string $text_en
 * @property string $text_ms
 * @property-read Collection<int, RoomRevenuePolicyStep> $steps
 */
#[Fillable([
    'code',
    'charge_mode',
    'amount',
    'percent',
    'percent_basis',
    'applies_to',
    'own_taxes',
    'text_en',
    'text_ms',
])]
final class RoomRevenuePolicy extends Model
{
    /** @use HasFactory<RoomRevenuePolicyFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'code' => SystemTransactionCode::class,
            'charge_mode' => PolicyChargeMode::class,
            'amount' => 'decimal:2',
            'percent' => 'decimal:2',
            'percent_basis' => PolicyRateBasis::class,
            'applies_to' => PolicyScope::class,
            'own_taxes' => 'boolean',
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
     * @return HasMany<RoomRevenuePolicyStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(RoomRevenuePolicyStep::class)->orderByDesc('days_before');
    }
}
