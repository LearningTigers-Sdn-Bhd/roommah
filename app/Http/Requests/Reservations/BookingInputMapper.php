<?php

declare(strict_types=1);

namespace App\Http\Requests\Reservations;

use App\Data\Guests\IdentityDocumentInputData;
use App\Data\Reservations\NewAddOnData;
use App\Data\Reservations\NewBookingData;
use App\Data\Reservations\NewBookingGuestData;
use App\Data\Reservations\NewUnitData;
use App\Data\Reservations\UnitPickData;
use App\Enums\Guests\IdentityDocumentType;
use App\Enums\Reservations\BillingMode;
use App\Enums\Reservations\CollectedTaxesPayer;
use App\Enums\Reservations\StayType;
use App\Enums\Rooms\SellUnit;
use App\Http\Requests\Guests\GuestProfileRules;
use App\Models\Property\Property;
use App\Models\Reservations\BookingSource;
use App\Models\Rooms\Bed;
use App\Models\Rooms\RoomType;
use Carbon\CarbonImmutable;

/**
 * Maps validated StoreBookingRequest arrays into a typed NewBookingData value object.
 */
final class BookingInputMapper
{
    /**
     * @param  array<string, mixed>  $validated
     */
    public function map(Property $property, BookingSource $bookingSource, array $validated): NewBookingData
    {
        $arrival = CarbonImmutable::parse((string) $validated['arrival_date']);
        $stayType = StayType::tryFrom((string) ($validated['stay_type'] ?? '')) ?? StayType::Overnight;
        $isDayUse = $stayType === StayType::DayUse;
        $departure = $isDayUse ? $arrival : CarbonImmutable::parse((string) $validated['departure_date']);
        $bedTypes = $this->bedTypeMap($property, $validated['lines']);

        $units = [];
        $picks = [];
        $unitIndex = 0;

        foreach ($validated['lines'] as $line) {
            $roomTypeId = (int) $line['room_type_id'];
            $isBed = $bedTypes[$roomTypeId] ?? false;
            $wholeRoomId = $isBed && ! $isDayUse && ! empty($line['whole_room_id']) ? (int) $line['whole_room_id'] : null;
            $beds = match (true) {
                $wholeRoomId !== null => max(1, $this->activeBeds($property, $wholeRoomId)),
                $isBed => max(1, (int) ($line['beds'] ?? 1)),
                default => 1,
            };

            $units[] = new NewUnitData(
                roomTypeId: $roomTypeId,
                ratePlanId: (int) $line['rate_plan_id'],
                arrivalDate: $arrival,
                departureDate: $departure,
                arrivalTime: $validated['arrival_time'] ?? null,
                departureTime: $validated['departure_time'] ?? null,
                stayType: $stayType,
                startTime: $isDayUse ? ($validated['start_time'] ?? null) : null,
                hours: $isDayUse && isset($line['hours']) ? (int) $line['hours'] : null,
                roomId: $isDayUse && isset($line['room_id']) ? (int) $line['room_id'] : null,
                adults: (int) $line['adults'],
                childAges: array_values(array_map(intval(...), $line['child_ages'] ?? [])),
                beds: $beds,
                discountId: isset($line['discount_id']) ? (int) $line['discount_id'] : null,
                overrideTotal: $line['override_total'] ?? null,
                overrideReason: $line['override_reason'] ?? null,
                restrictionOverrideReason: $line['restriction_override_reason'] ?? null,
                addOns: array_values(array_map(static fn (array $addOn): NewAddOnData => new NewAddOnData(
                    chargeItemId: (int) $addOn['charge_item_id'],
                    quantity: isset($addOn['quantity']) ? (int) $addOn['quantity'] : null,
                    unitAmount: $addOn['unit_amount'] ?? null,
                    serviceDate: isset($addOn['service_date']) ? CarbonImmutable::parse((string) $addOn['service_date']) : null,
                ), $line['add_ons'] ?? [])),
                wholeRoomId: $wholeRoomId,
            );

            for ($bed = 0; $bed < $beds; $bed++) {
                if (! $isDayUse && $wholeRoomId === null) {
                    $picks[] = $isBed
                        ? new UnitPickData($unitIndex, bedId: isset($line['bed_ids'][$bed]) ? (int) $line['bed_ids'][$bed] : null)
                        : new UnitPickData($unitIndex, roomId: isset($line['room_id']) ? (int) $line['room_id'] : null);
                }

                $unitIndex++;
            }
        }

        return new NewBookingData(
            bookingSource: $bookingSource,
            units: $units,
            guests: $this->mapGuests($property, $validated['guests']),
            picks: $picks,
            billingMode: BillingMode::tryFrom((string) ($validated['billing_mode'] ?? '')) ?? BillingMode::MasterPays,
            collectedTaxesPayer: CollectedTaxesPayer::tryFrom((string) ($validated['collected_taxes_payer'] ?? '')),
            externalReference: $validated['external_reference'] ?? null,
            groupName: $validated['group_name'] ?? null,
            companyId: isset($validated['company_id']) ? (int) $validated['company_id'] : null,
            notes: $validated['notes'] ?? null,
            salesPersonId: isset($validated['sales_person_id']) ? (int) $validated['sales_person_id'] : null,
            marketSegmentId: isset($validated['market_segment_id']) ? (int) $validated['market_segment_id'] : null,
            creditOverrideReason: isset($validated['credit_override_reason']) ? (string) $validated['credit_override_reason'] : null,
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return list<int>
     */
    public function unitsPerLine(Property $property, array $lines): array
    {
        $bedTypes = $this->bedTypeMap($property, $lines);

        return array_values(array_map(
            static fn (array $line): int => ($bedTypes[(int) ($line['room_type_id'] ?? 0)] ?? false)
                ? max(1, (int) ($line['beds'] ?? 1))
                : 1,
            $lines,
        ));
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $tabs
     * @return list<NewBookingGuestData>
     */
    private function mapGuests(Property $property, array $tabs): array
    {
        $region = $property->country_code ?? 'MY';
        ksort($tabs);

        return array_map(static fn (array $tab): NewBookingGuestData => new NewBookingGuestData(
            guestId: empty($tab['guest_id']) ? null : (int) $tab['guest_id'],
            profile: GuestProfileRules::attributes($tab, $region),
            updateProfile: (bool) ($tab['update_profile'] ?? false),
            unitIndex: isset($tab['stays_in']) ? (int) $tab['stays_in'] : null,
            identity: empty($tab['guest_id']) && filled($tab['identity_number'] ?? null)
                ? new IdentityDocumentInputData(
                    IdentityDocumentType::from((string) $tab['identity_type']),
                    (string) $tab['identity_number'],
                    ($tab['identity_country_code'] ?? null) ?: null,
                    null,
                )
                : null,
        ), array_values($tabs));
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, bool>
     */
    private function bedTypeMap(Property $property, array $lines): array
    {
        $ids = array_values(array_unique(array_map(
            static fn (array $line): int => (int) ($line['room_type_id'] ?? 0),
            $lines,
        )));

        return RoomType::query()
            ->where('property_id', $property->id)
            ->whereIn('id', $ids)
            ->get(['id', 'sell_unit'])
            ->mapWithKeys(static fn (RoomType $type): array => [$type->id => $type->sell_unit === SellUnit::Bed])
            ->all();
    }

    private function activeBeds(Property $property, int $roomId): int
    {
        return Bed::query()
            ->active()
            ->where('room_id', $roomId)
            ->whereHas('room', static fn ($rooms) => $rooms->where('property_id', $property->id))
            ->count();
    }
}
