<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Actions\Property\CreateProperty;
use App\Enums\Property\PropertyType;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CreatePropertyWithOwner
{
    public function __construct(
        private CreateProperty $createProperty,
        private InviteFirstOwner $inviteFirstOwner,
    ) {}

    /**
     * Create a property and invite its first Owner by email (no initial passwords, SEC-01).
     */
    public function __invoke(
        User $admin,
        string $name,
        PropertyType $type,
        string $ownerEmail,
        string $countryCode = 'MY',
    ): Property {
        return DB::transaction(function () use ($admin, $name, $type, $ownerEmail, $countryCode): Property {
            $property = ($this->createProperty)($admin, $name, $type, $countryCode);

            ($this->inviteFirstOwner)($admin, $property, $ownerEmail);

            return $property;
        });
    }
}
