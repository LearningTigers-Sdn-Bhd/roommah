<?php

declare(strict_types=1);

namespace App\Models\CityLedger;

use App\Enums\CityLedger\PaymentProofStatus;
use App\Models\Catalogues\PropertyBankAccount;
use App\Models\Companies\Company;
use App\Models\Payments\Payment;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * A bank-transfer slip a company uploaded. It is never money by itself: staff accept it and record the payment.
 * The file lives on the private disk under a random name.
 *
 * @property int $id
 * @property int $property_id
 * @property int|null $reservation_id
 * @property int|null $company_id
 * @property int|null $ar_invoice_id
 * @property int $uploaded_by
 * @property string $amount
 * @property string|null $reference
 * @property int|null $bank_account_id
 * @property PaymentProofStatus $status
 * @property string|null $reject_reason
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property int|null $payment_id
 * @property int|null $ar_payment_id
 */
#[Fillable([
    'reservation_id', 'company_id', 'ar_invoice_id', 'uploaded_by', 'amount', 'reference',
    'bank_account_id', 'status', 'reject_reason', 'reviewed_by', 'reviewed_at', 'payment_id', 'ar_payment_id',
])]
final class PaymentProof extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const string FILE = 'file';

    public const int MAX_BYTES = 10 * 1024 * 1024;

    /**
     * @var list<string>
     */
    public const array MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::FILE)
            ->acceptsMimeTypes(self::MIME_TYPES)
            ->singleFile()
            ->useDisk('local');
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<ArInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(ArInvoice::class, 'ar_invoice_id');
    }

    /**
     * @return BelongsTo<PropertyBankAccount, $this>
     */
    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(PropertyBankAccount::class, 'bank_account_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return BelongsTo<ArPayment, $this>
     */
    public function arPayment(): BelongsTo
    {
        return $this->belongsTo(ArPayment::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeSubmitted(Builder $query): void
    {
        $query->where('status', PaymentProofStatus::Submitted->value);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'reservation_id' => 'integer',
            'company_id' => 'integer',
            'ar_invoice_id' => 'integer',
            'bank_account_id' => 'integer',
            'amount' => 'decimal:2',
            'status' => PaymentProofStatus::class,
            'reviewed_at' => 'immutable_datetime',
        ];
    }
}
