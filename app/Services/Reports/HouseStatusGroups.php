<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\Reservations\StayType;
use App\Enums\Transportation\TransportChargeType;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Models\Reservations\ReservationUnit;
use App\Models\Transportation\UnitTransportLeg;

/**
 * The group of a room that leaves or arrives on the date: its boat by time, a charter or own boat, or Boat not set.
 * Without the Boats feature, and for a day use, the expected time. `order` always has three parts, because PHP
 * compares arrays of different lengths by count.
 */
final class HouseStatusGroups
{
    /**
     * @return array{key: string, label: string, order: array{int, string, string}, warning: bool}
     */
    public function movement(ReservationUnit $unit, TransportDirection $direction, bool $boats, ?UnitTransportLeg $leg): array
    {
        $isIn = $direction === TransportDirection::In;

        if (! $boats || $unit->stay_type === StayType::DayUse) {
            $time = substr($isIn ? $unit->arrival_time : $unit->departure_time, 0, 5);
            $label = $isIn ? __('In · :time', ['time' => $time]) : __('Out · :time', ['time' => $time]);

            return $this->group($direction->value.':'.$time, $label, [0, $isIn ? '1' : '0', $time]);
        }

        if ($leg !== null && $leg->departure !== null) {
            $leaves = substr($leg->departure->leaves_at, 0, 5);
            $key = 'departure:'.$leg->departure->id;

            return $this->group($key, $direction->label(TransportMode::Boat).' · '.$leaves, [0, $leaves, $direction->value]);
        }

        $mode = match ($leg?->charge_type) {
            TransportChargeType::Private => __('Charter'),
            TransportChargeType::Own => __('Own boat'),
            default => null,
        };

        if ($mode === null) {
            return $this->group('not-set:'.$direction->value, $isIn ? __('Boat not set · in') : __('Boat not set · out'), [2, $direction->value, ''], true);
        }

        $word = $isIn ? __('in') : __('out');

        return $this->group($mode.':'.$direction->value, $mode.' · '.$word, [1, $direction->value, $mode]);
    }

    /**
     * @param  array{int, string, string}  $order
     * @return array{key: string, label: string, order: array{int, string, string}, warning: bool}
     */
    public function group(string $key, string $label, array $order, bool $warning = false): array
    {
        return ['key' => $key, 'label' => $label, 'order' => $order, 'warning' => $warning];
    }
}
