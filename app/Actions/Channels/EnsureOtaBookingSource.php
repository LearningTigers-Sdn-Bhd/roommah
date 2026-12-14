<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\Reservations\BookingSourceType;
use App\Enums\Reservations\SwatchColor;
use App\Models\Channels\OtaChannel;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Reservations\BookingSource;
use Illuminate\Support\Facades\DB;

/**
 * Finds or creates the property's OTA booking source row for a given OTA channel (and custom name when Other).
 */
final class EnsureOtaBookingSource
{
    public function __invoke(Property $property, OtaChannel $channel, ?string $name = null): BookingSource
    {
        return DB::transaction(function () use ($property, $channel, $name): BookingSource {
            Property::query()->lockForUpdate()->findOrFail($property->id);

            $existing = $this->findExisting($property, $channel, $name);

            if ($existing !== null) {
                return $existing;
            }

            $sourceName = $this->freeName($property, $channel, $name);

            $source = new BookingSource([
                'name' => $sourceName,
                'type' => BookingSourceType::Ota,
                'ota_channel_id' => $channel->id,
                'is_active' => true,
                'sort_order' => $this->nextSortOrder($property),
                'badge_icon' => null,
                'badge_letters' => $this->badgeLetters($sourceName),
                'badge_color' => SwatchColor::forOtaChannelCode($channel->code),
            ]);
            $source->forceFill(['property_id' => $property->id, 'is_system' => false])->save();

            activity()
                ->performedOn($property)
                ->event('booking_source.created')
                ->withProperties([
                    'property_id' => $property->id,
                    'booking_source_id' => $source->id,
                    'name' => $source->name,
                    'channel' => $channel->code,
                ])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log("Booking source {$source->name} created");

            return $source;
        });
    }

    private function findExisting(Property $property, OtaChannel $channel, ?string $name): ?BookingSource
    {
        $query = BookingSource::query()
            ->where('property_id', $property->id)
            ->where('ota_channel_id', $channel->id);

        if (! $channel->is_other) {
            return $query->first();
        }

        return $query->whereRaw('lower(name) = ?', [mb_strtolower($this->otherName($name))])->first();
    }

    private function freeName(Property $property, OtaChannel $channel, ?string $name): string
    {
        $base = $channel->is_other ? $this->otherName($name) : $channel->name;
        $base = trim(mb_substr($base, 0, 60));

        if (! $this->nameTaken($property, $base)) {
            return $base;
        }

        for ($number = 1; $number <= 9; $number++) {
            $suffix = $number === 1 ? ' (OTA)' : " (OTA {$number})";
            $candidate = trim(mb_substr($base, 0, 60 - mb_strlen($suffix))).$suffix;

            if (! $this->nameTaken($property, $candidate)) {
                return $candidate;
            }
        }

        return $base;
    }

    private function nameTaken(Property $property, string $name): bool
    {
        return BookingSource::query()
            ->where('property_id', $property->id)
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->exists();
    }

    private function otherName(?string $name): string
    {
        $trimmed = trim((string) $name);

        return $trimmed !== '' ? $trimmed : 'OTA';
    }

    private function nextSortOrder(Property $property): int
    {
        return ((int) BookingSource::query()
            ->where('property_id', $property->id)
            ->where('is_system', false)
            ->max('sort_order')) + 1;
    }

    private function badgeLetters(string $name): string
    {
        preg_match('/[A-Za-z0-9]/', $name, $match);

        return strtoupper($match[0] ?? 'O');
    }
}
