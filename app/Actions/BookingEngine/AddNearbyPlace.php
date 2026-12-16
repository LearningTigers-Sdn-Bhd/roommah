<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Enums\BookingEngine\NearbyPlaceStatus;
use App\Models\BookingEngine\NearbyPlace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Adds a place to the shared list as Approved. A place that is already there (same name and spot) is not added twice:
 * a Pending one becomes Approved, an Approved or Rejected one stays as it is. Returns the status it had before, or
 * null when it is new.
 */
final class AddNearbyPlace
{
    public function __construct(private readonly ApproveNearbyPlace $approve) {}

    public function __invoke(string $name, string $latitude, string $longitude, string $googleMapsUrl): ?NearbyPlaceStatus
    {
        return DB::transaction(function () use ($name, $latitude, $longitude, $googleMapsUrl): ?NearbyPlaceStatus {
            $fingerprint = self::fingerprint($name, $latitude, $longitude);
            $existing = NearbyPlace::query()->where('fingerprint', $fingerprint)->lockForUpdate()->first();

            if ($existing !== null) {
                if ($existing->status === NearbyPlaceStatus::Pending) {
                    ($this->approve)($existing);
                }

                return $existing->status;
            }

            $place = NearbyPlace::query()->create([
                'name' => $name,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'google_maps_url' => $googleMapsUrl,
                'fingerprint' => $fingerprint,
                'status' => NearbyPlaceStatus::Approved,
            ]);

            activity()->performedOn($place)->withProperties(['name' => $place->name])->log('nearby-place.created');

            return null;
        });
    }

    /** The normalised name plus the spot rounded to four decimals (about 10 metres). */
    private static function fingerprint(string $name, string $latitude, string $longitude): string
    {
        $normalised = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', Str::lower($name)));

        return $normalised.'|'.number_format((float) $latitude, 4, '.', '').'|'.number_format((float) $longitude, 4, '.', '');
    }
}
