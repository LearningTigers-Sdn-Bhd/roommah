<?php

declare(strict_types=1);

namespace Database\Factories\Registration;

use App\Enums\Registration\FieldVisibility;
use App\Enums\Registration\RegistrationCardField;
use App\Models\Property\Property;
use App\Models\Registration\RegistrationCardFieldSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RegistrationCardFieldSetting>
 */
final class RegistrationCardFieldSettingFactory extends Factory
{
    protected $model = RegistrationCardFieldSetting::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'field' => RegistrationCardField::FullName,
            'visibility' => FieldVisibility::Required,
            'position' => 0,
        ];
    }
}
