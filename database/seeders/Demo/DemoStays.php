<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Actions\FrontDesk\CancelUnit;
use App\Actions\FrontDesk\CheckInUnit;
use App\Actions\FrontDesk\CheckOutUnit;
use App\Actions\FrontDesk\MarkNoShow;
use App\Actions\NightAudit\RunNightAudit;
use App\Actions\Payments\RecordPayment;
use App\Actions\Reservations\CreateBooking;
use App\Actions\Rooms\UpdateRoomStatus;
use App\Data\Payments\NewPaymentData;
use App\Data\Reservations\NewBookingData;
use App\Data\Reservations\NewBookingGuestData;
use App\Data\Reservations\NewUnitData;
use App\Data\Reservations\UnitPickData;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\NightAudit\AuditStatus;
use App\Enums\NightAudit\AuditTrigger;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Reservations\BillingMode;
use App\Enums\Reservations\BookingSourceType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\HousekeepingStatus;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Property\Property;
use App\Models\Reservations\BookingSource;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\Room;
use App\Models\User;
use App\Services\FrontDesk\CheckOutSettlement;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Works one hotel day by day on a moved clock, from its opening day until today, through the real front desk Actions.
 * Today is left for the tester: departures are still in house and arrivals are not checked in.
 */
final class DemoStays
{
    private const int FUTURE_DAYS = 10;

    private const array GUESTS = [
        ['Nurul Aisyah', 'MY'], ['Daniel Tan', 'SG'], ['Jason Lim', 'MY'], ['Emily Clark', 'GB'], ['Farid Hassan', 'MY'],
        ['Yuki Sato', 'JP'], ['Siti Mariam', 'MY'], ['Liam Walker', 'AU'], ['Priya Nair', 'MY'], ['Chen Wei', 'CN'],
    ];

    public function __construct(
        private CreateBooking $createBooking,
        private CheckInUnit $checkIn,
        private CheckOutUnit $checkOut,
        private CheckOutSettlement $settlement,
        private RecordPayment $recordPayment,
        private CancelUnit $cancel,
        private MarkNoShow $noShow,
        private UpdateRoomStatus $updateRoomStatus,
        private RunNightAudit $runNightAudit,
    ) {}

    public function run(User $admin, Property $property, CarbonImmutable $now): void
    {
        $timeZone = $property->settings->time_zone;
        $today = CarbonImmutable::parse($now->setTimezone($timeZone)->toDateString());
        $opening = CarbonImmutable::parse(now()->setTimezone($timeZone)->toDateString());
        $plan = $this->plan($property, $opening, $today->addDays(self::FUTURE_DAYS));

        for ($day = $opening; $day->lt($today); $day = $day->addDay()) {
            Carbon::setTestNow(CarbonImmutable::parse($day->toDateString().' 11:00', $timeZone)->utc());
            $this->checkOutDepartures($admin, $property, $day);
            $this->cleanRooms($admin, $property);

            Carbon::setTestNow(CarbonImmutable::parse($day->toDateString().' 15:00', $timeZone)->utc());

            foreach (array_filter($plan, static fn (array $stay): bool => $stay['arrival']->equalTo($day)) as $number => $stay) {
                $this->arrive($admin, $property, $number, $stay);
            }

            // The audit closes the day after midnight. The last one must not run later than the real clock.
            $closing = CarbonImmutable::parse($day->addDay()->toDateString().' 00:05', $timeZone)->utc();
            Carbon::setTestNow($closing->min($now));
            $this->closeDay($admin, $property);
        }

        Carbon::setTestNow($now);

        foreach (array_filter($plan, static fn (array $stay): bool => $stay['arrival']->gte($today)) as $number => $stay) {
            $unit = $this->book($admin, $property, $number, $stay);

            if ($number % 9 === 4) {
                $this->done(($this->cancel)($admin, $unit, doNotCharge: true, reason: 'Guest changed plans')->refusal);
            }
        }
    }

    /**
     * One stay after another per room, with zero to two free nights between, so no room is double booked and some stay free.
     *
     * @return list<array{room: Room, arrival: CarbonImmutable, departure: CarbonImmutable}>
     */
    private function plan(Property $property, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $plan = [];
        $rooms = Room::query()->where('property_id', $property->id)->with('roomType')->orderBy('position')->get();

        foreach ($rooms as $index => $room) {
            $arrival = $from->addDays($index % 3);

            for ($turn = $index; $arrival->lte($until); $turn++) {
                $departure = $arrival->addDays(1 + $turn % 4);
                $plan[] = ['room' => $room, 'arrival' => $arrival, 'departure' => $departure];
                $arrival = $departure->addDays($turn % 3);
            }
        }

        return $plan;
    }

