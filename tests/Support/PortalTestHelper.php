<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\Companies\CompanyUserStatus;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyUser;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Shared fixtures for the company portal tests.
 */
final class PortalTestHelper
{
    public static function companyUser(Property $property, Company $company): User
    {
        $user = User::factory()->create([
            'name' => $company->name,
            'email' => 'portal-'.CompanyUser::query()->count().'-'.strtolower(Str::random(6)).'@example.test',
            'is_company_user' => true,
            'email_verified_at' => now(),
            'email_device_check' => false,
        ]);

        CompanyUser::query()->create([
            'property_id' => $property->id,
            'company_id' => $company->id,
            'user_id' => $user->id,
            'status' => CompanyUserStatus::Active,
            'accepted_at' => now(),
        ]);

        return $user;
    }

    public static function pendingLink(Property $property, Company $company, ?User $user = null): CompanyUser
    {
        $user ??= User::factory()->create([
            'is_company_user' => true,
            'email_verified_at' => now(),
            'email_device_check' => false,
        ]);

        return CompanyUser::query()->create([
            'property_id' => $property->id,
            'company_id' => $company->id,
            'user_id' => $user->id,
            'status' => CompanyUserStatus::Pending,
            'token_hash' => hash('sha256', 'token-'.$user->id),
            'expires_at' => now()->addHours(CompanyUser::INVITATION_HOURS),
            'last_sent_at' => now(),
        ]);
    }
}
