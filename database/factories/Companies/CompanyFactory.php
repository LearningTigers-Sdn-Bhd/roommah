<?php

declare(strict_types=1);

namespace Database\Factories\Companies;

use App\Enums\Companies\CompanyStatus;
use App\Enums\Companies\CompanyType;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
final class CompanyFactory extends Factory
{
    protected $model = Company::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'name' => fake()->unique()->company(),
            'type' => CompanyType::Corporate,
            'market' => null,
            'direct_bill_enabled' => false,
            'pays_collected_taxes' => false,
            'payment_schedule_enabled' => true,
            'profile_managed_by_company' => false,
            'status' => CompanyStatus::Active,
        ];
    }

    public function travelAgent(): static
    {
        return $this->state(fn (): array => ['type' => CompanyType::TravelAgent]);
    }

    public function suspended(): static
    {
        return $this->state(fn (): array => ['status' => CompanyStatus::Suspended]);
    }
}
