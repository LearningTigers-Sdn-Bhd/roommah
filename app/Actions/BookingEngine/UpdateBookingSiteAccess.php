<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Enums\BookingEngine\BookingEngineMode;
use App\Exceptions\ActionRefused;
use App\Models\BookingEngine\BookingReturnAddress;
use App\Models\BookingEngine\PropertyBookingSite;
use App\Models\Property\Property;
use Illuminate\Support\Facades\DB;

final class UpdateBookingSiteAccess
{
    /** @param list<string> $urls */
    public function __invoke(Property $property, array $urls): void
    {
        DB::transaction(function () use ($property, $urls): void {
            $site = PropertyBookingSite::query()->where('property_id', $property->id)->lockForUpdate()->first();

            if ($site?->mode !== BookingEngineMode::ApiOnly) {
                throw ActionRefused::because(__('Return addresses are only available in API-only mode.'), status: 404);
            }

            $addresses = BookingReturnAddress::query()->where('property_id', $property->id);
            $addresses->clone()->whereNotIn('url', $urls)->delete();

            foreach ($urls as $url) {
                $address = $addresses->clone()->firstOrNew(['url' => $url]);
                $address->property()->associate($property);
                $address->save();
            }

            activity()->performedOn($property)->log('booking-website.return-addresses-updated');
        });
    }
}