    /**
     * @param  array{room: Room, arrival: CarbonImmutable, departure: CarbonImmutable}  $stay
     */
    private function arrive(User $admin, Property $property, int $number, array $stay): void
    {
        $unit = $this->book($admin, $property, $number, $stay);

        if ($number % 11 === 5) {
            $this->done(($this->noShow)($admin, $unit)->refusal);

            return;
        }

        $this->done(($this->checkIn)($admin, $unit, withoutCard: true)->refusal);

        if ($number % 2 === 0) {
            $this->pay($admin, $unit, PaymentMethodType::Cash, PaymentPurpose::Advance, '100.00');
        }
    }

    /**
     * @param  array{room: Room, arrival: CarbonImmutable, departure: CarbonImmutable}  $stay
     */
    private function book(User $admin, Property $property, int $number, array $stay): ReservationUnit
    {
        [$name, $nationality] = self::GUESTS[$number % count(self::GUESTS)];
        $type = $stay['room']->roomType;
        $source = BookingSource::query()->where('property_id', $property->id)
            ->where('type', BookingSourceType::Direct)->ordered()->get();

        $result = ($this->createBooking)($admin, $property, new NewBookingData(
            bookingSource: $source[$number % $source->count()],
            units: [new NewUnitData(
                roomTypeId: $type->id,
                ratePlanId: $type->ratePlans()->firstOrFail()->id,
                arrivalDate: $stay['arrival'],
                departureDate: $stay['departure'],
                adults: 1 + $number % $type->max_adults,
            )],
            guests: [new NewBookingGuestData(profile: [
                'full_name' => $name,
                'nationality_code' => $nationality,
                'country_code' => $nationality,
            ], unitIndex: 0)],
            picks: [new UnitPickData(unitIndex: 0, roomId: $stay['room']->id)],
            billingMode: BillingMode::EachPays,
        ));
        $this->done($result->refusal);

        return ReservationUnit::query()->where('reservation_id', $result->reservation?->id)->sole();
    }

    private function checkOutDepartures(User $admin, Property $property, CarbonImmutable $day): void
    {
        $units = ReservationUnit::query()->where('property_id', $property->id)
            ->where('status', UnitStatus::CheckedIn)->whereDate('departure_date', $day->toDateString())->orderBy('id')->get();

        foreach ($units as $unit) {
            $balance = $this->settlement->balance($this->settlement->folios($unit));

            if ($balance->isPositive()) {
                $method = $unit->id % 2 === 0 ? PaymentMethodType::Card : PaymentMethodType::BankTransfer;
                $this->pay($admin, $unit, $method, PaymentPurpose::Settlement, (string) $balance->toScale(2));
            }

            $this->done(($this->checkOut)($admin, $unit)->refusal);
        }
    }

    private function pay(User $admin, ReservationUnit $unit, PaymentMethodType $type, PaymentPurpose $purpose, string $amount): void
    {
        $method = PaymentMethod::query()->where('property_id', $unit->property_id)
            ->where('type', $type)->where('active', true)->orderBy('id')->firstOrFail();

        $this->done(($this->recordPayment)($admin, $unit->reservation()->firstOrFail(), null, $unit, new NewPaymentData(
            paymentMethodId: $method->id,
            purpose: $purpose,
            amount: $amount,
            reference: "DEMO-{$unit->id}",
            idempotencyKey: "demo-{$unit->id}-{$purpose->value}",
        ))->refusal);
    }

    private function cleanRooms(User $admin, Property $property): void
    {
        $rooms = Room::query()->where('property_id', $property->id)
            ->whereRelation('status', 'status', HousekeepingStatus::Dirty->value)->orderBy('id')->get();

        foreach ($rooms as $room) {
            ($this->updateRoomStatus)($admin, $room, HousekeepingStatus::Clean);
        }
    }

    private function closeDay(User $admin, Property $property): void
    {
        $date = $property->businessDates()->orderByDesc('date')->firstOrFail();
        $audit = ($this->runNightAudit)($property, $date->id, AuditTrigger::Manual, $admin);

        $this->done($audit->status === AuditStatus::Completed ? null : 'night_audit_'.$audit->status->value);
    }

    private function done(?string $refusal): void
    {
        if ($refusal !== null) {
            throw new RuntimeException("Demo data stopped: {$refusal}.");
        }
    }
}
