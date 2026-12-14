<?php

declare(strict_types=1);

namespace App\Data\Reports;

use App\Enums\Reservations\RemarkKind;
use App\Enums\Reservations\StayType;
use App\Models\Reservations\ReservationRemark;
use App\Models\Reservations\ReservationUnit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * One row of a report that lists reservation units (Arrivals, Departures, In-house, Checked out). `key` is the
 * reservation unit id. Every column key is a property of this object, so the four reports share one row class and only
 * differ in their column lists.
 */
final class UnitStayRow extends Data implements ReportRow
{
    public function __construct(
        public int $key,
        public string $reservation,
        public string $guest,
        public ?string $phone,
        public string $arrival,
        public string $arrival_time,
        public string $departure,
        public string $departure_time,
        public ?string $checked_out_at,
        public int $nights,
        public ?string $stay_label,
        public string $room_type,
        public ?string $room,
        public string $unit,
        public string $guests,
        public int $adults,
        public int $children,
        public ?string $company,
        public string $status,
        public string $rate_plan,
        public string $source,
        public ?string $market_segment,
        public ?string $sales_person,
        public ?string $booked_by,
        public ?string $housekeeping_remarks,
        public ?string $dietary_remarks,
        public string $rate,
        public string $total,
        public string $paid,
        public string $billed,
        public string $balance,
    ) {}

    /**
     * @param  array{total: string, paid: string, billed: string, balance: string}  $money
     */
    public static function fromModel(ReservationUnit $unit, ?string $room, array $money, string $timeZone): self
    {
        $reservation = $unit->reservation;
        $remarks = $reservation->remarks->mapWithKeys(static fn (ReservationRemark $remark): array => [$remark->kind->value => $remark->body]);
        $nightCount = (int) $unit->getAttribute('nights_count');
        $nightsAmount = BigDecimal::of((string) ($unit->getAttribute('nights_sum_amount') ?? '0'));
        $primary = $unit->guests->firstWhere('is_primary', true) ?? $unit->guests->first();
        $occupant = $primary->guest ?? $reservation->booker;

        return new self(
            key: $unit->id,
            reservation: $reservation->reference,
            guest: $occupant->full_name,
            phone: $occupant->phone,
            arrival: $unit->arrival_date->toDateString(),
            arrival_time: substr($unit->arrival_time, 0, 5),
            departure: $unit->departure_date->toDateString(),
            departure_time: substr($unit->departure_time, 0, 5),
            checked_out_at: $unit->checked_out_at?->setTimezone($timeZone)->format('Y-m-d H:i'),
            nights: (int) $unit->arrival_date->diffInDays($unit->departure_date),
            stay_label: self::stayLabel($unit),
            room_type: $unit->roomType->name,
            room: $room,
            unit: $room === null ? $unit->roomType->name : "{$unit->roomType->name} / {$room}",
            guests: "{$unit->adults} / {$unit->children}",
            adults: $unit->adults,
            children: $unit->children,
            company: $reservation->company?->name,
            status: $unit->status->label(),
            rate_plan: $unit->ratePlan->name,
            source: $reservation->bookingSource->name,
            market_segment: $reservation->marketSegment?->name,
            sales_person: $reservation->salesPerson?->name,
            booked_by: $reservation->creator?->name,
            housekeeping_remarks: $remarks->get(RemarkKind::Housekeeping->value),
            dietary_remarks: $remarks->get(RemarkKind::Dietary->value),
            rate: (string) ($nightCount === 0
                ? $nightsAmount->toScale(2, RoundingMode::HalfUp)
                : $nightsAmount->dividedBy($nightCount, 2, RoundingMode::HalfUp)),
            total: $money['total'],
            paid: $money['paid'],
            billed: $money['billed'],
            balance: $money['balance'],
        );
    }

    /**
     * A day use has no night, so its hours say what it is; an overnight shows its night count.
     */
    private static function stayLabel(ReservationUnit $unit): ?string
    {
        if ($unit->stay_type !== StayType::DayUse) {
            return null;
        }

        $dayUse = $unit->dayUse;

        return $dayUse === null
            ? __('Day use')
            : __('Day use · :start–:end', ['start' => substr($dayUse->starts_at, 0, 5), 'end' => substr($dayUse->ends_at, 0, 5)]);
    }

    /**
     * @return array<string, string>
     */
    public function cells(): array
    {
        return [
            'reservation' => $this->reservation,
            'guest' => $this->guest,
            'phone' => $this->phone ?? '',
            'arrival' => $this->formatDate($this->arrival),
            'arrival_time' => $this->arrival_time,
            'departure' => $this->formatDate($this->departure),
            'departure_time' => $this->departure_time,
            'checked_out_at' => $this->checked_out_at === null ? '' : CarbonImmutable::parse($this->checked_out_at)->format('j M Y H:i'),
            'nights' => $this->stay_label ?? (string) $this->nights,
            'room_type' => $this->room_type,
            'room' => $this->room ?? '',
            'unit' => $this->unit,
            'guests' => $this->guests,
            'adults' => (string) $this->adults,
            'children' => (string) $this->children,
            'company' => $this->company ?? '',
            'status' => $this->status,
            'rate_plan' => $this->rate_plan,
            'source' => $this->source,
            'market_segment' => $this->market_segment ?? '',
            'sales_person' => $this->sales_person ?? '',
            'booked_by' => $this->booked_by ?? '',
            'housekeeping_remarks' => $this->housekeeping_remarks ?? '',
            'dietary_remarks' => $this->dietary_remarks ?? '',
            'rate' => $this->amount($this->rate),
            'total' => $this->amount($this->total),
            'paid' => $this->amount($this->paid),
            'billed' => $this->amount($this->billed),
            'balance' => $this->amount($this->balance),
        ];
    }

    /**
     * @return array<string, int|float|string>
     */
    public function values(): array
    {
        return [
            ...$this->cells(),
            'nights' => $this->nights,
            'adults' => $this->adults,
            'children' => $this->children,
            'rate' => (float) $this->rate,
            'total' => (float) $this->total,
            'paid' => (float) $this->paid,
            'billed' => (float) $this->billed,
            'balance' => (float) $this->balance,
            'arrival' => $this->arrival,
            'departure' => $this->departure,
            'checked_out_at' => $this->checked_out_at === null
                ? ''
                : CarbonImmutable::parse($this->checked_out_at)->format('Y-m-d H:i'),
        ];
    }

    private function formatDate(string $date): string
    {
        return CarbonImmutable::parse($date)->format('j M Y');
    }

    private function amount(string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
