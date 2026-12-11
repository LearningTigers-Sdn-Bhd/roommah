<?php

declare(strict_types=1);

namespace App\Events\BusinessDates;

use App\Models\Property\Property;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final class PropertyWentLive implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly Property $property,
    ) {}
}
