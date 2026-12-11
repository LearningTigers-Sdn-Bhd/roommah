<?php

declare(strict_types=1);

namespace App\Models\Catalogues;

use App\Enums\Catalogues\DiscountScope;
use App\Enums\Catalogues\DiscountType;
use App\Models\Property\Property;
use Database\Factories\Catalogues\DiscountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A predefined discount and the adjustment transaction code it owns.
 *
 * @property int $id
 * @property int $property_id
 * @property int $transaction_code_id
 * @property string $name
 * @property DiscountType $type
 * @property string|null $value
 * @property bool $allow_override
 * @property DiscountScope $scope
 * @property int $position
 * @property bool $active
 */
#[Fillable(['name', 'type', 'value', 'allow_override', 'scope', 'position', 'active'])]
final class Discount extends Model
{
    /** @use HasFactory<DiscountFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => DiscountType::class,
            'value' => 'decimal:2',
            'allow_override' => 'boolean',
            'scope' => DiscountScope::class,
            'active' => 'boolean',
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
     * @return BelongsTo<TransactionCode, $this>
     */
    public function transactionCode(): BelongsTo
    {
        return $this->belongsTo(TransactionCode::class);
    }

    /**
     * @return BelongsToMany<TransactionCode, $this>
     */
    public function selectedTransactionCodes(): BelongsToMany
    {
        return $this->belongsToMany(TransactionCode::class, 'discount_transaction_code', 'discount_id', 'transaction_code_id');
    }

    /**
     * @param  Builder<Discount>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }

    /**
     * @param  Builder<Discount>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }
}
