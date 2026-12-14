<?php

declare(strict_types=1);

namespace Database\Factories\Owners;

use App\Enums\Owners\UnitOwnerLinkStatus;
use App\Models\Owners\UnitOwner;
use App\Models\Owners\UnitOwnerUser;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnitOwnerUser>
 */
final class UnitOwnerUserFactory extends Factory
{
    protected $model = UnitOwnerUser::class;

    /**
     * An active link of a verified owner login. The unit owner belongs to the same property.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'unit_owner_id' => fn (array $attributes): int => UnitOwner::factory()->create(['property_id' => $attributes['property_id']])->id,
            'user_id' => fn (): int => User::factory()->unitOwner()->create()->id,
            'email' => fn (array $attributes): string => (string) User::query()->whereKey($attributes['user_id'])->value('email'),
            'status' => UnitOwnerLinkStatus::Active,
            'accepted_at' => now(),
            'last_sent_at' => now(),
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (): array => ['status' => UnitOwnerLinkStatus::Pending, 'accepted_at' => null]);
    }

    public function revoked(): static
    {
        return $this->state(fn (): array => ['status' => UnitOwnerLinkStatus::Revoked, 'revoked_at' => now()]);
    }
}
