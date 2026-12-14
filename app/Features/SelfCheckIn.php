<?php

declare(strict_types=1);

namespace App\Features;

use App\Models\Property\Property;
use Laravel\Pennant\Attributes\Name;

#[Name('self-check-in')]
final class SelfCheckIn
{
    public function resolve(Property $property): bool
    {
        return false;
    }
}
