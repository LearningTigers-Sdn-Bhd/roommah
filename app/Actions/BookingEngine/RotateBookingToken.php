<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Enums\BookingEngine\BookingClientType;
use App\Enums\BookingEngine\BookingEngineMode;
use App\Exceptions\ActionRefused;
use App\Models\BookingEngine\BookingClient;
use App\Models\BookingEngine\PropertyBookingSite;
use App\Models\Property\Property;
use Illuminate\Support\Facades\DB;

final class RotateBookingToken
{
    public function __invoke(Property $property, bool $issue): ?string
    {
        return DB::transaction(function () use ($property, $issue): ?string {
            $site = PropertyBookingSite::query()->where('property_id', $property->id)->lockForUpdate()->first();

            if ($site?->mode !== BookingEngineMode::ApiOnly) {
                throw ActionRefused::because(__('Switch to API-only mode before managing a token.'), status: 404);
            }

            $client = BookingClient::query()->firstOrCreate(
                ['property_id' => $property->id, 'type' => BookingClientType::ApiOnly],
                ['name' => $property->name],
            );
            $client->tokens()->delete();
            $client->update(['last_used_at' => null, 'revoked_at' => $issue ? null : now()]);
            activity()->performedOn($property)->log($issue ? 'booking-website.token-issued' : 'booking-website.token-revoked');

            return $issue ? $client->createToken('Booking website', $client->type->abilities(), now()->addYear())->plainTextToken : null;
        });
    }
}
