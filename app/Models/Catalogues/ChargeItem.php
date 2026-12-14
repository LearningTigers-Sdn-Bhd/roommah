<?php

declare(strict_types=1);

namespace App\Models\Catalogues;

use App\Enums\Catalogues\ChargingUnit;
use App\Enums\Catalogues\TransactionCategory;
use App\Models\Property\Property;
use Database\Factories\Catalogues\ChargeItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something staff can post to a folio, with its own charge code.
 *
 * @property int $id
 * @property int $property_id
 * @property int $transaction_code_id
 * @property string $name
 * @property string|null $description
 * @property string|null $default_amount
 * @property ChargingUnit $charging_unit
 * @property bool $allow_override
 * @property bool $auto_add
 * @property bool $auto_add_channels
 * @property bool $housekeeping_item
 * @property bool $needs_child_price_review
 * @property int $position
 * @property bool $active
 */
#[Fillable([
    'name', 'description', 'default_amount', 'charging_unit', 'allow_override', 'auto_add',
    'auto_add_channels', 'housekeeping_item', 'needs_child_price_review', 'position', 'active',
])]
final class ChargeItem extends Model
{
    /** @use HasFactory<ChargeItemFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_amount' => 'decimal:2',
            'charging_unit' => ChargingUnit::class,
            'allow_override' => 'boolean',
            'auto_add' => 'boolean',
            'auto_add_channels' => 'boolean',
            'housekeeping_item' => 'boolean',
            'needs_child_price_review' => 'boolean',
            'position' => 'integer',
            'active' => 'boolean',
        ];
    }

    /** @param Builder<ChargeItem> $query */
    public function scopeCatalogueManaged(Builder $query): void
    {
        $query->whereHas('transactionCode', fn (Builder $codes) => $codes->where('category', '!=', TransactionCategory::Facility));
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<TransactionCode, $this>
     */
    public function transactionCode(): BelongsTo
    {
        return $this->belongsTo(TransactionCode::class);
    }

    /**
     * @return HasMany<ChargeItemChildPrice, $this>
     */
    public function childPrices(): HasMany
    {
        return $this->hasMany(ChargeItemChildPrice::class);
    }

    /**
     * @return BelongsToMany<Tax, $this>
     */
    public function taxes(): BelongsToMany
    {
        return $this->belongsToMany(Tax::class, 'tax_transaction_code', 'transaction_code_id', 'tax_id', 'transaction_code_id');
    }

    /**
     * @param  Builder<ChargeItem>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }

    /**
     * @param  Builder<ChargeItem>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }
}
