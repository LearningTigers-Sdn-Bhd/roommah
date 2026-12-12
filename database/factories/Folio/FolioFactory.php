<?php

declare(strict_types=1);

namespace Database\Factories\Folio;

use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Folio>
 */
final class FolioFactory extends Factory
{
    protected $model = Folio::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => fn (array $attributes): int => is_int($attributes['reservation_id'] ?? null)
                ? (int) Reservation::query()->whereKey($attributes['reservation_id'])->value('property_id')
                : Property::factory()->create()->id,
            'reservation_id' => fn (array $attributes): int => Reservation::factory()->create(['property_id' => $attributes['property_id']])->id,
            'reservation_unit_id' => null,
            'number' => 'FOL-'.fake()->unique()->numerify('######'),
            'type' => FolioType::Master,
            'status' => FolioStatus::Open,
            'payer_guest_id' => null,
            'payer_company_id' => null,
            'invoice_number' => null,
            'legacy_number' => null,
            'closed_at' => null,
            'closed_by' => null,
        ];
    }

    public function forUnit(ReservationUnit $unit): static
    {
        return $this->state(fn (): array => [
            'property_id' => $unit->property_id,
            'reservation_id' => $unit->reservation_id,
            'reservation_unit_id' => $unit->id,
            'type' => FolioType::Unit,
        ]);
    }

    public function thirdParty(): static
    {
        return $this->state(fn (): array => [
            'reservation_unit_id' => null,
            'type' => FolioType::ThirdParty,
        ]);
    }

    public function closed(): static
    {
        return $this->state(fn (): array => [
            'status' => FolioStatus::Closed,
            'closed_at' => now(),
        ]);
    }
}
