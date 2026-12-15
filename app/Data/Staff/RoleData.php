<?php

declare(strict_types=1);

namespace App\Data\Staff;

use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\Staff\Role;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RoleData extends Data
{
    /**
     * @param  list<string>  $permissions
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?DefaultRoleEnum $default_role,
        public bool $is_owner,
        public array $permissions,
    ) {}

    public static function fromRole(Role $role): self
    {
        /** @var list<string> $permissions */
        $permissions = $role->permissions
            ->pluck('name')
            ->filter(static fn (string $name): bool => PermissionEnum::tryFrom($name) !== null)
            ->sort()
            ->values()
            ->all();

        return new self(
            id: $role->id,
            name: $role->name,
            default_role: $role->default_role,
            is_owner: $role->isOwner(),
            permissions: $permissions,
        );
    }
}
