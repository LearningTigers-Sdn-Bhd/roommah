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
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\BusinessDates\NextDocumentNumber;
use App\Services\Reservations\MarketSegments;
use App\Services\Reservations\ReservationShortCode;
use App\Services\Reservations\SalesPeople;
use Illuminate\Support\Collection;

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

        if ($data->bookingSource->property_id !== $property->id || ! $data->bookingSource->is_active || $data->bookingSource->type->isBookingEngine()) {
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

        $claims = array_map(static fn (NewUnitData $line): array => [
            'room_type_id' => $line->roomTypeId,
            'arrival' => $line->arrivalDate,
            'departure' => $line->departureDate,
            'units' => max(1, $line->beds),
        ], $data->units);

        try {
            return $this->claimInventory->claimMany(
                $property->id,
                $claims,
                function (Collection $roomTypes) use ($actor, $property, $data): ReservationResult {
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
                        $count = $this->unitCount($roomTypes->get($line->roomTypeId), $line, $index);

                        for ($i = 0; $i < $count; $i++) {
                            $result = ($this->addUnit)($actor, $reservation, $line, $index, $roomCount, inventoryAlreadyLocked: true);

                            if ($result->isRefused()) {
                                throw new ReservationRefused($result);
                            }
                        }
                    }

                    ($this->syncRoutingRules)($reservation);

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
                },
            );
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
