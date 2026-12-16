<?php

declare(strict_types=1);

namespace App\Listeners\Reservations;

use App\Actions\Reservations\SeedBookingSources;
use App\Events\Property\PropertyCreated;

final class SeedPropertyBookingSources
{
    public function __construct(
        private SeedBookingSources $seedBookingSources,
    ) {}

    public function handle(PropertyCreated $event): void
    {
        ($this->seedBookingSources)($event->property);
    }
}
