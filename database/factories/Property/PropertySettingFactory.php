<?php

declare(strict_types=1);

namespace Database\Factories\Property;

use App\Enums\Property\Locale;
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
            'weekend_nights' => WeekendNights::FriSat,
            'allow_support_access' => true,
        ];
    }
}
