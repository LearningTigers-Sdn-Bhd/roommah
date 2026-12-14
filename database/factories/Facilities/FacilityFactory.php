<?php

declare(strict_types=1);

namespace Database\Factories\Facilities;

use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Facilities\FacilityBookedBy;
use App\Enums\Facilities\FacilityKind;
use App\Enums\Facilities\FacilityRateBasis;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\TransactionCode;
use App\Models\Facilities\Facility;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Facility>
 */
final class FacilityFactory extends Factory
{
    protected $model = Facility::class;

    /**
     * One hall (booked by item, 1 of it, so a facility) with its own Facility charge item of the same name.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'name' => 'Hall '.fake()->unique()->numberBetween(100, 99999),
            'description' => null,
            'booked_by' => FacilityBookedBy::Item,
            'kind' => fn (array $attributes): FacilityKind => FacilityKind::forBookedBy(
                $attributes['booked_by'] instanceof FacilityBookedBy ? $attributes['booked_by'] : FacilityBookedBy::from($attributes['booked_by']),
            ),
            'capacity' => 1,
            'needs_guide' => false,
            'needs_boat' => false,
            'private_amount' => null,
            'charge_item_id' => fn (array $attributes): int => ChargeItem::factory()->create([
                'property_id' => $attributes['property_id'],
                'name' => $attributes['name'],
                'default_amount' => '1500.00',
                'transaction_code_id' => TransactionCode::factory()->create([
                    'property_id' => $attributes['property_id'],
                    'name' => $attributes['name'],
                    'category' => TransactionCategory::Facility,
                ])->id,
            ])->id,
            'rate_basis' => FacilityRateBasis::Day,
            'position' => 1,
            'active' => true,
        ];
    }

    /** An activity booked by person: 20 places, priced per person. */
    public function byPerson(): static
    {
        return $this->state(fn (): array => [
            'booked_by' => FacilityBookedBy::Person,
            'capacity' => 20,
            'rate_basis' => FacilityRateBasis::Each,
        ]);
    }

    /** Listed under Activities, whatever it is booked by. */
    public function activity(): static
    {
        return $this->state(fn (): array => ['kind' => FacilityKind::Activity]);
    }

    /** Listed under Facilities, whatever it is booked by (the public onsen is booked by person). */
    public function facility(): static
    {
        return $this->state(fn (): array => ['kind' => FacilityKind::Facility]);
    }
}
