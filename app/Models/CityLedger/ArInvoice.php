<?php

declare(strict_types=1);

namespace App\Models\CityLedger;

use App\Enums\CityLedger\ArInvoiceStatus;
use App\Enums\CityLedger\ArInvoiceType;
use App\Models\Companies\Company;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\CityLedger\ArInvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An issued city ledger document: an invoice for a settled folio, or a linked negative credit note.
 * Amounts are signed and frozen; a correction is a new document.
 *
 * @property int $id
 * @property int $property_id
 * @property int $company_id
 * @property int|null $folio_id
 * @property int|null $credit_for_invoice_id
 * @property ArInvoiceType $type
 * @property string $number
 * @property CarbonImmutable $issued_on
 * @property CarbonImmutable|null $due_on
 * @property string $amount
 * @property string|null $reason
 * @property ArInvoiceStatus $status
 * @property int|null $created_by
 * @property array{property_name?: string, property_address?: string, company?: array<string, mixed>, lines?: list<array{description: string, amount: string}>, paid?: list<array{date: string, description: string, amount: string}>} $document
 */
#[Fillable([
    'company_id', 'folio_id', 'credit_for_invoice_id', 'type', 'number', 'issued_on', 'due_on',
    'amount', 'reason', 'created_by', 'document',
])]
final class ArInvoice extends Model
{
    /** @use HasFactory<ArInvoiceFactory> */
    use HasFactory;

    protected $table = 'ar_invoice_records';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'company_id' => 'integer',
            'folio_id' => 'integer',
            'credit_for_invoice_id' => 'integer',
            'type' => ArInvoiceType::class,
            'status' => ArInvoiceStatus::class,
            'issued_on' => 'immutable_date',
            'due_on' => 'immutable_date',
            'amount' => 'decimal:2',
            'document' => 'array',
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
     * @return BelongsTo<Folio, $this>
     */
    public function folio(): BelongsTo
    {
        return $this->belongsTo(Folio::class);
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(self::class, 'credit_for_invoice_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(self::class, 'credit_for_invoice_id');
    }

    /**
     * @return HasMany<ArAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(ArAllocation::class);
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
    public function scopeNotVoid(Builder $query): void
    {
        $query->where('status', '<>', ArInvoiceStatus::Void->value);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeInvoices(Builder $query): void
    {
        $query->where('type', ArInvoiceType::Invoice->value);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOverdue(Builder $query, CarbonImmutable $businessDate): void
    {
        $query->where('status', ArInvoiceStatus::Open->value)
            ->whereNotNull('due_on')
            ->whereDate('due_on', '<', $businessDate->toDateString());
    }

    public function isCreditNote(): bool
    {
        return $this->type === ArInvoiceType::CreditNote;
    }
}
