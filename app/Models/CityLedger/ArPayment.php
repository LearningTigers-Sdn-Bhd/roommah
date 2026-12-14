<?php

declare(strict_types=1);

namespace App\Models\CityLedger;

use App\Models\Catalogues\PaymentMethod;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\CityLedger\ArPaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Money a company paid into its city ledger account, with the shared receipt sequence. Never edited;
 * a mistaken payment is voided once, and its receipt number stays used.
 *
 * @property int $id
 * @property int $property_id
 * @property int $company_id
 * @property int $payment_method_id
 * @property string $amount
 * @property CarbonImmutable $posted_on
 * @property bool $auto_allocate
 * @property CarbonImmutable $received_on
 * @property string|null $reference
 * @property string|null $notes
 * @property string $receipt_number
 * @property string $idempotency_key
 * @property int|null $received_by
 * @property CarbonImmutable|null $voided_at
 * @property int|null $voided_by
 */
#[Fillable([
    'company_id', 'payment_method_id', 'amount', 'received_on', 'posted_on', 'auto_allocate', 'reference', 'notes',
    'receipt_number', 'idempotency_key', 'received_by',
])]
final class ArPayment extends Model
{
    /** @use HasFactory<ArPaymentFactory> */
    use HasFactory;

    protected $table = 'ar_payment_records';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'company_id' => 'integer',
            'payment_method_id' => 'integer',
            'amount' => 'decimal:2',
            'received_on' => 'immutable_date',
            'posted_on' => 'immutable_date',
            'auto_allocate' => 'boolean',
            'voided_at' => 'immutable_datetime',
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
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<PaymentMethod, $this>
     */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * @return HasMany<ArAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(ArAllocation::class);
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeNotVoided(Builder $query): void
    {
        $query->whereNull('voided_at');
    }
}
