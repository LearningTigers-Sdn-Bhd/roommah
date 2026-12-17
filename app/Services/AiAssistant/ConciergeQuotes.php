<?php

declare(strict_types=1);

namespace App\Services\AiAssistant;

use App\Data\BookingEngine\NewBookingHoldLineData;
use App\Enums\AiAssistant\AiScope;
use App\Enums\BookingEngine\BookingEngineMode;
use App\Enums\Property\PropertyStatus;
use App\Enums\Rooms\SellUnit;
use App\Exceptions\ActionRefused;
use App\Features\BookingEngine;
use App\Features\SelfCheckIn;
use App\Models\AiAssistant\ConciergeQuote;
use App\Models\BookingEngine\PropertyBookingSite;
use App\Models\Property\Property;
use App\Services\BookingEngine\BookingBasket;
use App\Services\BookingEngine\BookingBasketPrice;
use App\Services\BookingEngine\BookingWindow;
use Carbon\CarbonImmutable;
use Laravel\Pennant\Feature;

final class ConciergeQuotes
{
    public const int MAX_NIGHTS = 30;

    public function __construct(private readonly BookingWindow $window, private readonly BookingBasket $basket, private readonly AssistantAccess $access) {}

    public function price(Property $property, CarbonImmutable $arrival, CarbonImmutable $departure, NewBookingHoldLineData $line): BookingBasketPrice
    {
        if (! $this->window->contains($property, $arrival) || $departure <= $arrival || $arrival->diffInDays($departure) > self::MAX_NIGHTS) {
            throw ActionRefused::because(__('Choose a valid arrival and a stay of at most 30 nights.'), 'quote_dates_invalid');
        }

        $price = $this->basket->price($property, $arrival, $departure, [$line], (string) $property->country_code);
        if ($price->refusal !== null || $price->onlineTotal === null || ! $price->onlineTotal->isPositive()
            || ($price->offers[0]->roomType->sell_unit ?? null) !== SellUnit::Room) {
            throw ActionRefused::because(__('That room or rate is no longer available. Search for another offer.'), 'quote_not_available', 409);
        }

        return $price;
    }

    public function requireMicrosite(Property $property): string
    {
        $slug = $property->slug;
        abort_unless(is_string($slug) && $slug !== '' && $property->status === PropertyStatus::Live && Feature::for($property)->active(BookingEngine::class)
            && PropertyBookingSite::query()->where('property_id', $property->id)->where('mode', BookingEngineMode::Microsite)
                ->whereNotNull('published_at')->exists(), 404);

        return $slug;
    }

    /** @return array{arrival: string, departure: string, lines: list<array{room_type_id: int, rate_plan_id: int, adults: int, child_ages: list<int>}>, total: string, currency: ?string, pay_at_property: string} */
    public function checkout(Property $property, string $token): array
    {
        $this->requireMicrosite($property);
        abort_unless(Feature::for($property)->active(SelfCheckIn::class)
            && $this->access->available($property, AiScope::Concierge)
            && $this->access->scopeEnabled($property, AiScope::RoomQuotes), 404);
        $quote = ConciergeQuote::query()->where('property_id', $property->id)->where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now())->firstOrFail();
        $ages = $quote->children()->pluck('age')->map(static fn (mixed $age): int => (int) $age)->all();
        $line = new NewBookingHoldLineData($quote->room_type_id, $quote->rate_plan_id, $quote->adults, array_values($ages));
        $price = $this->price($property, $quote->arrival_date, $quote->departure_date, $line);

        return [
            'arrival' => $quote->arrival_date->toDateString(), 'departure' => $quote->departure_date->toDateString(),
            'lines' => [['room_type_id' => $line->roomTypeId, 'rate_plan_id' => $line->ratePlanId, 'adults' => $line->adults, 'child_ages' => $line->childAges]],
            'total' => (string) $price->onlineTotal?->getAmount(), 'currency' => $price->onlineTotal?->getCurrency()->getCurrencyCode(),
            'pay_at_property' => (string) $price->deskTotal?->getAmount(),
        ];
    }
}
