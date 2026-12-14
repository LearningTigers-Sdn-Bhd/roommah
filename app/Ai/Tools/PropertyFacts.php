<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Ai\AssistantContext;
use App\Enums\BookingEngine\NearbyPlaceStatus;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Models\BookingEngine\PropertyFaq;
use App\Models\BookingEngine\PropertyInfoTopic;
use App\Models\BookingEngine\PropertyNearbyPlace;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Property\Property;
use App\Services\AiAssistant\AssistantAccess;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

final class PropertyFacts implements Tool
{
    private const array TOPICS = ['property', 'amenities', 'faqs', 'topics', 'rooms', 'policies', 'nearby'];

    public function __construct(
        private readonly AssistantContext $context,
        private readonly AssistantAccess $access,
    ) {}

    public function description(): string
    {
        return 'Read guest-facing facts for this property: address, front desk contact and times; amenities, FAQs, house rules, rooms, policies or nearby places.';
    }

    public function handle(Request $request): string
    {
        $property = $this->access->check($this->context)['property'] ?? null;
        if ($property === null || array_diff(array_keys($request->all()), ['topic']) !== []) {
            return AssistantAccess::UNAVAILABLE;
        }

        try {
            $input = $request->validate(['topic' => ['required', 'string', Rule::in(self::TOPICS)]]);
        } catch (ValidationException) {
            return 'Choose a topic: '.implode(', ', self::TOPICS).'.';
        }

        $facts = match ($input['topic']) {
            'amenities' => $property->amenities()->orderBy('name')->pluck('name')->all(),
            'faqs' => PropertyFaq::query()->where('property_id', $property->id)->where('active', true)
                ->orderBy('position')->orderBy('id')->get(['question', 'answer'])->toArray(),
            'topics' => PropertyInfoTopic::query()->where('property_id', $property->id)->where('active', true)
                ->orderBy('position')->orderBy('id')->get(['title', 'body'])->toArray(),
            'rooms' => $this->rooms($property),
            'policies' => RoomRevenuePolicy::query()->where('property_id', $property->id)
                ->whereIn('code', [SystemTransactionCode::CancellationRevenue, SystemTransactionCode::NoShowRevenue])
                ->orderBy('code')->get(['code', 'text_en', 'text_ms'])->toArray(),
            'nearby' => $this->nearby($property),
            default => $this->profile($property),
        };

        return json_encode($facts, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return ['topic' => $schema->string()->enum(self::TOPICS)->required()];
    }

    /** @return list<array<string, mixed>> */
    private function rooms(Property $property): array
    {
        $rooms = [];
        $roomTypes = $property->roomTypes()->active()->ordered()
            ->whereHas('ratePlans', static fn (Builder $plans) => $plans->where('rate_plans.property_id', $property->id)->bookableOnline())
            ->get(['name', 'description', 'sell_unit', 'max_adults', 'max_children', 'smoking_allowed', 'pets_allowed']);

        foreach ($roomTypes as $room) {
            $rooms[] = [
                'name' => $room->name,
                'description' => $room->description,
                'sell_unit' => $room->sell_unit->value,
                'max_adults' => $room->max_adults,
                'max_children' => $room->max_children,
                'smoking_allowed' => $room->smoking_allowed,
                'pets_allowed' => $room->pets_allowed,
            ];
        }

        return $rooms;
    }

    /** @return list<array{name: string, description: ?string}> */
    private function nearby(Property $property): array
    {
        $places = [];
        $rows = PropertyNearbyPlace::query()->where('property_id', $property->id)->where('active', true)
            ->whereRelation('place', 'status', NearbyPlaceStatus::Approved)->with('place:id,name')
            ->orderBy('position')->orderBy('id')->get(['nearby_place_id', 'display_name', 'description']);

        foreach ($rows as $row) {
            $places[] = ['name' => $row->place->nameFor($row->display_name), 'description' => $row->description];
        }

        return $places;
    }

    /** @return array<string, string|null> */
    private function profile(Property $property): array
    {
        $settings = $property->settings()->first(['check_in_time', 'check_out_time']);

        return [
            'name' => $property->name,
            'about' => $property->about,
            'address' => implode(', ', array_filter([$property->address_line1, $property->address_line2, $property->city, $property->state_code, $property->postal_code, $property->country_code])),
            'phone' => $property->contact_phone,
            'email' => $property->contact_email,
            'check_in_time' => $settings?->check_in_time,
            'check_out_time' => $settings?->check_out_time,
        ];
    }
}
