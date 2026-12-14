<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Ai\AssistantContext;
use App\Enums\AiAssistant\AiScope;
use App\Enums\Rooms\SellUnit;
use App\Models\Property\Property;
use App\Services\AiAssistant\AssistantAccess;
use App\Services\BookingEngine\BookingOffers;
use App\Services\BookingEngine\BookingWindow;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

final class CheckRoomsAndPrices implements Tool
{
    private const int MAX_NIGHTS = 30;

    public function __construct(
        private readonly AssistantContext $context,
        private readonly AssistantAccess $access,
        private readonly BookingOffers $offers,
        private readonly BookingWindow $window,
    ) {}

    public function description(): string
    {
        return 'Find available rooms and indicative stay prices. Supply arrival and departure dates, adult count and each child’s age.';
    }

    public function handle(Request $request): string
    {
        $property = $this->access->check($this->context, AiScope::RoomQuotes)['property'] ?? null;
        if ($property === null || array_diff(array_keys($request->all()), ['arrival_date', 'departure_date', 'adults', 'child_ages']) !== []) {
            return AssistantAccess::UNAVAILABLE;
        }

        try {
            /** @var array{arrival_date: string, departure_date: string, adults: int|string, child_ages?: list<int|string>} $input */
            $input = $request->validate([
                'arrival_date' => ['required', 'date_format:Y-m-d'],
                'departure_date' => ['required', 'date_format:Y-m-d', 'after:arrival_date'],
                'adults' => ['required', 'integer', 'min:1', 'max:20'],
                'child_ages' => ['sometimes', 'array', 'list', 'max:20'],
                'child_ages.*' => ['required', 'integer', 'min:0', 'max:17'],
            ]);
        } catch (ValidationException) {
            return 'Ask for valid arrival and departure dates, the number of adults and each child’s age (0 to 17).';
        }

        $arrival = CarbonImmutable::parse($input['arrival_date'], 'UTC');
        $departure = CarbonImmutable::parse($input['departure_date'], 'UTC');
        if (! $this->window->contains($property, $arrival) || $arrival->diffInDays($departure) > self::MAX_NIGHTS) {
            return 'Choose an arrival from today to six months ahead and a stay of at most '.self::MAX_NIGHTS.' nights.';
        }

        $rooms = $this->rooms($property, $arrival, $departure, (int) $input['adults'], array_map(intval(...), $input['child_ages'] ?? []));

        return json_encode([
            'arrival' => $input['arrival_date'], 'departure' => $input['departure_date'],
            'adults' => (int) $input['adults'], 'child_ages' => array_map(intval(...), $input['child_ages'] ?? []),
            'rooms' => $rooms,
            'note' => $rooms === [] ? 'No rooms fit this search. Suggest other dates or the front desk.'
                : 'Prices are for the whole stay at the local guest rate. Taxes may differ at booking. No rooms have been held.',
        ], JSON_THROW_ON_ERROR);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'arrival_date' => $schema->string()->description('YYYY-MM-DD')->required(),
            'departure_date' => $schema->string()->description('YYYY-MM-DD, after arrival')->required(),
            'adults' => $schema->integer()->required(),
            'child_ages' => $schema->array()->items($schema->integer())->description('Age of each child, 0 to 17'),
        ];
    }

    /**
     * @param  list<int>  $childAges
     * @return list<array<string, int|string>>
     */
    private function rooms(Property $property, CarbonImmutable $arrival, CarbonImmutable $departure, int $adults, array $childAges): array
    {
        $rooms = [];

        foreach ($this->offers->forStay($property, $arrival, $departure, $adults, $childAges, nationality: null) as $offer) {
            $total = $offer->price?->onlineTotal;
            $desk = $offer->price?->deskTotal;
            if ($total === null || $desk === null || $offer->roomType->sell_unit !== SellUnit::Room) {
                continue;
            }

            $rooms[] = [
                'room_type_id' => $offer->roomType->id,
                'rate_plan_id' => $offer->ratePlan->id,
                'room' => $offer->roomType->name,
                'plan' => $offer->ratePlan->name,
                'online_total' => (string) $total->getAmount(),
                'pay_at_property' => (string) $desk->getAmount(),
                'currency' => $total->getCurrency()->getCurrencyCode(),
            ];
        }

        return $rooms;
    }
}
