<?php

declare(strict_types=1);

namespace App\Data\Staff;

use App\Enums\Staff\PermissionEnum;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class PropertyPermissionsData extends Data
{
    /**
     * @param  list<string>  $permissions
     */
    public function __construct(
        public array $permissions,
    ) {
        $this->permissions = array_values(array_filter($permissions, static fn (string $name): bool => PermissionEnum::tryFrom($name) !== null));
    }
}
