<?php

declare(strict_types=1);

namespace App\Data\Group;

use App\Enums\Staff\PermissionEnum;
use App\Models\Property\Property;
use App\Models\Property\PropertyGroup;

final readonly class GroupScope
{
    /** @param list<Property> $properties
     * @param  array<int, list<string>>  $permissions
     */
    public function __construct(
        public PropertyGroup $group,
        public array $properties,
        private array $permissions,
    ) {}

    public function can(Property $property, PermissionEnum $permission): bool
    {
        return in_array($permission->value, $this->permissions[$property->id] ?? [], true);
    }

    /** @return list<Property> */
    public function visibleFor(PermissionEnum $permission): array
    {
        return array_values(array_filter($this->properties, fn (Property $property): bool => $this->can($property, $permission)));
    }
}
