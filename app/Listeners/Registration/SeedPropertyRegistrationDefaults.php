<?php

declare(strict_types=1);

namespace App\Listeners\Registration;

use App\Actions\Registration\SeedRegistrationCardFields;
use App\Actions\Registration\SeedRegistrationTerms;
use App\Events\Property\PropertyCreated;

final class SeedPropertyRegistrationDefaults
{
    public function __construct(
        private SeedRegistrationCardFields $seedRegistrationCardFields,
        private SeedRegistrationTerms $seedRegistrationTerms,
    ) {}

    public function handle(PropertyCreated $event): void
    {
        ($this->seedRegistrationCardFields)($event->property);
        ($this->seedRegistrationTerms)($event->property);
    }
}
