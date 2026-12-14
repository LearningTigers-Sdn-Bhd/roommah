<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Actions\Availability\ClaimInventory;
use App\Data\Reservations\NewReservationData;
use App\Data\Reservations\NewUnitData;
use App\Enums\BusinessDates\DocumentType;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Reservations\ReservationStatus;
use App\Enums\Reservations\StayType;
use App\Enums\Rooms\SellUnit;
use App\Exceptions\ActionRefused;
use App\Models\Companies\Company;
use App\Models\Guests\Guest;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\Availability\FreeUnits;
use App\Services\BusinessDates\NextDocumentNumber;
use App\Services\Reservations\MarketSegments;
use App\Services\Reservations\ReservationCreditGuard;
use App\Services\Reservations\ReservationShortCode;
use App\Services\Reservations\SalesPeople;
use Brick\Money\Money;
use Brick\Money\SplitMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Creates a reservation and all its units in one transaction, locking all touched room types in ascending ID order.
 */
final class CreateReservation
{
    public function __construct(
        private ClaimInventory $claimInventory,
        private AddUnit $addUnit,
        private NextDocumentNumber $nextDocumentNumber,
        private ReservationShortCode $reservationShortCode,
        private SyncRoutingRules $syncRoutingRules,
        private SalesPeople $salesPeople,
        private MarketSegments $marketSegments,
        private FreeUnits $freeUnits,
        private AssignBed $assignBed,
        private ReservationCreditGuard $creditGuard,
        private SetReservationPaymentSchedule $paymentSchedule,
    ) {}

    public function __invoke(?User $actor, Property $property, NewReservationData $data): ReservationResult
    {
        if ($data->units === []) {
            return ReservationResult::refused(ReservationResult::REFUSAL_UNITS_REQUIRED);
        }

        if (! Guest::query()->where('property_id', $property->id)->notMerged()->whereNull('anonymized_at')->whereKey($data->bookerGuestId)->exists()) {
            return ReservationResult::refused(ReservationResult::REFUSAL_BOOKER_NOT_FOUND);
        }

        if ($data->companyId !== null && ! Company::query()->where('property_id', $property->id)->where('status', CompanyStatus::Active)->whereKey($data->companyId)->exists()) {
            return ReservationResult::refused(ReservationResult::REFUSAL_COMPANY_NOT_AVAILABLE);
        }

        // Staff never pick the Booking Engine source; only a guest booking made without an actor may use the system one.
        if ($data->bookingSource->property_id !== $property->id
            || ! $data->bookingSource->is_active
            || ($data->bookingSource->type->isBookingEngine() && ($actor !== null || ! $data->bookingSource->is_system))) {
            return ReservationResult::refused(ReservationResult::REFUSAL_BOOKING_SOURCE_NOT_AVAILABLE);
        }

        if ($data->salesPersonId !== null && ! $this->salesPeople->isAvailable($property, $data->salesPersonId)) {
            return ReservationResult::refused(ReservationResult::REFUSAL_SALES_PERSON_NOT_AVAILABLE);
        }

        if ($data->marketSegmentId !== null && ! $this->marketSegments->isAvailable($property, $data->marketSegmentId)) {
            return ReservationResult::refused(ReservationResult::REFUSAL_MARKET_SEGMENT_NOT_AVAILABLE);
        }

        $stayTypes = array_unique(array_map(static fn (NewUnitData $line): string => $line->stayType->value, $data->units));

        if (count($stayTypes) > 1) {
            return ReservationResult::refused(ReservationResult::REFUSAL_STAY_TYPES_MIXED);
        }

        $isDayUse = $stayTypes === [StayType::DayUse->value];

        $execute = function (Collection $roomTypes) use ($actor, $property, $data, $isDayUse): ReservationResult {
            if ($data->companyId !== null) {
                // Held until commit so a second booking cannot price against the same headroom.
                $company = Company::query()->where('property_id', $property->id)->lockForUpdate()->find($data->companyId);

                // Suspension can commit between the first check and this lock.
                if ($company?->status !== CompanyStatus::Active) {
                    throw new ReservationRefused(ReservationResult::refused(ReservationResult::REFUSAL_COMPANY_NOT_AVAILABLE));
                }
            }

            $reservation = new Reservation([
                'booker_guest_id' => $data->bookerGuestId,
                'company_id' => $data->companyId,
                'group_name' => $data->groupName,
                'billing_mode' => $data->billingMode,
                'collected_taxes_payer' => $data->companyId === null ? null : $data->collectedTaxesPayer,
                'external_reference' => $data->externalReference,
                'notes' => $data->notes === null || trim($data->notes) === '' ? null : trim($data->notes),
            ]);
            $reservation->forceFill([
                'property_id' => $property->id,
                'booking_source_id' => $data->bookingSource->id,
                'sales_person_id' => $data->salesPersonId,
                'market_segment_id' => $data->marketSegmentId,
                'reference' => ($this->nextDocumentNumber)($property, DocumentType::Reservation)->reference,
                'short_code' => $this->reservationShortCode->generate($property),
                'status' => ReservationStatus::Confirmed,
                'created_by' => $actor?->id,
            ])->save();

            $roomCount = count(array_filter(
                $data->units,
                static fn (NewUnitData $line): bool => $line->stayType === StayType::Overnight
                    && $roomTypes->get($line->roomTypeId)?->sell_unit === SellUnit::Room,
            ));

            foreach ($data->units as $index => $line) {
                if (! $isDayUse && $line->wholeRoomId !== null) {
                    $this->addWholeRoom($actor, $reservation, $roomTypes->get($line->roomTypeId), $line, $index, $roomCount);

                    continue;
                }

                $count = $this->unitCount($roomTypes->get($line->roomTypeId), $line, $index);

                for ($i = 0; $i < $count; $i++) {
                    $result = ($this->addUnit)($actor, $reservation, $line, $index, $roomCount, inventoryAlreadyLocked: ! $isDayUse);

                    if ($result->isRefused()) {
                        throw new ReservationRefused($result);
                    }
                }
            }

            ($this->syncRoutingRules)($reservation);

            if ($data->companyId !== null && $actor !== null) {
                $company = Company::query()->where('property_id', $property->id)->findOrFail($data->companyId);
                $refusal = $this->creditGuard->check(
                    $actor,
                    $reservation,
                    $company,
                    $data->creditOverrideReason,
                    'reservation_created',
                );

                if ($refusal !== null) {
                    throw new ReservationRefused(ReservationResult::refused($refusal));
                }

                ($this->paymentSchedule)($reservation);
            }

            activity()
                ->performedOn($reservation)
                ->causedBy($actor)
                ->event('reservation.created')
                ->withProperties([
                    'property_id' => $property->id,
                    'reference' => $reservation->reference,
                    'booking_source_id' => $data->bookingSource->id,
                    'booking_source' => $data->bookingSource->name,
                    'sales_person_id' => $data->salesPersonId,
                    'market_segment_id' => $data->marketSegmentId,
                    'units' => $reservation->units()->count(),
                    'has_notes' => $reservation->notes !== null,
                ])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Reservation created');

            return ReservationResult::created($reservation);
        };

        try {
            if ($isDayUse) {
                return DB::transaction(static fn (): ReservationResult => $execute(collect()));
            }

            $claims = array_map(static fn (NewUnitData $line): array => [
                'room_type_id' => $line->roomTypeId,
                'arrival' => $line->arrivalDate,
                'departure' => $line->departureDate,
                'units' => max(1, $line->beds),
            ], $data->units);

            // Company before room types, the order of WithinCompanyCreditLimit, so the two cannot deadlock.
            return DB::transaction(function () use ($property, $data, $claims, $execute): ReservationResult {
                if ($data->companyId !== null) {
                    Company::query()->where('property_id', $property->id)->lockForUpdate()->find($data->companyId);
                }

                return $this->claimInventory->claimMany($property->id, $claims, $execute);
            });
        } catch (ReservationRefused $refused) {
            return $refused->result;
        } catch (ActionRefused $refused) {
            return ReservationResult::refused(match ($refused->errorCode) {
                'room_type_not_found' => ReservationResult::REFUSAL_ROOM_TYPE_NOT_FOUND,
                'invalid_stay_dates' => ReservationResult::REFUSAL_INVALID_STAY,
                default => ReservationResult::REFUSAL_NOT_AVAILABLE,
            }, 0);
        }
    }

