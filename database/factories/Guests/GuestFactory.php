<?php

declare(strict_types=1);

namespace Database\Factories\Guests;

use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Services\Guests\GuestName;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Guest>
 */
final class GuestFactory extends Factory
{
    protected $model = Guest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->name();

        return [
            'property_id' => Property::factory(),
            'full_name' => $name,
            'name_key' => (new GuestName)->key($name),
            'email' => fake()->safeEmail(),
            'phone' => '+601'.fake()->numerify('########'),
            'nationality_code' => 'MY',
            'country_code' => 'MY',
            'is_vip' => false,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Guest $guest): void {
            $guest->name_key = (new GuestName)->key($guest->full_name);
        });
    }

    public function vip(): static
    {
        return $this->state(fn (): array => ['is_vip' => true]);
    }

    public function blacklisted(string $reason = 'Unpaid balance from previous stay'): static
    {
        return $this->state(fn (): array => [
            'blacklisted_at' => now(),
            'blacklist_reason' => $reason,
        ]);
    }

    public function anonymized(): static
    {
        return $this->state(fn (): array => [
            'anonymized_at' => now(),
            'email' => null,
            'phone' => null,
            'nationality_code' => null,
            'date_of_birth' => null,
            'gender' => null,
            'preferred_locale' => null,
            'address_line1' => null,
            'address_line2' => null,
            'city' => null,
            'state' => null,
            'postal_code' => null,
            'country_code' => null,
            'is_vip' => false,
            'blacklisted_at' => null,
            'blacklist_reason' => null,
            'marketing_consent_at' => null,
        ]);
    }
}
