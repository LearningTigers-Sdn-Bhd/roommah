<?php

declare(strict_types=1);

namespace Database\Factories\Companies;

use App\Enums\Companies\CompanyUserStatus;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyUser;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CompanyUser>
 */
final class CompanyUserFactory extends Factory
{
    protected $model = CompanyUser::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'company_id' => Company::factory(),
            'user_id' => User::factory()->state(['is_company_user' => true]),
            'status' => CompanyUserStatus::Active,
            'accepted_at' => now(),
            'token_hash' => null,
            'expires_at' => null,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (): array => [
            'status' => CompanyUserStatus::Pending,
            'accepted_at' => null,
            'token_hash' => hash('sha256', Str::random(48)),
            'expires_at' => now()->addHours(CompanyUser::INVITATION_HOURS),
            'last_sent_at' => now(),
        ]);
    }

    public function revoked(): static
    {
        return $this->state(fn (): array => [
            'status' => CompanyUserStatus::Revoked,
            'accepted_at' => null,
            'token_hash' => null,
            'expires_at' => null,
            'revoked_at' => now(),
        ]);
    }
}
