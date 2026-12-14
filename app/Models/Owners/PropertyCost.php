<?php

declare(strict_types=1);

namespace App\Models\Owners;

use App\Enums\Owners\CostAllocation;
use App\Enums\Owners\CostRecurrence;
use App\Enums\Owners\CostScope;
use App\Enums\Owners\PropertyCostCategory;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\Owners\PropertyCostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A cost of running the property that the operator shares across its units. Archived, never deleted.
 *
 * @property int $id
 * @property int $property_id
 * @property string $name
 * @property PropertyCostCategory $category
 * @property string $amount
 * @property CostRecurrence $recurrence
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property CostScope $scope
 * @property CostAllocation $allocation
 * @property string|null $notes
 * @property int|null $created_by
 * @property CarbonImmutable|null $archived_at
 */
#[Fillable(['name', 'category', 'amount', 'recurrence', 'starts_on', 'ends_on', 'scope', 'allocation', 'notes'])]
final class PropertyCost extends Model
{
    /** @use HasFactory<PropertyCostFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsToMany<Room, $this>
     */
    public function rooms(): BelongsToMany
    {
        return $this->belongsToMany(Room::class, 'property_cost_rooms')->withPivot('property_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @param  Builder<PropertyCost>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * Costs that apply to the month. A one-off applies in its own month. A monthly cost applies from its first month
     * to its last, and is never prorated by its own dates.
     *
     * @param  Builder<PropertyCost>  $query
     */
    public function scopeAppliesToMonth(Builder $query, CarbonImmutable $month): void
    {
        $first = $month->startOfMonth()->toDateString();
        $last = $month->endOfMonth()->toDateString();

        $query->active()->where('starts_on', '<=', $last)
            ->where(fn (Builder $costs) => $costs
                ->where(fn (Builder $once) => $once->where('recurrence', CostRecurrence::Once->value)->where('starts_on', '>=', $first))
                ->orWhere(fn (Builder $monthly) => $monthly->where('recurrence', CostRecurrence::Monthly->value)
                    ->where(fn (Builder $ends) => $ends->whereNull('ends_on')->orWhere('ends_on', '>=', $first))));
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'category' => PropertyCostCategory::class,
            'amount' => 'decimal:2',
            'recurrence' => CostRecurrence::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'scope' => CostScope::class,
            'allocation' => CostAllocation::class,
            'archived_at' => 'immutable_datetime',
        ];
    }
}
