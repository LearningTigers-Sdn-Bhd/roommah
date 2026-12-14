<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Enums\Channels\ChannelSellMode;
use App\Enums\Channels\ChannelSupport;
use App\Enums\Rates\PricingBasis;
use App\Enums\Rooms\SellUnit;
use App\Models\Rates\RateOccupancyPrice;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\Bed;
use App\Models\Rooms\RoomType;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;

/**
 * Decides, for each room type and rate plan pair, whether it is sent, or not sent and why. The admin preview, the sync
 * and the owner list all read the same answer. A dorm goes as one unit per bed (BedAsUnit); the unverified native dorm
 * mode is not built, so every dorm uses this strategy.
 */
final class ChannelCapability
{
    public function forPair(RoomType $roomType, RatePlan $ratePlan): ChannelCapabilityResult
    {
        $refusal = $ratePlan->pricing_basis->channelRefusal();

        if ($refusal !== null) {
            return new ChannelCapabilityResult(ChannelSupport::Unsupported, $refusal);
        }

        if ($roomType->sell_unit === SellUnit::Bed) {
            if ($ratePlan->pricing_basis !== PricingBasis::PerBed) {
                return new ChannelCapabilityResult(ChannelSupport::Unsupported, __('On channels a dorm sells its per-bed plans only.'));
            }
        } elseif ($ratePlan->pricing_basis === PricingBasis::PerBed) {
            return new ChannelCapabilityResult(ChannelSupport::Unsupported, __('A per-bed plan goes on channels with a dorm room type only.'));
        }

        if ($this->activeRoomCount($roomType) === 0) {
            return new ChannelCapabilityResult(
                ChannelSupport::Unsupported,
                $roomType->sell_unit === SellUnit::Bed ? __('This dorm has no active beds.') : __('This room type has no active rooms.'),
            );
        }

        return new ChannelCapabilityResult(ChannelSupport::Full);
    }

    /**
     * The units a room type can sell on a channel: its active rooms, or for a dorm the active beds of its active rooms.
     */
    public function activeRoomCount(RoomType $roomType): int
    {
        if ($roomType->sell_unit === SellUnit::Bed) {
            return (int) ($roomType->getAttribute('active_beds_count') ?? Bed::query()
                ->active()
                ->whereHas('room', static fn (Builder $rooms): Builder => $rooms->active()->where('room_type_id', $roomType->id))
                ->count());
        }

        return (int) ($roomType->getAttribute('active_rooms_count') ?? $roomType->rooms()->active()->count());
    }

    /**
     * The adults one unit holds on the channel: the room's top adults, or one guest for a bed.
     */
    public function channelAdults(RoomType $roomType): int
    {
        return $roomType->sell_unit === SellUnit::Bed ? 1 : $roomType->max_adults;
    }

    /**
     * The children one unit holds on the channel: none for a bed.
     */
    public function channelChildren(RoomType $roomType): int
    {
        return $roomType->sell_unit === SellUnit::Bed ? 0 : $roomType->max_children;
    }

    /**
     * The channel manager's room kind for the room type.
     */
    public function roomKind(RoomType $roomType): string
    {
        return 'room';
    }

    /**
     * How a pair is sold. A per-guest plan, and a per-room plan whose price depends on the number of adults, send one
     * price for each adult count, because Channex PerRoom holds one price for any number of guests.
     */
    public function sellMode(RatePlan $ratePlan, RoomType $roomType): ChannelSellMode
    {
        if ($roomType->sell_unit === SellUnit::Bed || $ratePlan->pricing_basis === PricingBasis::PerGuest) {
            return $roomType->sell_unit === SellUnit::Bed ? ChannelSellMode::PerRoom : ChannelSellMode::PerPerson;
        }

        $pricingPlan = $ratePlan->loadMissing('parent')->parent ?? $ratePlan;

        if ($pricingPlan->pricing_basis !== PricingBasis::PerRoom || $roomType->max_adults <= $roomType->base_occupancy) {
            return ChannelSellMode::PerRoom;
        }

        return BigDecimal::of($pricingPlan->extra_adult_amount ?? '0')->isPositive() || $this->hasAdultCountPrices($pricingPlan, $roomType)
            ? ChannelSellMode::PerPerson
            : ChannelSellMode::PerRoom;
    }

    /**
     * The flat extra a child adds to a night, as a decimal string. Per-room plans charge it for every child; a plan that
     * follows another uses the amount of the plan it follows. Per-guest plans price children by age group, so 0.00.
     */
    public function childFee(RatePlan $ratePlan): string
    {
        $pricingPlan = $ratePlan->loadMissing('parent')->parent ?? $ratePlan;

        return $pricingPlan->pricing_basis === PricingBasis::PerRoom
            ? (string) BigDecimal::of($pricingPlan->extra_child_amount ?? '0')->toScale(2)
            : '0.00';
    }

    private function hasAdultCountPrices(RatePlan $pricingPlan, RoomType $roomType): bool
    {
        return RateOccupancyPrice::query()
            ->whereHas('rate', static fn (Builder $query): Builder => $query
                ->where('rate_plan_id', $pricingPlan->id)
                ->where('room_type_id', $roomType->id))
            ->exists();
    }
}
