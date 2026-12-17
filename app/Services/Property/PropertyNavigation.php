<?php

declare(strict_types=1);

namespace App\Services\Property;

use App\Models\Property\Property;

interface PropertyNavigation
{
    /** @return array<string,mixed> */
    public function for(Property $property): array;
}
