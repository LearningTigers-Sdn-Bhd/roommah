<?php

declare(strict_types=1);

namespace App\Listeners\BusinessDates;

use App\Actions\BusinessDates\GenerateDocumentPrefix;
use App\Events\Property\PropertyCreated;

final class GeneratePropertyDocumentPrefix
{
    public function __construct(
        private GenerateDocumentPrefix $generateDocumentPrefix,
    ) {}

    public function handle(PropertyCreated $event): void
    {
        ($this->generateDocumentPrefix)($event->property);
    }
}
