<?php

declare(strict_types=1);

namespace Database\Factories\Staff;

use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<StaffInvitation>
 */
final class StaffInvitationFactory extends Factory
{
    protected $model = StaffInvitation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'email' => Str::lower(fake()->unique()->safeEmail()),
            'role_id' => Role::query()->value('id') ?? 1,
            'token_hash' => hash('sha256', Str::random(48)),
            'expires_at' => now()->addHours(StaffInvitation::VALID_HOURS),
            'last_sent_at' => now(),
            'accepted_at' => null,
            'revoked_at' => null,
            'invited_by' => User::factory(),
        ];
    }
}
