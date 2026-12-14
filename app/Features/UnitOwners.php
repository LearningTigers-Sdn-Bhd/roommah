<?php

declare(strict_types=1);

namespace App\Features;

use App\Models\Property\Property;
use Laravel\Pennant\Attributes\Name;

/**
 * Lets a property keep unit owners, property costs and owner statements, and open the owner portal. While off, every
 * staff and portal route of the property answers 404. Turning it off keeps all data.
 */
#[Name('unit-owners')]
final class UnitOwners
{
    /**
     * Off until a platform admin turns it on for the property.
     */
    public function resolve(Property $property): bool
    {
        return false;
    }
}
