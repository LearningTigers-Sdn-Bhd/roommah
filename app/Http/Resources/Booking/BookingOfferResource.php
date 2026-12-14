<?php

declare(strict_types=1);

namespace App\Http\Resources\Booking;

use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Catalogues\RoomRevenuePolicyStep;
use App\Services\BookingEngine\BookingOffer;
use App\Services\BookingEngine\OnlineTaxLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One room type on one public rate plan, with what it costs where, or why it is blocked.
 */
final class BookingOfferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var BookingOffer $offer */
        $offer = $this->resource;

        return [
            'room_type' => [
                'id' => $offer->roomType->id,
                'name' => $offer->roomType->name,
                'description' => $offer->roomType->description,
                'sell_unit' => $offer->roomType->sell_unit->value,
                'max_adults' => $offer->roomType->max_adults,
                'max_children' => $offer->roomType->max_children,
            ],
            'rate_plan' => ['id' => $offer->ratePlan->id, 'name' => $offer->ratePlan->name],
            'rooms_left' => $offer->roomsLeft,
            'blocked' => $offer->blockedCode === null ? null : ['code' => $offer->blockedCode, 'message' => $offer->blockedMessage],
            'pay_online' => $offer->price === null ? null : [
                'subtotal' => (string) $offer->price->onlineSubtotal?->getAmount(),
                'taxes' => $this->taxes($offer->price->onlineTaxes),
                'total' => (string) $offer->price->onlineTotal?->getAmount(),
            ],
            'pay_at_property' => $offer->price === null ? null : [
                'taxes' => $this->taxes($offer->price->deskTaxes),
                'total' => (string) $offer->price->deskTotal?->getAmount(),
            ],
            'cancellation' => $this->cancellation($offer->cancellationPolicy),
        ];
    }

    /**
     * @param  list<OnlineTaxLine>  $lines
     * @return list<array{name: string, amount: string, inclusive: bool}>
     */
    private function taxes(array $lines): array
    {
        return array_map(static fn (OnlineTaxLine $line): array => [
            'name' => $line->name,
            'amount' => (string) $line->amount->getAmount(),
            'inclusive' => $line->inclusive,
        ], $lines);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function cancellation(?RoomRevenuePolicy $policy): ?array
    {
        if ($policy === null) {
            return null;
        }

        $steps = $policy->relationLoaded('steps') ? $policy->steps->sortByDesc('days_before')->values() : collect();
        $freeUntil = $steps->first(static fn (RoomRevenuePolicyStep $step): bool => (string) ($step->amount ?? $step->percent ?? '0') === '0.00' || (string) ($step->amount ?? $step->percent ?? '0') === '0');

        return [
            'charge_mode' => $policy->charge_mode->value,
            'amount' => $policy->amount,
            'percent' => $policy->percent,
            'percent_basis' => $policy->percent_basis?->value,
            'applies_to' => $policy->applies_to->value,
            'text_en' => $policy->text_en,
            'text_ms' => $policy->text_ms,
            'free_until_days' => $freeUntil?->days_before,
            'steps' => $steps->map(static fn (RoomRevenuePolicyStep $step): array => [
                'days_before' => $step->days_before,
                'amount' => $step->amount,
                'percent' => $step->percent,
            ])->all(),
        ];
    }
}
