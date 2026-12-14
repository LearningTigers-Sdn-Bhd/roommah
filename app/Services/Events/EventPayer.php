<?php

declare(strict_types=1);

namespace App\Services\Events;

use App\Enums\Companies\CompanyStatus;
use App\Exceptions\ActionRefused;
use App\Models\Companies\Company;
use App\Models\Guests\Guest;

/** The payer of an event is one guest or one active company of the same property. */
final class EventPayer
{
    public function assertValid(int $propertyId, ?int $guestId, ?int $companyId): void
    {
        if (($guestId === null) === ($companyId === null)) {
            throw ActionRefused::because(__('Choose one payer: a guest or a company.'), 'event_payer_invalid');
        }

        $found = $guestId !== null
            ? Guest::query()->where('property_id', $propertyId)->whereKey($guestId)->whereNull('merged_into_id')->whereNull('anonymized_at')->exists()
            : Company::query()->where('property_id', $propertyId)->whereKey($companyId)->where('status', CompanyStatus::Active)->exists();

        if (! $found) {
            throw ActionRefused::because(__('This payer is not available at this property. Choose another.'), 'event_payer_invalid');
        }
    }
}
