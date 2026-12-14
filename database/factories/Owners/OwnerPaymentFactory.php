<?php

declare(strict_types=1);

namespace Database\Factories\Owners;

use App\Enums\Owners\OwnerPaymentStatus;
use App\Models\Owners\OwnerPayment;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OwnerPayment>
 */
final class OwnerPaymentFactory extends Factory
{
    protected $model = OwnerPayment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'unit_owner_id' => fn (array $attributes): int => UnitOwner::factory()->create(['property_id' => $attributes['property_id']])->id,
            'month' => '2026-03-01',
            'status' => OwnerPaymentStatus::Processing,
            'recorded_by' => User::factory(),
        ];
    }
}
