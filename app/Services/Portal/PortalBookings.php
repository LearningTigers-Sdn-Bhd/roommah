<?php

declare(strict_types=1);

namespace App\Services\Portal;

use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Models\Companies\Company;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Support\SearchPattern;
use Brick\Math\BigDecimal;

/**
 * A company's own bookings, scoped by the link's company and property. Staff notes, room numbers and other
 * companies' figures are never read here.
 */
final class PortalBookings
{
    public function __construct(private PortalBookingRules $rules) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function list(Company $company, string $search = ''): array
    {
        $pattern = SearchPattern::contains(mb_strtolower($search));

        return array_values(Reservation::query()
            ->where('property_id', $company->property_id)
            ->where('company_id', $company->id)
            ->when(trim($search) !== '', static fn ($query) => $query->where(static fn ($inner) => $inner
                ->whereRaw('lower(reference) like ?', [$pattern])
                ->orWhereRaw('lower(coalesce(external_reference, \'\')) like ?', [$pattern])))
            ->with('units.nights')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (Reservation $reservation): array => $this->row($reservation, $company))
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Company $company, Reservation $reservation): array
    {
        $reservation->load(['units.roomType:id,name', 'units.ratePlan:id,name', 'units.guests.guest:id,full_name', 'units.nights']);

        $businessDate = $this->rules->today($reservation->property);
        $arrival = $this->rules->arrival($reservation);
        $freeUntil = $this->rules->freeUntil($reservation, $company);

        return [
            'id' => $reservation->id,
            'reference' => $reservation->reference,
            'external_reference' => $reservation->external_reference,
            'status' => $reservation->status->value,
            'status_label' => $reservation->status->label(),
            'arrival' => $arrival?->toDateString(),
            'departure' => $reservation->units->max(static fn (ReservationUnit $unit): string => $unit->departure_date->toDateString()),
            'units' => array_values($reservation->units->map(static fn (ReservationUnit $unit): array => [
                'room_type' => (string) $unit->roomType?->name,
                'rate_plan' => (string) $unit->ratePlan?->name,
                'adults' => $unit->adults,
                'children' => $unit->children,
                'arrival' => $unit->arrival_date->toDateString(),
                'departure' => $unit->departure_date->toDateString(),
                'status' => $unit->status->value,
                'guests' => array_values($unit->guests->map(static fn ($link): string => (string) $link->guest?->full_name)->all()),
            ])->all()),
            'total' => $this->bookingTotal($reservation, $company),
            'paid' => $this->bookingPaid($reservation, $company),
            'cancel_mode' => $this->rules->cancelMode($reservation, $company, $businessDate)->value,
            'free_until' => $freeUntil?->toDateString(),
            'can_edit_guests' => $this->rules->canEditGuests($reservation, $businessDate),
            'cancellation_requested' => $reservation->cancellation_requested_at !== null && $reservation->cancellation_resolved_at === null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Reservation $reservation, Company $company): array
    {
        $first = $reservation->units->first();

        return [
            'id' => $reservation->id,
            'reference' => $reservation->reference,
            'external_reference' => $reservation->external_reference,
            'arrival' => $first?->arrival_date->toDateString(),
            'departure' => $first?->departure_date->toDateString(),
            'units' => $reservation->units->count(),
            'status' => $reservation->status->value,
            'status_label' => $reservation->status->label(),
            'total' => $this->bookingTotal($reservation, $company),
            'cancellation_requested' => $reservation->cancellation_requested_at !== null && $reservation->cancellation_resolved_at === null,
        ];
    }

    private function bookingTotal(Reservation $reservation, Company $company): string
    {
        $total = BigDecimal::zero();

        foreach ($reservation->units as $unit) {
            foreach ($unit->nights as $night) {
                $total = $total->plus((string) $night->amount);
            }
        }

        return (string) $total->toScale(2);
    }

    private function bookingPaid(Reservation $reservation, Company $company): string
    {
        $folioIds = Folio::query()
            ->where('property_id', $company->property_id)
            ->where('reservation_id', $reservation->id)
            ->whereIn('type', [FolioType::Master->value, FolioType::ThirdParty->value])
            ->where('status', '!=', FolioStatus::Voided->value)
            ->where('payer_company_id', $company->id)
            ->pluck('id')
            ->map(intval(...))
            ->all();

        if ($folioIds === []) {
            return '0.00';
        }

        $paid = (string) FolioLine::query()
            ->where('property_id', $company->property_id)
            ->whereIn('folio_id', $folioIds)
            ->where('kind', 'payment')
            ->selectRaw('COALESCE(SUM(amount), 0)::numeric(14, 2) AS total')
            ->value('total');

        return (string) BigDecimal::of($paid)->negated()->toScale(2);
    }
}
