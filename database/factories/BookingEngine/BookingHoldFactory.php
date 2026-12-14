<?php

declare(strict_types=1);

namespace Database\Factories\BookingEngine;

use App\Enums\BookingEngine\BookingHoldStatus;
use App\Models\BookingEngine\BookingClient;
use App\Models\BookingEngine\BookingHold;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookingHold>
 */
final class BookingHoldFactory extends Factory
{
    protected $model = BookingHold::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'booking_client_id' => fn (array $attributes): int => BookingClient::factory()->create()->id,
            'token' => fake()->unique()->regexify('[A-Za-z0-9]{64}'),
            'status' => BookingHoldStatus::Held,
            'arrival_date' => '2026-11-10',
            'departure_date' => '2026-11-12',
            'total_amount' => '432.00',
            'expires_at' => now()->addMinutes(BookingHold::MINUTES),
            'guest_name' => 'Aisyah Rahman',
            'guest_email' => 'aisyah@example.com',
            'guest_phone' => '+60123456789',
            'guest_nationality' => 'MY',
            'special_requests' => null,
            'guest_ip_hash' => hash('sha256', '127.0.0.1'),
            'reservation_id' => null,
        ];
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'status' => BookingHoldStatus::Expired,
            'expires_at' => now()->subMinute(),
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn (): array => ['status' => BookingHoldStatus::Paid]);
    }
}
