<?php

declare(strict_types=1);

namespace Database\Factories\Property;

use App\Models\Property\Property;
use App\Models\Property\PropertyLicence;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyLicence>
 */
final class PropertyLicenceFactory extends Factory
{
    protected $model = PropertyLicence::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'issuer' => 'Local Council',
            'number' => 'LIC-'.fake()->numerify('####'),
            'expires_on' => null,
            'show_on_documents' => false,
            'position' => 0,
        ];
    }
}
