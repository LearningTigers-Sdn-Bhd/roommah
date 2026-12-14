<?php

declare(strict_types=1);

namespace App\Services\BookingEngine;

use App\Enums\BookingEngine\BookingClientType;
use App\Enums\BookingEngine\BookingEngineMode;
use App\Enums\BookingEngine\NearbyPlaceStatus;
use App\Enums\BookingEngine\SiteTemplateType;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Models\BookingEngine\BookingClient;
use App\Models\BookingEngine\BookingReturnAddress;
use App\Models\BookingEngine\NearbyPlace;
use App\Models\BookingEngine\PropertyBookingSite;
use App\Models\BookingEngine\PropertyFaq;
use App\Models\BookingEngine\PropertyInfoTopic;
use App\Models\BookingEngine\PropertyNearbyPlace;
use App\Models\BookingEngine\PropertyTransportDetail;
use App\Models\BookingEngine\SiteTemplate;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * What the API shows about a property. It loads what the resources read. Never add folios, guests, staff data or commission.
 */
final class BookingContent
{
    public function property(Property $property): Property
    {
        return $property->load([
            'settings',
            'media',
            'amenities' => static fn ($amenities) => $amenities->with('category')->orderBy('position'),
            'roomRevenuePolicies' => static fn ($policies) => $policies->whereIn('code', [
                SystemTransactionCode::CancellationRevenue->value,
                SystemTransactionCode::NoShowRevenue->value,
            ]),
        ]);
    }

    /**
     * The active room types that a public rate plan sells.
     *
     * @return Collection<int, RoomType>
     */
    public function roomTypes(Property $property): Collection
    {
        return RoomType::query()
            ->where('property_id', $property->id)
            ->active()
            ->whereHas('ratePlans', static function (Builder $plans): void {
                /** @var Builder<RatePlan> $plans */
                $plans->bookableOnline();
            })
            ->ordered()
            ->with([
                'media',
                'amenities' => static fn ($amenities) => $amenities->with('category')->orderBy('position'),
            ])
            ->get();
    }

    public function site(Property $property): Property
    {
        $property->load('settings');
        $property->setRelation('bookingSite', PropertyBookingSite::query()
            ->with(['media', 'siteTemplate.slots'])
            ->where('property_id', $property->id)
            ->first());

        return $property;
    }

    /** @return array<string, mixed> */
    public function settings(Property $property): array
    {
        $site = PropertyBookingSite::query()->where('property_id', $property->id)->with('siteTemplate.slots')->first();

        return [
            'site' => $site,
            'slug' => $property->slug,
            'templates' => SiteTemplate::query()->available()
                ->where(fn (Builder $query) => $query->where('type', SiteTemplateType::Standard)->orWhere('property_id', $property->id))
                ->orderBy('name')->with('slots')->get(),
            'rate_plans' => RatePlan::query()->where('property_id', $property->id)->offerableOnline()->get(['id', 'name', 'bookable_online']),
        ];
    }

    /** @return array<string, mixed> */
    public function access(Property $property): array
    {
        if (! PropertyBookingSite::query()->where('property_id', $property->id)->where('mode', BookingEngineMode::ApiOnly)->exists()) {
            throw new NotFoundHttpException;
        }

        return [
            'client' => BookingClient::query()->where('property_id', $property->id)->where('type', BookingClientType::ApiOnly)
                ->first(['id', 'last_used_at', 'revoked_at']),
            'return_addresses' => BookingReturnAddress::query()->where('property_id', $property->id)->orderBy('id')->pluck('url'),
        ];
    }

    /** @return array<string, mixed> */
    public function editableContent(Property $property): array
    {
        return [
            'faqs' => PropertyFaq::query()->where('property_id', $property->id)->orderBy('position')->orderBy('id')->get(),
            'topics' => PropertyInfoTopic::query()->where('property_id', $property->id)->orderBy('position')->orderBy('id')->get(),
            'nearby_places' => PropertyNearbyPlace::query()->where('property_id', $property->id)->orderBy('position')->orderBy('id')->with('place')->get(),
            'approved_places' => NearbyPlace::query()->where('status', NearbyPlaceStatus::Approved)->orderBy('id')->limit(100)->get(),
            'transport' => PropertyTransportDetail::query()->where('property_id', $property->id)->first(),
        ];
    }
}
