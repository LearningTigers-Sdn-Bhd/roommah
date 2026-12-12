<?php

declare(strict_types=1);

namespace App\Listeners\Rates;

use App\Actions\Rates\SeedRatePlans;
use App\Events\Property\PropertyCreated;

final class SeedPropertyRatePlans
{
    public function __construct(
        private SeedRatePlans $seedRatePlans,
    ) {}

    public function handle(PropertyCreated $event): void
    {
        ($this->seedRatePlans)($event->property);
    }
}
