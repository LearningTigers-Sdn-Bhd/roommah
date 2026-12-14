<?php

declare(strict_types=1);

namespace App\Models\CityLedger;

use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\CityLedger\ArAllocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Matches part of an AR payment to one invoice. Never edited; reversing it keeps the row and its reason.
 *
 * @property int $id
 * @property int $ar_payment_id
 * @property int $ar_invoice_id
 * @property string $amount
 * @property int|null $created_by
 * @property CarbonImmutable|null $reversed_at
 * @property int|null $reversed_by
 * @property string|null $reversal_reason
 */
#[Fillable(['ar_payment_id', 'ar_invoice_id', 'amount', 'created_by', 'reversed_at', 'reversed_by', 'reversal_reason'])]
final class ArAllocation extends Model
{
    /** @use HasFactory<ArAllocationFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'reversed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<ArPayment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(ArPayment::class, 'ar_payment_id');
    }

    /**
     * @return BelongsTo<ArInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(ArInvoice::class, 'ar_invoice_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('reversed_at');
    }
}
