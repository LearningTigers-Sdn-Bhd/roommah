<?php

declare(strict_types=1);

namespace Database\Factories\Transportation;

use App\Enums\Transportation\RunJobType;
use App\Enums\Transportation\RunKind;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Models\Property\Property;
use App\Models\Transportation\TransportDeparture;
use App\Models\Transportation\TransportRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TransportRun> */
final class TransportRunFactory extends Factory
{
    protected $model = TransportRun::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'mode' => TransportMode::Boat,
            'date' => '2026-10-20',
            'kind' => RunKind::Guests,
            'direction' => TransportDirection::In,
            'transport_departure_id' => null,
            'leaves_at' => '09:00:00',
            'arrives_at' => '09:45:00',
            'pickup_point' => null,
            'vehicle_id' => null,
            'job_type' => null,
            'note' => null,
            'cancelled_at' => null,
            'cancelled_by' => null,
            'done_at' => null,
            'done_by' => null,
        ];
    }

    public function forDeparture(TransportDeparture $departure): static
    {
        return $this->state([
            'property_id' => $departure->property_id,
            'transport_departure_id' => $departure->id,
            'direction' => $departure->direction,
            'leaves_at' => null,
            'arrives_at' => null,
        ]);
    }

    public function job(RunJobType $type = RunJobType::Supplies): static
    {
        return $this->state([
            'kind' => RunKind::Job,
            'direction' => null,
            'arrives_at' => null,
            'job_type' => $type,
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(['cancelled_at' => now()]);
    }
}
