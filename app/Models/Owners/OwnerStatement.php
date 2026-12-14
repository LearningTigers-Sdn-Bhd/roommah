<?php

declare(strict_types=1);

namespace App\Models\Owners;

use App\Enums\Owners\OwnerRevenueBase;
use App\Enums\Owners\OwnerStatementStatus;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Owners\StatementSnapshot;
use Carbon\CarbonImmutable;
use Database\Factories\Owners\OwnerStatementFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One issued revision of an owner's month. Created only by issuing. The figures and snapshot are frozen by the
 * database. Only the status moves on: issued, then superseded by the next revision or voided.
 *
 * @phpstan-import-type Snapshot from StatementSnapshot
 *
 * @property int $id
 * @property int $property_id
 * @property int $unit_owner_id
 * @property CarbonImmutable $month
 * @property int $revision
 * @property OwnerStatementStatus $status
 * @property OwnerRevenueBase $revenue_base
 * @property string $total_revenue
 * @property string $total_costs
 * @property string $total_net
 * @property string $owner_amount
 * @property string $operator_amount
 * @property string $currency
 * @property Snapshot $snapshot
 * @property CarbonImmutable $issued_at
 * @property int $issued_by
 * @property CarbonImmutable|null $superseded_at
 * @property CarbonImmutable|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 */
final class OwnerStatement extends Model
{
    /** @use HasFactory<OwnerStatementFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<UnitOwner, $this>
     */
    public function unitOwner(): BelongsTo
    {
        return $this->belongsTo(UnitOwner::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /**
     * @param  Builder<OwnerStatement>  $query
     */
    public function scopeIssued(Builder $query): void
    {
        $query->where('status', OwnerStatementStatus::Issued->value);
    }

    /**
     * @param  Builder<OwnerStatement>  $query
     */
    public function scopeForMonth(Builder $query, CarbonImmutable $month): void
    {
        $query->where('month', $month->startOfMonth()->toDateString());
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'unit_owner_id' => 'integer',
            'month' => 'immutable_date',
            'revision' => 'integer',
            'status' => OwnerStatementStatus::class,
            'revenue_base' => OwnerRevenueBase::class,
            'total_revenue' => 'decimal:2',
            'total_costs' => 'decimal:2',
            'total_net' => 'decimal:2',
            'owner_amount' => 'decimal:2',
            'operator_amount' => 'decimal:2',
            'snapshot' => 'array',
            'issued_at' => 'immutable_datetime',
            'superseded_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
        ];
    }
}
