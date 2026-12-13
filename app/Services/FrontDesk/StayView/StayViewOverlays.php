<?php

declare(strict_types=1);

namespace App\Services\FrontDesk\StayView;

use App\Enums\Rates\PricingBasis;
use App\Enums\Reservations\UnitStatus;
use App\Models\Property\Property;
use App\Models\Reservations\UnitDayUse;
use App\Models\Rooms\RoomBlock;
use App\Services\Rates\RateCalendarService;
use Carbon\CarbonImmutable;

/**
 * Fixed-query-count read model for Stay View overlays: day-use markers, room blocks, and nightly rate rows.
 */
final class StayViewOverlays
{
    public function __construct(private RateCalendarService $rateCalendar) {}

    /**
     * Live day-use blocks with an assigned room on a date in the window.
     *
     * @return list<array<string, mixed>>
     */
    public function dayUses(Property $property, CarbonImmutable $from, CarbonImmutable $to, bool $canViewGuests): array
    {
        $blocks = UnitDayUse::query()
            ->whereNull('released_at')
            ->whereNotNull('room_id')
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->whereHas('reservationUnit', static fn ($q) => $q
                ->where('property_id', $property->id)
                ->whereIn('status', [UnitStatus::Confirmed->value, UnitStatus::CheckedIn->value, UnitStatus::CheckedOut->value]))
            ->with([
                'reservationUnit.reservation:id,reference',
                'reservationUnit.guests' => static fn ($q) => $q->where('is_primary', true),
                'reservationUnit.guests.guest:id,full_name',
            ])
            ->orderBy('date')
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();

        return array_values($blocks->map(static fn (UnitDayUse $block): array => [
            'id' => $block->id,
            'unit_id' => $block->reservation_unit_id,
            'reservation_id' => $block->reservationUnit->reservation_id,
            'reference' => $block->reservationUnit->reservation->reference,
            'room_id' => $block->room_id,
            'date' => $block->date->toDateString(),
            'starts_at' => $block->starts_at,
            'ends_at' => $block->ends_at,
            'status' => $block->reservationUnit->status->value,
            'guest_name' => $canViewGuests ? $block->reservationUnit->guests->firstWhere('is_primary', true)?->guest?->full_name : null,
        ])->all());
    }

    /**
     * Open blocks overlapping the window. Notes are only included for staff with `rooms.block`.
     *
     * @return list<array<string, mixed>>
     */
    public function blocks(Property $property, CarbonImmutable $from, CarbonImmutable $to, bool $withNotes): array
    {
        $blocks = RoomBlock::query()
            ->where('property_id', $property->id)
            ->open()
            ->overlapping($from, $to)
            ->orderBy('starts_on')
            ->orderBy('id')
            ->get();

        return array_values($blocks->map(static fn (RoomBlock $block): array => [
            'id' => $block->id,
            'room_id' => $block->room_id,
            'bed_id' => $block->bed_id,
            'row_key' => $block->bed_id !== null ? 'bed-'.$block->bed_id : 'room-'.$block->room_id,
            'starts_on' => $block->starts_on->toDateString(),
            'ends_on' => $block->ends_on->toDateString(),
            'reason' => $block->reason->value,
            'notes' => $withNotes ? $block->notes : null,
        ])->all());
    }

    /**
     * Nightly rate rows for the Timeline rate bar (excluding Package and DayUse plans).
     *
     * @return list<array<string, mixed>>
     */
    public function rates(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $property->loadMissing('settings');
        $currency = $property->settings->currency ?? 'MYR';
        $today = CarbonImmutable::now($property->settings->time_zone ?? (string) config('app.timezone'))->startOfDay();
        $calendar = $this->rateCalendar->forRange($property, $from, $to, $today, $currency);

        $rows = [];

        foreach ($calendar->roomTypes as $group) {
            foreach ($group->plans as $plan) {
                if ($plan->pricingBasis === PricingBasis::DayUse) {
                    continue;
                }

                $rows[] = [
                    'room_type_id' => $group->id,
                    'room_type_name' => $group->name,
                    'rate_plan_id' => $plan->id,
                    'rate_plan_name' => $plan->name,
                    'derived' => $plan->derived,
                    'days' => array_map(static fn ($cell): array => [
                        'date' => $cell->date,
                        'amount' => $cell->amount,
                        'stop_sell' => $cell->stopSell,
                    ], $plan->cells),
                ];
            }
        }

        return $rows;
    }
}
