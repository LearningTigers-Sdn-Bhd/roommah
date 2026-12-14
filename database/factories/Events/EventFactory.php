<?php

declare(strict_types=1);

namespace Database\Factories\Events;

use App\Enums\Events\EventStatus;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Models\Companies\Company;
use App\Models\Events\Event;
use App\Models\Folio\Folio;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An event with its one event folio (Open, or Closed once the event is Completed).
 *
 * @extends Factory<Event>
 */
final class EventFactory extends Factory
{
    protected $model = Event::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'number' => 'EVT-'.fake()->unique()->numerify('#######'),
            'name' => fake()->words(3, true),
            'payer_guest_id' => fn (array $attributes): int => Guest::factory()->create(['property_id' => $attributes['property_id']])->id,
            'payer_company_id' => null,
            'starts_on' => '2026-12-20',
            'ends_on' => '2026-12-20',
            'status' => EventStatus::Confirmed,
            'notes' => null,
            'cancelled_at' => null,
            'cancelled_by' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Event $event): void {
            $closed = $event->status === EventStatus::Completed;

            Folio::factory()->create([
                'property_id' => $event->property_id,
                'reservation_id' => null,
                'event_id' => $event->id,
                'type' => FolioType::Event,
                'status' => $closed ? FolioStatus::Closed : FolioStatus::Open,
                'closed_at' => $closed ? now() : null,
                'payer_guest_id' => $event->payer_guest_id,
                'payer_company_id' => $event->payer_company_id,
            ]);
        });
    }

    public function tentative(): static
    {
        return $this->state(fn (): array => ['status' => EventStatus::Tentative]);
    }

    public function confirmed(): static
    {
        return $this->state(fn (): array => ['status' => EventStatus::Confirmed]);
    }

    public function completed(): static
    {
        return $this->state(fn (): array => ['status' => EventStatus::Completed]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => ['status' => EventStatus::Cancelled, 'cancelled_at' => now()]);
    }

    public function paidBy(Company $company): static
    {
        return $this->state(fn (): array => ['property_id' => $company->property_id, 'payer_guest_id' => null, 'payer_company_id' => $company->id]);
    }
}
