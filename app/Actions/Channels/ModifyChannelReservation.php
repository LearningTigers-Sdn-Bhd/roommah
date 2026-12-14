<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Actions\FrontDesk\AutoAssignBookedUnit;
use App\Actions\FrontDesk\CancelUnits;
use App\Actions\FrontDesk\ChangeUnitDates;
use App\Actions\Reservations\AddUnit;
use App\Actions\Reservations\AttachGuest;
use App\Actions\Reservations\ChangeNightPrice;
use App\Actions\Reservations\ChangeUnitParty;
use App\Data\Reservations\NewUnitData;
use App\Enums\Reservations\UnitStatus;
use App\Exceptions\ActionRefused;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\User;
use App\Services\Channels\ChannelRevisionMapper;
use App\Services\Channels\ChannelRevisionRefused;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Applies an OTA modification revision onto an existing reservation by matching live units in order:
 * replacing switched room types/rate plans, updating dates, syncing guest counts, repricing nights,
 * and adding or cancelling units without fee.
 */
final class ModifyChannelReservation
{
    public function __construct(
        private AddUnit $addUnit,
        private AttachGuest $attachGuest,
        private AutoAssignBookedUnit $autoAssignBookedUnit,
        private ChangeUnitDates $changeUnitDates,
        private ChangeUnitParty $changeUnitParty,
        private ChangeNightPrice $changeNightPrice,
        private CancelUnits $cancelUnits,
    ) {}

    /**
     * @param  list<NewUnitData>  $lines
     * @param  array<int, array<string, mixed>>  $rooms
     *
     * @throws ChannelRevisionRefused
     */
    public function __invoke(
        User $actor,
        Reservation $reservation,
        array $lines,
        array $rooms,
        string $channelName,
        ChannelRevisionMapper $mapper,
    ): Reservation {
        $units = $reservation->units()
            ->whereIn('status', [UnitStatus::Confirmed, UnitStatus::CheckedIn])
            ->orderBy('id')
            ->get()
            ->values();

        $reason = __('Changed on :channel', ['channel' => $channelName]);

        foreach ($lines as $index => $line) {
            $unit = $units->get($index);

            if ($unit === null) {
                $this->addLine($actor, $reservation, $line, $index);

                continue;
            }

            if ($unit->room_type_id !== $line->roomTypeId || $unit->rate_plan_id !== $line->ratePlanId) {
                $this->cancelLive($actor, $reservation, [$unit->id], $reason);
                $this->addLine($actor, $reservation, $line, $index);

                continue;
            }

            if (! $unit->arrival_date->equalTo($line->arrivalDate) || ! $unit->departure_date->equalTo($line->departureDate)) {
                $result = ($this->changeUnitDates)(
                    $actor,
                    $unit,
                    $line->arrivalDate,
                    $line->departureDate,
                    doNotCharge: true,
                    reason: $reason,
                    restrictionOverrideReason: $reason,
                    fromChannel: true,
                );

                if ($result->isRefused()) {
                    throw new ChannelRevisionRefused(__('Roommah refused the date change (:code).', ['code' => $result->refusal]));
                }

                if ($result->unassignedNights > 0) {
                    ($this->autoAssignBookedUnit)($actor, $unit->refresh());
                }
            }

            $this->syncParty($actor, $unit->refresh(), $line);
            $this->repriceNights($actor, $unit, $line, $rooms[$index] ?? [], $reason, $mapper);
        }

        $surplus = array_values($units->slice(count($lines))->map(static fn (ReservationUnit $surplusUnit): int => $surplusUnit->id)->all());

        if ($surplus !== []) {
            $this->cancelLive($actor, $reservation, $surplus, $reason);
        }

        return $reservation;
    }

    /**
     * @throws ChannelRevisionRefused
     */
    private function addLine(User $actor, Reservation $reservation, NewUnitData $line, int $index): void
    {
        $result = ($this->addUnit)($actor, $reservation, $line, $index, fromChannel: true);

        if ($result->isRefused()) {
            throw new ChannelRevisionRefused(__('Roommah refused room :number (:code).', ['number' => $index + 1, 'code' => $result->refusal]));
        }

        if ($result->unit !== null) {
            if ($reservation->booker !== null) {
                ($this->attachGuest)($actor, $result->unit, $reservation->booker);
            }

            ($this->autoAssignBookedUnit)($actor, $result->unit->refresh());
        }
    }

    private function syncParty(User $actor, ReservationUnit $unit, NewUnitData $line): void
    {
        $ages = $line->childAges;
        $current = array_map(intval(...), $unit->childAges()->pluck('age')->all());
        sort($ages);
        sort($current);

        if ($unit->adults === $line->adults && $ages === $current) {
            return;
        }

        try {
            ($this->changeUnitParty)($actor, $unit, $line->adults, $line->childAges, fromChannel: true);
        } catch (ActionRefused) {
            // Bed-based or day-use units refuse party adjustments; keep the OTA booking accepted.
        }
    }

    /**
     * @param  array<string, mixed>  $room
     */
    private function repriceNights(
        User $actor,
        ReservationUnit $unit,
        NewUnitData $line,
        array $room,
        string $reason,
        ChannelRevisionMapper $mapper,
    ): void {
        $nights = $unit->nights()->orderBy('date')->get();
        $dates = array_values($nights->map(static fn (UnitNight $night): string => $night->date->toDateString())->all());
        $targets = $this->nightPrices($dates, $line, $room, $mapper);
        $groups = [];

        foreach ($nights as $night) {
            $target = $targets[$night->date->toDateString()] ?? null;

            if ($target !== null && ! BigDecimal::of($night->amount)->isEqualTo($target)) {
                $groups[$target][] = $night->id;
            }
        }

        foreach ($groups as $price => $nightIds) {
            ($this->changeNightPrice)($actor, $unit, $nightIds, (string) $price, $reason);
        }
    }

    /**
     * @param  list<string>  $dates
     * @param  array<string, mixed>  $room
     * @return array<string, string>
     */
    private function nightPrices(array $dates, NewUnitData $line, array $room, ChannelRevisionMapper $mapper): array
    {
        $days = is_array($room['days'] ?? null) ? $room['days'] : [];

        if ($dates !== [] && array_all($dates, static fn (string $date): bool => isset($days[$date]) && is_numeric($days[$date]))) {
            $mapped = [];

            foreach ($dates as $date) {
                $formatted = $mapper->money($days[$date]);

                if ($formatted !== null) {
                    $mapped[$date] = $formatted;
                }
            }

            if (count($mapped) === count($dates)) {
                return $mapped;
            }
        }

        if ($dates === [] || $line->overrideTotal === null) {
            return [];
        }

        $total = BigDecimal::of($line->overrideTotal);
        $even = $total->dividedBy(count($dates), 2, RoundingMode::Down);
        $prices = array_fill(0, count($dates) - 1, (string) $even->toScale(2));
        $prices[] = (string) $total->minus($even->multipliedBy(count($dates) - 1))->toScale(2);

        return array_combine($dates, $prices);
    }

    /**
     * @param  list<int>  $unitIds
     *
     * @throws ChannelRevisionRefused
     */
    private function cancelLive(User $actor, Reservation $reservation, array $unitIds, string $reason): void
    {
        $result = ($this->cancelUnits)($actor, $reservation, $unitIds, doNotCharge: true, reason: $reason);

        if ($result->isRefused()) {
            throw new ChannelRevisionRefused(__('Roommah could not cancel a room (:code).', ['code' => $result->refusal]));
        }
    }
}
