<?php

declare(strict_types=1);

namespace App\Models\Payments;

use App\Enums\Payments\PaymentPurpose;
use App\Enums\Payments\PaymentStatus;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\Payments\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Append-only payment or refund row linked to its folio ledger line.
 *
 * @property int $id
 * @property int $property_id
 * @property int $folio_id
 * @property int $payment_method_id
 * @property string $amount
 * @property PaymentPurpose $purpose
 * @property PaymentStatus $status
 * @property string|null $reference
 * @property CarbonImmutable $received_on
 * @property string|null $notes
 * @property int|null $refund_of_id
 * @property string|null $refund_reason
 * @property bool $voided
 * @property string|null $receipt_number
 * @property int $folio_line_id
 * @property int|null $surcharge_line_id
 * @property int|null $received_by
 * @property CarbonImmutable $received_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'folio_id', 'payment_method_id', 'amount', 'purpose', 'status', 'reference', 'received_on',
    'notes', 'refund_of_id', 'refund_reason', 'voided', 'receipt_number', 'folio_line_id',
    'surcharge_line_id', 'received_by', 'received_at',
])]
final class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'purpose' => PaymentPurpose::class,
            'status' => PaymentStatus::class,
            'voided' => 'boolean',
            'received_on' => 'date',
            'received_at' => 'datetime',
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
     * @return BelongsTo<PaymentMethod, $this>
     */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function refundOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'refund_of_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(self::class, 'refund_of_id');
    }

    /**
     * @return HasMany<GatewayRefundPart, $this>
     */
    public function gatewayRefundParts(): HasMany
    {
        return $this->hasMany(GatewayRefundPart::class);
    }

    /**
     * @return BelongsTo<FolioLine, $this>
     */
    public function folioLine(): BelongsTo
    {
        return $this->belongsTo(FolioLine::class);
    }

    /**
     * @return BelongsTo<FolioLine, $this>
     */
    public function surchargeLine(): BelongsTo
    {
        return $this->belongsTo(FolioLine::class, 'surcharge_line_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