    private function addWholeRoom(
        ?User $actor,
        Reservation $reservation,
        ?RoomType $roomType,
        NewUnitData $line,
        int $index,
        int $roomCount,
    ): void {
        $refuse = static fn (string $code): ReservationRefused => new ReservationRefused(ReservationResult::refused($code, $index));

        if ($roomType === null || $roomType->sell_unit !== SellUnit::Bed) {
            throw $refuse(ReservationResult::REFUSAL_WHOLE_ROOM_NOT_FOUND);
        }

        $room = Room::query()
            ->where('property_id', $reservation->property_id)
            ->where('room_type_id', $roomType->id)
            ->active()
            ->lockForUpdate()
            ->find($line->wholeRoomId);

        if ($room === null || ! Bed::query()->where('room_id', $room->id)->active()->exists()) {
            throw $refuse(ReservationResult::REFUSAL_WHOLE_ROOM_NOT_FOUND);
        }

        $whole = collect($this->freeUnits->wholeRooms($roomType, $line->arrivalDate, $line->departureDate))
            ->firstWhere('roomId', $room->id);

        if ($whole === null || $whole->bedIds === []) {
            throw $refuse(ReservationResult::REFUSAL_WHOLE_ROOM_NOT_FREE);
        }

        $shares = $line->overrideTotal === null
            ? array_fill(0, count($whole->bedIds), null)
            : array_map(
                static fn (Money $share): string => (string) $share->getAmount(),
                Money::of($line->overrideTotal, $reservation->property->settings->currency)->split(count($whole->bedIds), SplitMode::ToFirst),
            );

        foreach ($whole->bedIds as $position => $bedId) {
            $bedLine = clone $line;
            $bedLine->beds = 1;
            $bedLine->overrideTotal = $shares[$position];
            $result = ($this->addUnit)($actor, $reservation, $bedLine, $index, $roomCount, inventoryAlreadyLocked: true);

            if ($result->isRefused()) {
                throw new ReservationRefused($result);
            }

            $unit = $result->unit ?? throw new LogicException('AddUnit must return the created unit.');
            $unit->forceFill(['whole_room_id' => $room->id])->save();
            $assigned = ($this->assignBed)($actor, $unit, Bed::query()->findOrFail($bedId));

            if ($assigned->isRefused()) {
                throw $refuse(ReservationResult::REFUSAL_WHOLE_ROOM_NOT_FREE);
            }
        }
    }

    private function unitCount(?RoomType $roomType, NewUnitData $line, int $index): int
    {
        if ($roomType === null || $line->stayType === StayType::DayUse) {
            return 1;
        }

        if ($roomType->sell_unit === SellUnit::Bed) {
            if ($line->beds < 1) {
                throw new ReservationRefused(ReservationResult::refused(ReservationResult::REFUSAL_INVALID_STAY, $index));
            }

            return $line->beds;
        }

        if ($line->beds > 1) {
            throw new ReservationRefused(ReservationResult::refused(ReservationResult::REFUSAL_INVALID_STAY, $index));
        }

        return 1;
    }
}
