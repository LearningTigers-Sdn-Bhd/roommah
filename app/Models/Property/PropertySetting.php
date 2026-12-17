<?php

declare(strict_types=1);

namespace App\Models\Property;

use App\Enums\Owners\OwnerRevenueBase;
use App\Enums\Property\Locale;
use App\Enums\Property\MissedArrivalPolicy;
use App\Enums\Property\OverdueDeparturePolicy;
use App\Enums\Property\WeekendNights;
use App\Enums\Registration\RegistrationCardHeader;
use App\Enums\Registration\RegistrationCardScope;
use Carbon\CarbonImmutable;
use Database\Factories\Property\PropertySettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $property_id
 * @property string $currency
 * @property string $time_zone
 * @property Locale $default_locale
 * @property string $check_in_time
 * @property string $check_out_time
 * @property int $arrival_grace_minutes
 * @property bool $auto_assign_rooms
 * @property string $audit_time
 * @property bool $auto_audit_enabled
 * @property MissedArrivalPolicy $missed_arrival_policy
 * @property OverdueDeparturePolicy $overdue_departure_policy
 * @property string $security_deposit_amount
 * @property bool $auto_clean_on_check_out
 * @property WeekendNights $weekend_nights
 * @property bool $allow_support_access
 * @property bool $allow_support_money_corrections
 * @property int|null $id_document_retention_days
 * @property RegistrationCardScope $registration_card_scope
 * @property bool $card_required_for_check_in
 * @property RegistrationCardHeader $registration_card_header
 * @property bool $unit_owner_show_amounts
 * @property OwnerRevenueBase $owner_revenue_base
 * @property string $owner_default_share_percent
 * @property int $agent_deposit_percent
 * @property int $agent_deposit_hours
 * @property int $agent_full_payment_days
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Property $property
 */
#[Fillable([
    'currency',
    'time_zone',
    'default_locale',
    'check_in_time',
    'check_out_time',
    'arrival_grace_minutes',
    'auto_assign_rooms',
    'audit_time',
    'auto_audit_enabled',
    'missed_arrival_policy',
    'overdue_departure_policy',
    'security_deposit_amount',
    'auto_clean_on_check_out',
    'weekend_nights',
    'allow_support_access',
    'allow_support_money_corrections',
    'id_document_retention_days',
    'registration_card_scope',
    'card_required_for_check_in',
    'registration_card_header',
    'unit_owner_show_amounts',
    'owner_revenue_base',
    'owner_default_share_percent',
    'agent_deposit_percent',
    'agent_deposit_hours',
    'agent_full_payment_days',
])]
final class PropertySetting extends Model
{
    /** @use HasFactory<PropertySettingFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'default_locale' => Locale::class,
            'arrival_grace_minutes' => 'integer',
            'auto_assign_rooms' => 'boolean',
            'auto_audit_enabled' => 'boolean',
            'missed_arrival_policy' => MissedArrivalPolicy::class,
            'overdue_departure_policy' => OverdueDeparturePolicy::class,
            'security_deposit_amount' => 'decimal:2',
            'auto_clean_on_check_out' => 'boolean',
            'weekend_nights' => WeekendNights::class,
            'allow_support_access' => 'boolean',
            'allow_support_money_corrections' => 'boolean',
            'id_document_retention_days' => 'integer',
            'registration_card_scope' => RegistrationCardScope::class,
            'card_required_for_check_in' => 'boolean',
            'registration_card_header' => RegistrationCardHeader::class,
            'unit_owner_show_amounts' => 'boolean',
            'owner_revenue_base' => OwnerRevenueBase::class,
            'owner_default_share_percent' => 'decimal:2',
            'agent_deposit_percent' => 'integer',
            'agent_deposit_hours' => 'integer',
            'agent_full_payment_days' => 'integer',
        ];
    }
}
