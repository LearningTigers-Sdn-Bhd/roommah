<?php

declare(strict_types=1);

namespace Database\Factories\Platform;

use App\Enums\Platform\PartnerStatus;
use App\Models\Platform\Partner;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Partner> */
final class PartnerFactory extends Factory
{
    protected $model = Partner::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['name' => fake()->company(), 'status' => PartnerStatus::Invited];
    }

    public function active(): static
    {
        return $this->state(['status' => PartnerStatus::Active, 'user_id' => User::factory()]);
    }
}
