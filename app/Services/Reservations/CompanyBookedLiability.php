<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Reservations\ReservationStatus;
use App\Models\Companies\Company;
use App\Models\Folio\Folio;
use App\Models\Reservations\Reservation;
use Brick\Math\BigDecimal;

/**
 * The charges a company still has to receive on its live bookings: the unposted scheduled rows on the folios it
 * pays, for reservations that are not closed or already invoiced. It lets the credit check count a booking that
 * was confirmed but not yet posted, so two affordable bookings cannot both pass while their sum is over the limit.
 */
final class CompanyBookedLiability
{
    public function __construct(private ScheduledFolioRows $scheduledRows) {}

    public function forCompany(Company $company, ?int $excludeReservationId = null): string
    {
        $reservations = Reservation::query()
            ->where('property_id', $company->property_id)
            ->where('company_id', $company->id)
            ->whereIn('status', [ReservationStatus::Confirmed->value, ReservationStatus::InHouse->value])
            ->when($excludeReservationId !== null, static fn ($query) => $query->whereKeyNot($excludeReservationId))
            ->with('property.settings', 'units')
            ->orderBy('id')
            ->get();

        $total = BigDecimal::zero();

        foreach ($reservations as $reservation) {
            $folioIds = Folio::query()
                ->where('property_id', $company->property_id)
                ->where('reservation_id', $reservation->id)
                ->whereIn('type', [FolioType::Master->value, FolioType::ThirdParty->value])
                ->where('status', FolioStatus::Open->value)
                ->where('payer_company_id', $company->id)
                ->pluck('id')
                ->map(intval(...))
                ->all();

            if ($folioIds === []) {
                continue;
            }

            $projection = $this->scheduledRows->forReservation($reservation->property, $reservation);

            foreach ($folioIds as $folioId) {
                $total = $total->plus($projection->totalForFolio($folioId, null));
            }
        }

        return (string) $total->toScale(2);
    }
}
