<?php

declare(strict_types=1);

namespace Database\Factories\Catalogues;

use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Catalogues\PolicyScope;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoomRevenuePolicy>
 */
final class RoomRevenuePolicyFactory extends Factory
{
    protected $model = RoomRevenuePolicy::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'code' => SystemTransactionCode::NoShowRevenue,
            'charge_mode' => PolicyChargeMode::Free,
            'amount' => null,
            'percent' => null,
            'percent_basis' => null,
            'applies_to' => PolicyScope::FirstNight,
            'own_taxes' => false,
            'text_en' => 'No charge for a no-show.',
            'text_ms' => 'Tiada caj untuk tidak hadir.',
        ];
    }
}
