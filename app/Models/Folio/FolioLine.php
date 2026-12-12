<?php

declare(strict_types=1);

namespace App\Models\Folio;

use App\Enums\Catalogues\TransactionKind;
use App\Models\Catalogues\TransactionCode;
use App\Models\Payments\Payment;
use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\Folio\FolioLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One append-only line of the folio ledger. Amounts are signed: charges and taxes positive, payments negative.
 *
 * @property int $id
 * @property int $property_id
 * @property int $folio_id
 * @property int $transaction_code_id
 * @property string $posting_group
 * @property TransactionKind $kind
 * @property string $description
 * @property string|null $notes
 * @property int $quantity
 * @property string $unit_amount
 * @property string $amount
 * @property CarbonImmutable $posting_date
 * @property CarbonImmutable $service_date
 * @property string|null $source_type
 * @property int|null $source_id
 * @property int|null $parent_line_id
 * @property int|null $reversal_of_id
 * @property string|null $transfer_group_id
 * @property int|null $manual_batch_id
 * @property string $idempotency_key
 * @property int|null $user_id
 * @property CarbonImmutable|null $created_at
 */
#[Fillable([
    'property_id', 'folio_id', 'transaction_code_id', 'posting_group', 'kind', 'description', 'notes',
    'quantity', 'unit_amount', 'amount', 'posting_date', 'service_date', 'source_type', 'source_id',
    'parent_line_id', 'reversal_of_id', 'transfer_group_id', 'manual_batch_id', 'idempotency_key', 'user_id',
])]
final class FolioLine extends Model
{
    /** @use HasFactory<FolioLineFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => TransactionKind::class,
            'quantity' => 'integer',
            'unit_amount' => 'decimal:2',
            'amount' => 'decimal:2',
            'posting_date' => 'date',
            'service_date' => 'date',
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
     * @return BelongsTo<Folio, $this>
     */
    public function folio(): BelongsTo
    {
        return $this->belongsTo(Folio::class);
    }

    /**
     * @return BelongsTo<TransactionCode, $this>
     */
    public function transactionCode(): BelongsTo
    {
        return $this->belongsTo(TransactionCode::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_line_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_line_id');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    /**
     * @return HasOne<self, $this>
     */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasOne<Payment, $this>
     */
    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }
}
