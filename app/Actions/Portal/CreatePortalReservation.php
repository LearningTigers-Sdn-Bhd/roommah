<?php

declare(strict_types=1);

namespace App\Actions\Portal;

use App\Actions\Reservations\CreateBooking;
use App\Actions\Reservations\ReservationResult;
use App\Data\Reservations\NewBookingData;
use App\Data\Reservations\NewBookingGuestData;
use App\Data\Reservations\NewUnitData;
use App\Enums\Reservations\BillingMode;
use App\Enums\Reservations\BookingSourceType;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Models\Reservations\BookingSource;
use App\Models\User;
use App\Services\Portal\PortalQuote;
use App\Services\Reservations\BookingSourceOptions;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Creates a confirmed booking for a company user. The company is the link's company, billing is Master pays,
 * prices come from the server, and the total the page showed is checked again. A suspended company cannot book.
 */
final class CreatePortalReservation
{
    public const string REFUSAL_PRICE_CHANGED = 'price_changed';

    public function __construct(
        private CreateBooking $createBooking,
        private PortalQuote $quote,
        private BookingSourceOptions $sources,
    ) {}

    /**
     * @param  list<array{room_type_id: int, rate_plan_id: int, adults: int, child_ages: list<int>, beds: int}>  $lines
     * @param  list<array<string, mixed>>  $guests  One per room or bed, in line order.
     */
    public function __invoke(
        User $actor,
        Property $property,
        Company $company,
        CarbonImmutable $arrival,
        CarbonImmutable $departure,
        array $lines,
        array $guests,
        string $expectedTotal,
        ?string $externalReference,
    ): ReservationResult|string {
        $priced = $this->quote->price($property, $company, $arrival, $departure, $lines);

        if (is_string($priced)) {
            return $priced;
        }

        if (! BigDecimal::of($expectedTotal)->isEqualTo($priced['total'])) {
            return self::REFUSAL_PRICE_CHANGED;
        }

        $source = $this->portalSource($property);

        if (! $source instanceof BookingSource) {
            return PortalQuote::REFUSAL_NOT_AVAILABLE;
        }

        // One line per unit type; CreateReservation expands a bed line into one unit per bed.
        $units = array_map(static fn (array $line): NewUnitData => new NewUnitData(
            roomTypeId: $line['room_type_id'],
            ratePlanId: $line['rate_plan_id'],
            arrivalDate: $arrival,
            departureDate: $departure,
            adults: $line['adults'],
            childAges: $line['child_ages'],
            beds: $line['beds'],
        ), $lines);

        $result = ($this->createBooking)($actor, $property, new NewBookingData(
            bookingSource: $source,
            units: $units,
            guests: array_map(static fn (array $profile, int $unit): NewBookingGuestData => new NewBookingGuestData(profile: $profile, unitIndex: $unit), $guests, array_keys($guests)),
            billingMode: BillingMode::MasterPays,
            companyId: $company->id,
            externalReference: $externalReference,
        ));

        return $result->isRefused()
            ? ReservationResult::refused((string) $result->refusal)
            : ReservationResult::created($result->reservation);
    }

    private function portalSource(Property $property): ?BookingSource
    {
        foreach ($this->sources->allForProperty($property) as $option) {
            if ($option['type'] === BookingSourceType::Company->value) {
                return BookingSource::query()->where('property_id', $property->id)->find($option['id']);
            }
        }

        return null;
    }
}
