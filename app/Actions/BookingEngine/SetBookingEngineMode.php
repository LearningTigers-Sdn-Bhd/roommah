<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Enums\BookingEngine\BookingClientType;
use App\Enums\BookingEngine\BookingEngineMode;
use App\Exceptions\ActionRefused;
use App\Features\BookingEngine;
use App\Models\BookingEngine\BookingClient;
use App\Models\BookingEngine\PropertyBookingSite;
use App\Models\Property\Property;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

final class SetBookingEngineMode
{
    public function __invoke(Property $property, ?BookingEngineMode $mode, ?bool $enabled = null): void
    {
        DB::transaction(function () use ($property, $mode, $enabled): void {
            $property = Property::query()->lockForUpdate()->findOrFail($property->id);
            $flag = Feature::for($property);

            if ($enabled !== null) {
                $enabled ? $flag->activate(BookingEngine::class) : $flag->deactivate(BookingEngine::class);
                activity()->performedOn($property)->withProperties(['enabled' => $enabled])->log('booking-website.flag-changed');
            }

            if ($mode === null) {
                return;
            }

            if (! $flag->active(BookingEngine::class)) {
                throw ActionRefused::because(__('Enable the booking engine before changing modes.'));
            }

            $site = PropertyBookingSite::query()->where('property_id', $property->id)->lockForUpdate()->first();

            if ($site === null) {
                $site = new PropertyBookingSite(['mode' => $mode]);
                $site->property()->associate($property);
                $site->save();
            } elseif ($site->mode === $mode) {
                return;
            } else {
                $site->update(['mode' => $mode, 'published_at' => null]);
            }

            if ($mode === BookingEngineMode::Microsite) {
                $client = BookingClient::query()->where('property_id', $property->id)->where('type', BookingClientType::ApiOnly)->first();
                $client?->tokens()->delete();
                $client?->update(['revoked_at' => now()]);
            }

            activity()->performedOn($property)->withProperties(['mode' => $mode->value])->log('booking-website.mode-changed');
        });
    }
}
