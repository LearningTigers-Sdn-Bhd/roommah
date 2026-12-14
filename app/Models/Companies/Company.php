<?php

declare(strict_types=1);

namespace App\Models\Companies;

use App\Enums\Companies\CompanyMarket;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Companies\CompanyType;
use App\Models\CityLedger\ArInvoice;
use App\Models\CityLedger\ArPayment;
use App\Models\CityLedger\PaymentProof;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\Reservation;
use Carbon\CarbonImmutable;
use Database\Factories\Companies\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A corporate, travel agent or government body that books stays and may pay through the city ledger.
 *
 * @property int $id
 * @property int $property_id
 * @property string $name
 * @property CompanyType $type
 * @property CompanyMarket|null $market
 * @property string|null $brn
 * @property string|null $tin
 * @property string|null $sst_registration_number
 * @property string|null $contact_email
 * @property string|null $contact_phone
 * @property string|null $billing_address_line1
 * @property string|null $billing_address_line2
 * @property string|null $billing_city
 * @property string|null $billing_state_code
 * @property string|null $billing_postal_code
 * @property string|null $billing_country_code
 * @property string|null $credit_limit
 * @property int|null $payment_terms_days
 * @property bool $direct_bill_enabled
 * @property bool $pays_collected_taxes
 * @property bool $payment_schedule_enabled
 * @property int|null $agent_deposit_percent
 * @property int|null $agent_deposit_hours
 * @property int|null $agent_full_payment_days
 * @property int|null $portal_cancel_cutoff_days
 * @property bool $profile_managed_by_company
 * @property CompanyStatus $status
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'name', 'type', 'market', 'brn', 'tin', 'sst_registration_number', 'contact_email', 'contact_phone',
    'billing_address_line1', 'billing_address_line2', 'billing_city', 'billing_state_code',
    'billing_postal_code', 'billing_country_code', 'credit_limit', 'payment_terms_days',
    'direct_bill_enabled', 'pays_collected_taxes', 'payment_schedule_enabled', 'agent_deposit_percent',
    'agent_deposit_hours', 'agent_full_payment_days', 'portal_cancel_cutoff_days',
    'profile_managed_by_company', 'status',
])]
final class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CompanyType::class,
            'market' => CompanyMarket::class,
            'status' => CompanyStatus::class,
            'credit_limit' => 'decimal:2',
            'payment_terms_days' => 'integer',
            'direct_bill_enabled' => 'boolean',
            'pays_collected_taxes' => 'boolean',
            'payment_schedule_enabled' => 'boolean',
            'agent_deposit_percent' => 'integer',
            'agent_deposit_hours' => 'integer',
            'agent_full_payment_days' => 'integer',
            'portal_cancel_cutoff_days' => 'integer',
            'profile_managed_by_company' => 'boolean',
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
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /**
     * @return HasMany<CompanyUser, $this>
     */
    public function companyUsers(): HasMany
    {
        return $this->hasMany(CompanyUser::class);
    }

    /**
     * @return BelongsToMany<RatePlan, $this>
     */
    public function ratePlans(): BelongsToMany
    {
        return $this->belongsToMany(RatePlan::class, 'company_rate_plans')
            ->withPivot(['at_desk', 'in_portal'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<ArInvoice, $this>
     */
    public function arInvoices(): HasMany
    {
        return $this->hasMany(ArInvoice::class);
    }

    /**
     * @return HasMany<ArPayment, $this>
     */
    public function arPayments(): HasMany
    {
        return $this->hasMany(ArPayment::class);
    }

    /**
     * @return HasMany<PaymentProof, $this>
     */
    public function paymentProofs(): HasMany
    {
        return $this->hasMany(PaymentProof::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', CompanyStatus::Active->value);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderByRaw('lower(name)')->orderBy('id');
    }
}
