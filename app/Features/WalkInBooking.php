<?php

declare(strict_types=1);

namespace App\Features;

use App\Models\Property\Property;
use Laravel\Pennant\Attributes\Name;

#[Name('walk-in-booking')]
final class WalkInBooking
{
    public function resolve(Property $property): bool
    {
        return false;
    }
}
