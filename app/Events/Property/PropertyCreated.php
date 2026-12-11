<?php

declare(strict_types=1);

namespace App\Events\Property;

use App\Models\Property\Property;
use Illuminate\Foundation\Events\Dispatchable;

final class PropertyCreated
{
    use Dispatchable;

    public function __construct(
        public readonly Property $property,
    ) {}
}
