<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

final class BookingMovement
{
    /**
     * @return array{key: string, unit_id: int, kind: string, at: CarbonImmutable, arrival: string, departure: string, previous_arrival: ?string, previous_departure: ?string, nights: int, revenue: string, nights_change: int, revenue_change: string, reason: ?string}
     */
    public static function newBooking(ReservationUnit $unit, CarbonImmutable $at): array
    {
        $revenue = Money::format((string) ($unit->getAttribute('nights_sum_amount') ?? '0'));
        $nights = (int) $unit->arrival_date->diffInDays($unit->departure_date);

        return [
            'key' => 'new:'.$unit->id,
            'unit_id' => $unit->id,
            'kind' => __('New booking'),
            'at' => $at,
            'arrival' => $unit->arrival_date->toDateString(),
            'departure' => $unit->departure_date->toDateString(),
            'previous_arrival' => null,
            'previous_departure' => null,
            'nights' => $nights,
            'revenue' => $revenue,
            'nights_change' => $nights,
            'revenue_change' => $revenue,
            'reason' => null,
        ];
    }

    /**
     * @return array{key: string, unit_id: int, kind: string, at: CarbonImmutable, arrival: string, departure: string, previous_arrival: ?string, previous_departure: ?string, nights: int, revenue: string, nights_change: int, revenue_change: string, reason: ?string}
     */
    public static function fromEvent(Activity $event, ReservationUnit $unit, CarbonImmutable $at): array
    {
        $properties = $event->properties;
        $reason = $properties->get('reason');
        $kind = match ((string) $event->event) {
            'reservation.unit_cancelled' => __('Cancellation'),
            'reservation.unit_no_show' => __('No-show'),
            default => __('Amendment'),
        };

        if ((string) $event->event === 'reservation.unit_dates_changed') {
            $arrival = (string) ($properties->get('arrival_date') ?? $unit->arrival_date->toDateString());
            $departure = (string) ($properties->get('departure_date') ?? $properties->get('new_departure') ?? $unit->departure_date->toDateString());
            $previousArrival = (string) ($properties->get('previous_arrival_date') ?? $arrival);
            $previousDeparture = (string) ($properties->get('previous_departure_date') ?? $properties->get('old_departure') ?? $departure);
            $total = Money::format((string) ($properties->get('total') ?? $unit->getAttribute('nights_sum_amount') ?? '0'));

            return [
                'key' => 'amendment:'.$event->id,
                'unit_id' => $unit->id,
                'kind' => $kind,
                'at' => $at,
                'arrival' => $arrival,
                'departure' => $departure,
                'previous_arrival' => $previousArrival,
                'previous_departure' => $previousDeparture,
                'nights' => (int) CarbonImmutable::parse($arrival)->diffInDays(CarbonImmutable::parse($departure)),
                'revenue' => $total,
                'nights_change' => (int) CarbonImmutable::parse($arrival)->diffInDays(CarbonImmutable::parse($departure))
                    - (int) CarbonImmutable::parse($previousArrival)->diffInDays(CarbonImmutable::parse($previousDeparture)),
                'revenue_change' => Money::format(BigDecimal::of($total)->minus((string) ($properties->get('previous_total') ?? $total))),
                'reason' => is_string($reason) && $reason !== '' ? $reason : null,
            ];
        }

        $revenue = Money::format((string) ($unit->getAttribute('nights_sum_amount') ?? '0'));
        $nights = (int) $unit->arrival_date->diffInDays($unit->departure_date);

        return [
            'key' => ((string) $event->event === 'reservation.unit_no_show' ? 'no-show:' : 'cancel:').$event->id,
            'unit_id' => $unit->id,
            'kind' => $kind,
            'at' => $at,
            'arrival' => $unit->arrival_date->toDateString(),
            'departure' => $unit->departure_date->toDateString(),
            'previous_arrival' => null,
            'previous_departure' => null,
            'nights' => $nights,
            'revenue' => $revenue,
            'nights_change' => -$nights,
            'revenue_change' => Money::format(BigDecimal::of($revenue)->negated()),
            'reason' => is_string($reason) && $reason !== '' ? $reason : null,
        ];
    }
}
