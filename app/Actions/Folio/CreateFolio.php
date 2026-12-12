<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Enums\BusinessDates\DocumentType;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Models\Companies\Company;
use App\Models\Folio\Folio;
use App\Models\Guests\Guest;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\BusinessDates\NextDocumentNumber;
use App\Services\Folio\Contracts\BillableReservation;
use App\Services\Folio\Contracts\BillableUnit;
use InvalidArgumentException;

/**
 * Opens a Unit, Master, or ThirdParty folio with a sequential property-scoped folio number.
 */
final class CreateFolio
{
    public function __construct(
        private NextDocumentNumber $nextDocumentNumber,
    ) {}

    public function __invoke(BillableReservation $reservation, ?BillableUnit $unit): Folio
    {
        if ($unit !== null && ($unit->unitReservationId() !== $reservation->reservationId() || $unit->unitPropertyId() !== $reservation->reservationPropertyId())) {
            throw new InvalidArgumentException('The reservation unit does not belong to the given reservation.');
        }

        return $unit === null
            ? $this->create($reservation, FolioType::Master, null, null, $reservation->reservationCompanyId())
            : $this->create($reservation, FolioType::Unit, $unit, $reservation->reservationBookerGuestId(), null);
    }

    public function thirdParty(
        BillableReservation $reservation,
        ?Guest $payerGuest,
        ?int $payerCompanyId = null,
        ?User $actor = null,
    ): Folio {
        if (($payerGuest === null) === ($payerCompanyId === null)) {
            throw new InvalidArgumentException('A third-party folio requires exactly one payer: a guest or a company.');
        }

        if ($payerGuest !== null && $payerGuest->property_id !== $reservation->reservationPropertyId()) {
            throw new InvalidArgumentException('The payer guest belongs to another property.');
        }

        if ($payerCompanyId !== null && ! Company::query()->where('property_id', $reservation->reservationPropertyId())->whereKey($payerCompanyId)->exists()) {
            throw new InvalidArgumentException('The payer company belongs to another property or does not exist.');
        }

        $folio = $this->create($reservation, FolioType::ThirdParty, null, $payerGuest?->id, $payerCompanyId);

        activity()
            ->performedOn($reservation->asModel())
            ->causedBy($actor)
            ->event('folio.third_party_created')
            ->withProperties([
                'property_id' => $reservation->reservationPropertyId(),
                'folio_id' => $folio->id,
                'number' => $folio->number,
                'payer_guest_id' => $folio->payer_guest_id,
                'payer_company_id' => $folio->payer_company_id,
            ])
            ->tap(static function (Activity $activity) use ($reservation): void {
                $activity->property_id = $reservation->reservationPropertyId();
            })
            ->log('Third-party folio created');

        return $folio;
    }

    private function create(
        BillableReservation $reservation,
        FolioType $type,
        ?BillableUnit $unit,
        ?int $payerGuestId,
        ?int $payerCompanyId,
    ): Folio {
        $number = ($this->nextDocumentNumber)($reservation->reservationProperty(), DocumentType::Folio);

        $folio = new Folio([
            'reservation_id' => $reservation->reservationId(),
            'reservation_unit_id' => $unit?->unitId(),
            'number' => $number->reference,
            'type' => $type,
            'status' => FolioStatus::Open,
            'payer_guest_id' => $payerGuestId,
            'payer_company_id' => $payerCompanyId,
        ]);
        $folio->property_id = $reservation->reservationPropertyId();
        $folio->save();

        return $folio;
    }
}
