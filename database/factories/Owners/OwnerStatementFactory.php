<?php

declare(strict_types=1);

namespace Database\Factories\Owners;

use App\Enums\Owners\OwnerRevenueBase;
use App\Enums\Owners\OwnerStatementStatus;
use App\Models\Owners\OwnerStatement;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OwnerStatement>
 */
final class OwnerStatementFactory extends Factory
{
    protected $model = OwnerStatement::class;

    /**
     * An issued statement of March 2026 with figures that add up: 1000.00 revenue, 100.00 costs, 70 percent.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'unit_owner_id' => fn (array $attributes): int => UnitOwner::factory()->create(['property_id' => $attributes['property_id']])->id,
            'month' => '2026-03-01',
            'revision' => 1,
            'status' => OwnerStatementStatus::Issued,
            'revenue_base' => OwnerRevenueBase::BeforeOta,
            'total_revenue' => '1000.00',
            'total_costs' => '100.00',
            'total_net' => '900.00',
            'owner_amount' => '630.00',
            'operator_amount' => '270.00',
            'currency' => 'MYR',
            'snapshot' => ['version' => 1, 'property' => ['name' => 'Hotel', 'code' => 'RH1101'], 'owner' => ['name' => 'Owner', 'kind' => 'individual'], 'month' => '2026-03-01', 'currency' => 'MYR', 'revenue_base' => 'before_ota', 'lines' => [], 'totals' => ['revenue' => '1000.00', 'costs' => '100.00', 'net' => '900.00', 'owner_amount' => '630.00']],
            'issued_at' => '2026-04-02 09:00:00',
            'issued_by' => User::factory(),
        ];
    }
}
