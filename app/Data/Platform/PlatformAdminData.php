<?php

declare(strict_types=1);

namespace App\Data\Platform;

use App\Models\User;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class PlatformAdminData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public bool $hasTwoFactor,
        public bool $isDeactivated,
        public ?string $createdAt,
    ) {}

    public static function fromUser(User $user): self
    {
        return new self(
            id: $user->id,
            name: $user->name,
            email: $user->email,
            hasTwoFactor: $user->two_factor_confirmed_at !== null,
            isDeactivated: $user->isDeactivated(),
            createdAt: $user->created_at?->toIso8601String(),
        );
    }
}
