<?php

declare(strict_types=1);

namespace Database\Factories\Reservations;

use App\Models\Catalogues\ChargeItem;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnitAddOn>
 */
final class UnitAddOnFactory extends Factory
{
    protected $model = UnitAddOn::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reservation_unit_id' => ReservationUnit::factory(),
            'charge_item_id' => function (array $attributes): int {
                $propertyId = ReservationUnit::query()->whereKey($attributes['reservation_unit_id'])->value('property_id');

                return ChargeItem::factory()->create(['property_id' => $propertyId])->id;
            },
            'quantity' => 1,
            'unit_amount' => '25.00',
            'service_date' => '2026-12-12',
            'property_age_group_id' => null,
            'folio_line_id' => null,
        ];
    }
}
