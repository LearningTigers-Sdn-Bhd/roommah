<?php

declare(strict_types=1);

namespace App\Models\Rates;

use App\Enums\Companies\CompanyAccess;
use App\Enums\Companies\CompanyRateMarket;
use App\Enums\Rates\EarlyDeparturePolicy;
use App\Enums\Rates\PackageDropOutPricing;
use App\Enums\Rates\PackageUnit;
use App\Enums\Rates\PricingBasis;
use App\Enums\Rates\RateDerivation;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Models\Rooms\RoomType;
use Carbon\CarbonImmutable;
use Database\Factories\Rates\RatePlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * How room types are priced and sold, such as Basic Rate or Breakfast.
 *
 * @property int $id
 * @property int $property_id
 * @property string $name
 * @property string|null $description
 * @property bool $is_complimentary
 * @property PricingBasis $pricing_basis
 * @property string $extra_adult_amount
 * @property string $extra_child_amount
 * @property string $single_supplement
 * @property int|null $parent_rate_plan_id
 * @property RateDerivation|null $derivation
 * @property string|null $derivation_value
 * @property int|null $day_use_min_hours
 * @property int|null $day_use_max_hours
 * @property string|null $day_use_from
 * @property string|null $day_use_until
 * @property EarlyDeparturePolicy $early_departure_policy
 * @property int|null $min_rooms
 * @property int|null $max_rooms
 * @property int|null $group_rate_plan_id
 * @property bool $needs_child_price_review
 * @property bool $bookable_online
 * @property CompanyAccess $company_access
 * @property bool $company_at_desk
 * @property bool $company_in_portal
 * @property CompanyRateMarket $company_market
 * @property int|null $fixed_nights
 * @property PackageUnit|null $package_unit
 * @property int|null $extra_night_rate_plan_id
 * @property int|null $extra_bed_night_rate_plan_id
 * @property PackageDropOutPricing|null $drop_out_pricing
 * @property int|null $tour_facility_id
 * @property string|null $single_supplement_percent
 * @property string|null $bed_single_supplement_percent
 * @property bool $child_with_one_adult_pays_adult
 * @property int $position
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Property $property
 * @property-read RatePlan|null $parent
 */
