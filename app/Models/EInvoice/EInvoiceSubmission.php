<?php

declare(strict_types=1);

namespace App\Models\EInvoice;

use App\Enums\EInvoice\EInvoiceScope;
use App\Enums\EInvoice\EInvoiceStatus;
use App\Enums\EInvoice\EInvoiceType;
use App\Models\CityLedger\ArInvoice;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $property_id
 * @property CarbonImmutable|null $send_started_at
 * @property EInvoiceScope $scope
 * @property EInvoiceType $type
 * @property EInvoiceStatus $status
 * @property string $submission_key
 * @property string $document_number
 * @property int|null $folio_id
 * @property string|null $lhdn_uuid
 * @property string|null $lhdn_submission_uid
 * @property string $document_hash
 * @property string $total_amount
 * @property string $tax_amount
 * @property string $currency
 * @property array<string, mixed> $document_snapshot
 * @property array<string, mixed>|null $buyer_snapshot
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $validated_at
 * @property CarbonImmutable|null $cancelled_at
 */
#[Fillable([
    'property_id', 'scope', 'type', 'status', 'submission_key', 'document_number', 'folio_id', 'company_id',
    'original_submission_id', 'ar_invoice_id', 'created_by', 'lhdn_uuid', 'lhdn_submission_uid', 'document_hash', 'total_amount',
    'tax_amount', 'currency', 'document_snapshot', 'buyer_snapshot', 'rejection_reasons', 'failure_reason', 'sent_at',
    'validated_at', 'cancelled_at', 'cancelled_by', 'cancel_reason', 'last_checked_at', 'send_started_at',
])]
#[Hidden(['document_snapshot', 'buyer_snapshot', 'rejection_reasons'])]
final class EInvoiceSubmission extends Model
{
    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<Folio, $this> */
    public function folio(): BelongsTo
    {
        return $this->belongsTo(Folio::class);
    }

    /** @return BelongsTo<ArInvoice, $this> */
    public function arInvoice(): BelongsTo
    {
        return $this->belongsTo(ArInvoice::class, 'ar_invoice_id');
    }

    /** @return BelongsTo<self, $this> */
    public function original(): BelongsTo
    {
        return $this->belongsTo(self::class, 'original_submission_id');
    }

    /**
     * The fields a webhook may carry: numbers and statuses only. No buyer details, and no LHDN reasons, which can name a person.
     *
     * @return array<string, mixed>
     */
    public function webhookData(): array
    {
        return [
            'submission_id' => $this->id,
            'scope' => $this->scope->value,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'document_number' => $this->document_number,
            'lhdn_uuid' => $this->lhdn_uuid,
            'total_amount' => (string) $this->total_amount,
            'currency' => $this->currency,
        ];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'scope' => EInvoiceScope::class,
            'type' => EInvoiceType::class,
            'status' => EInvoiceStatus::class,
            'total_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'document_snapshot' => 'array',
            'buyer_snapshot' => 'array',
            'rejection_reasons' => 'array',
            'sent_at' => 'immutable_datetime',
            'send_started_at' => 'immutable_datetime',
            'validated_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'last_checked_at' => 'immutable_datetime',
        ];
    }
}
