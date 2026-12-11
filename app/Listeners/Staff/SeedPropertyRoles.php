<?php

declare(strict_types=1);

namespace App\Listeners\Staff;

use App\Actions\Staff\SeedDefaultRoles;
use App\Events\Property\PropertyCreated;

final class SeedPropertyRoles
{
    public function __construct(
        private SeedDefaultRoles $seedDefaultRoles,
    ) {}

    public function handle(PropertyCreated $event): void
    {
        ($this->seedDefaultRoles)($event->property);
    }
}
