<?php

declare(strict_types=1);

namespace Database\Factories\Transportation;

use App\Enums\Transportation\TransportChargeType;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Models\Reservations\ReservationUnit;
use App\Models\Transportation\TransportDeparture;
use App\Models\Transportation\TransportRoute;
use App\Models\Transportation\UnitTransportLeg;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A road leg by default.
 *
 * @extends Factory<UnitTransportLeg>
 */
final class UnitTransportLegFactory extends Factory
{
    protected $model = UnitTransportLeg::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reservation_unit_id' => ReservationUnit::factory(),
            'property_id' => fn (array $attributes): int => ReservationUnit::query()->whereKey($attributes['reservation_unit_id'])->firstOrFail()->property_id,
            'mode' => TransportMode::Road,
            'direction' => TransportDirection::In,
            'part' => 1,
            'charge_type' => TransportChargeType::Included,
            'transport_route_id' => fn (array $attributes): int => TransportRoute::factory()->create(['property_id' => $attributes['property_id']])->id,
            'transport_departure_id' => null,
            'transport_run_id' => null,
            'pickup_time' => '10:30:00',
            'flight_number' => null,
            'bags' => null,
            'note' => null,
            'handover_note' => null,
        ];
    }

    public function scheduled(TransportDeparture $departure): static
    {
        return $this->state([
            'reservation_unit_id' => ReservationUnit::factory()->state(['property_id' => $departure->property_id]),
            'mode' => TransportMode::Boat,
            'direction' => $departure->direction,
            'charge_type' => TransportChargeType::PerPerson,
            'transport_route_id' => null,
            'transport_departure_id' => $departure->id,
            'pickup_time' => null,
        ]);
    }
}
