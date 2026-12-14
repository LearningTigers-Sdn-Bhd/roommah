<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Enums\BookingEngine\BookingClientType;
use App\Enums\BookingEngine\BookingEngineMode;
use App\Enums\Reservations\BookingSourceType;
use App\Enums\Reservations\SwatchColor;
use App\Exceptions\ActionRefused;
use App\Integrations\Curlec\CurlecGateway;
use App\Models\BookingEngine\BookingClient;
use App\Models\BookingEngine\BookingReturnAddress;
use App\Models\BookingEngine\PropertyBookingSite;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\BookingSource;
use Illuminate\Support\Facades\DB;

final class SetBookingSitePublication
{
    public function __construct(private CurlecGateway $gateway) {}

    public function __invoke(Property $property, bool $publish): void
    {
        DB::transaction(function () use ($property, $publish): void {
            $site = PropertyBookingSite::query()->where('property_id', $property->id)->lockForUpdate()->first();

            if ($site === null || ($publish && ! $this->ready($property, $site))) {
                throw ActionRefused::because(__('Set up the site, a public rate and payment credentials before publishing.'), 'site_not_ready');
            }

            if ($publish === $site->isPublished()) {
                return;
            }

            if ($publish) {
                $this->ensureBookingSource($property);
            }

            $site->update(['published_at' => $publish ? now() : null]);
            activity()->performedOn($property)->log($publish ? 'booking-website.published' : 'booking-website.unpublished');
        });
    }

    private function ensureBookingSource(Property $property): void
    {
        $source = BookingSource::query()->withTrashed()->where('property_id', $property->id)
            ->where('type', BookingSourceType::BookingEngine)->first();

        if ($source === null) {
            $source = new BookingSource(['name' => 'Booking Engine', 'type' => BookingSourceType::BookingEngine,
                'sort_order' => 0, 'badge_letters' => 'BE', 'badge_color' => SwatchColor::Blue]);
            $source->property()->associate($property);
            $source->forceFill(['is_system' => true])->save();
        }
    }

    private function ready(Property $property, PropertyBookingSite $site): bool
    {
        if (! $this->gateway->isConfigured($site->payment_mode)
            || ! RatePlan::query()->where('property_id', $property->id)->bookableOnline()->exists()) {
            return false;
        }

        if ($site->mode === BookingEngineMode::ApiOnly) {
            return BookingReturnAddress::query()->where('property_id', $property->id)->exists()
                && BookingClient::query()->where('property_id', $property->id)->where('type', BookingClientType::ApiOnly)->active()->whereHas('tokens')->exists();
        }

        $site->load(['siteTemplate.slots', 'media']);

        return $property->slug !== null && $site->siteTemplate !== null
            && $site->siteTemplate->slots->every(fn ($slot): bool => ! $slot->required || $site->getMedia(PropertyBookingSite::IMAGES)
                ->contains(fn ($image): bool => $image->getCustomProperty('slot') === $slot->key));
    }
}
