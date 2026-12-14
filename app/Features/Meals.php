<?php

declare(strict_types=1);

namespace App\Features;

use App\Models\Property\Property;
use Laravel\Pennant\Attributes\Name;

/**
 * Lets a property keep meal periods and read daily meal counts. While off, every Meals staff route of the property
 * answers 404. Turning it off keeps all data.
 */
#[Name('meals')]
final class Meals
{
    /**
     * Off until a platform admin turns it on for the property.
     */
    public function resolve(Property $property): bool
    {
        return false;
    }
}
