<?php

declare(strict_types=1);

namespace App\Features;

use App\Models\Property\Property;
use Laravel\Pennant\Attributes\Name;

/**
 * Lets a property sell packages: a fixed stay priced by arrival date, with inclusions and activities. While off, every
 * Packages staff route answers 404 and no rate plan can use the Package pricing basis. Turning it off keeps all data.
 */
#[Name('packages')]
final class Packages
{
    public function resolve(Property $property): bool
    {
        return false;
    }
}