#[Fillable([
    'name',
    'description',
    'is_complimentary',
    'pricing_basis',
    'extra_adult_amount',
    'extra_child_amount',
    'single_supplement',
    'parent_rate_plan_id',
    'derivation',
    'derivation_value',
    'day_use_min_hours',
    'day_use_max_hours',
    'day_use_from',
    'day_use_until',
    'early_departure_policy',
    'min_rooms',
    'max_rooms',
    'group_rate_plan_id',
    'needs_child_price_review',
    'bookable_online',
    'company_access',
    'company_at_desk',
    'company_in_portal',
    'company_market',
    'fixed_nights',
    'package_unit',
    'extra_night_rate_plan_id',
    'extra_bed_night_rate_plan_id',
    'drop_out_pricing',
    'tour_facility_id',
    'single_supplement_percent',
    'bed_single_supplement_percent',
    'child_with_one_adult_pays_adult',
    'position',
    'archived_at',
])]
final class RatePlan extends Model
{
    /** @use HasFactory<RatePlanFactory> */
    use HasFactory;

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<RatePlan, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_rate_plan_id');
    }

    /** @return HasMany<RatePlan, $this> */
    public function derivedPlans(): HasMany
    {
        return $this->hasMany(self::class, 'parent_rate_plan_id');
    }

    /** @return BelongsTo<RatePlan, $this> */
    public function groupRatePlan(): BelongsTo
    {
        return $this->belongsTo(self::class, 'group_rate_plan_id');
    }

    /** @return BelongsToMany<RoomType, $this> */
    public function roomTypes(): BelongsToMany
    {
        return $this->belongsToMany(RoomType::class, 'rate_plan_room_types')->withTimestamps();
    }

    /** @return BelongsToMany<Company, $this> */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_rate_plans')
            ->withPivot(['at_desk', 'in_portal'])
            ->withTimestamps();
    }

    /** @return HasMany<RatePlanArrivalWeekday, $this> */
    public function arrivalWeekdays(): HasMany
    {
        return $this->hasMany(RatePlanArrivalWeekday::class);
    }

    /** @return HasMany<RatePlanChildPrice, $this> */
    public function childPrices(): HasMany
    {
        return $this->hasMany(RatePlanChildPrice::class);
    }

    /** @return HasMany<RatePlanStayDiscount, $this> */
    public function stayDiscounts(): HasMany
    {
        return $this->hasMany(RatePlanStayDiscount::class);
    }

    /** @return HasMany<PackagePrice, $this> */
    public function packagePrices(): HasMany
    {
        return $this->hasMany(PackagePrice::class);
    }

    /** @return HasMany<RatePlanActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(RatePlanActivity::class);
    }

    /** @return HasMany<Rate, $this> */
    public function rates(): HasMany
    {
        return $this->hasMany(Rate::class);
    }

    /** @param  Builder<RatePlan>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** @param  Builder<RatePlan>  $query */
    public function scopeNightly(Builder $query): void
    {
        $query->where('pricing_basis', '<>', PricingBasis::DayUse)->where(fn ($q) => $q->whereNull('fixed_nights')->orWhere('fixed_nights', '>', 0));
    }

    /** @param  Builder<RatePlan>  $query */
    public function scopeDayUse(Builder $query): void
    {
        $query->where('pricing_basis', PricingBasis::DayUse);
    }

    /** @param  Builder<RatePlan>  $query */
    public function scopePackages(Builder $query): void
    {
        $query->where('pricing_basis', PricingBasis::Package);
    }

    /** @param  Builder<RatePlan>  $query */
    public function scopeUsingChildPrices(Builder $query): void
    {
        $query->where(fn ($q) => $q->where('pricing_basis', PricingBasis::PerGuest)->orWhere('package_unit', PackageUnit::PerGuest));
    }

    /**
     * Plans a guest may book online: active, nightly and switched on for the booking website.
     *
     * @param  Builder<RatePlan>  $query
     */
    public function scopeBookableOnline(Builder $query): void
    {
        $query->offerableOnline()->where('bookable_online', true);
    }

    /** @param  Builder<RatePlan>  $query */
    public function scopeOfferableOnline(Builder $query): void
    {
        // Company rates are contract prices and are never shown to the public.
        $query->whereNull('archived_at')
            ->nightly()
            ->where('company_access', CompanyAccess::Everyone->value);
    }

    /** @param  Builder<RatePlan>  $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'is_complimentary' => 'boolean',
            'bookable_online' => 'boolean',
            'company_access' => CompanyAccess::class,
            'company_at_desk' => 'boolean',
            'company_in_portal' => 'boolean',
            'company_market' => CompanyRateMarket::class,
            'pricing_basis' => PricingBasis::class,
            'extra_adult_amount' => 'decimal:2',
            'extra_child_amount' => 'decimal:2',
            'single_supplement' => 'decimal:2',
            'parent_rate_plan_id' => 'integer',
            'derivation' => RateDerivation::class,
            'derivation_value' => 'decimal:2',
            'day_use_min_hours' => 'integer',
            'day_use_max_hours' => 'integer',
            'early_departure_policy' => EarlyDeparturePolicy::class,
            'min_rooms' => 'integer',
            'max_rooms' => 'integer',
            'group_rate_plan_id' => 'integer',
            'needs_child_price_review' => 'boolean',
            'fixed_nights' => 'integer',
            'package_unit' => PackageUnit::class,
            'drop_out_pricing' => PackageDropOutPricing::class,
            'single_supplement_percent' => 'decimal:2',
            'bed_single_supplement_percent' => 'decimal:2',
            'child_with_one_adult_pays_adult' => 'boolean',
            'position' => 'integer',
            'archived_at' => 'immutable_datetime',
        ];
    }
}
