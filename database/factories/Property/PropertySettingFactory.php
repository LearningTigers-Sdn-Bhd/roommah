<?php

declare(strict_types=1);

namespace Database\Factories\Property;

use App\Enums\Property\Locale;
use App\Enums\Property\MissedArrivalPolicy;
use App\Enums\Property\OverdueDeparturePolicy;
use App\Enums\Property\WeekendNights;
use App\Models\Property\Property;
use App\Models\Property\PropertySetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertySetting>
 */
final class PropertySettingFactory extends Factory
{
    protected $model = PropertySetting::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'currency' => 'MYR',
            'time_zone' => 'Asia/Kuala_Lumpur',
            'default_locale' => Locale::English,
            'check_in_time' => '15:00:00',
            'check_out_time' => '11:00:00',
            'arrival_grace_minutes' => 0,
            'auto_assign_rooms' => true,
            'audit_time' => '02:00:00',
            'auto_audit_enabled' => false,
            'missed_arrival_policy' => MissedArrivalPolicy::KeepAsLateArrival,
            'overdue_departure_policy' => OverdueDeparturePolicy::Block,
            'weekend_nights' => WeekendNights::FriSat,
            'allow_support_access' => true,
            'allow_support_money_corrections' => true,
        ];
    }
}
