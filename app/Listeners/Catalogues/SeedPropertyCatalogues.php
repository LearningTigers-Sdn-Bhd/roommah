<?php

declare(strict_types=1);

namespace App\Listeners\Catalogues;

use App\Actions\Catalogues\SeedCatalogueDefaults;
use App\Events\Property\PropertyCreated;

final class SeedPropertyCatalogues
{
    public function __construct(
        private SeedCatalogueDefaults $seedCatalogueDefaults,
    ) {}

    public function handle(PropertyCreated $event): void
    {
        ($this->seedCatalogueDefaults)($event->property);
    }
}
