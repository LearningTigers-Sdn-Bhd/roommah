<?php

declare(strict_types=1);

namespace App\Services\Events;

use App\Enums\Catalogues\TransactionKind;
use App\Enums\Facilities\FacilityBookingStatus;
use App\Enums\Folio\FolioStatus;
use App\Models\Events\Event;
use App\Models\Facilities\FacilityBooking;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;
use App\Services\Facilities\ReservationFacilities;
use Brick\Math\BigDecimal;

/**
 * The event's bookings and its booking summary: facility lines, the posted lines of its folio and the totals.
 * It writes nothing. A company payer may ask for the summary without prices.
 */
final class EventBookingSummary
{
    public function __construct(private readonly ReservationFacilities $facilities) {}

    /**
     * Every facility booking of the event, Cancelled ones last.
     *
     * @return list<array<string, mixed>>
     */
    public function bookings(Event $event): array
    {
        $bookings = FacilityBooking::query()->where('property_id', $event->property_id)->where('event_id', $event->id)->with('facility')
            ->orderByRaw('status = ?', [FacilityBookingStatus::Cancelled->value])
            ->orderBy('booking_date')->orderBy('starts_at')->orderBy('id')->get();
        $posted = FolioLine::query()->where('property_id', $event->property_id)
            ->whereIn('idempotency_key', $bookings->map(static fn (FacilityBooking $booking): string => 'facility:'.$booking->id))
            ->pluck('id', 'idempotency_key');

        return array_values($bookings->map(fn (FacilityBooking $booking): array => $this->facilities->row($booking, $posted->has('facility:'.$booking->id)))->values()->all());
    }

    /**
     * @param  bool  $withPrices  False asks for the summary without prices. An event with no company payer ignores it.
     * @return array<string, mixed>
     */
    public function for(Property $property, Event $event, bool $withPrices = true): array
    {
        $event->loadMissing(['payerGuest:id,full_name', 'payerCompany:id,name']);
        $showPrices = $withPrices || $event->payer_company_id === null;
        $bookings = array_values(array_filter($this->bookings($event), static fn (array $row): bool => $row['status'] !== FacilityBookingStatus::Cancelled->value));
        $summary = [
            'reference' => $event->number,
            'name' => $event->name,
            'status' => $event->status->value,
            'statusLabel' => $event->status->label(),
            'payerName' => $event->payerGuest->full_name ?? $event->payerCompany->name ?? '',
            'startsOn' => $event->starts_on->toDateString(),
            'endsOn' => $event->ends_on->toDateString(),
            'currency' => $property->settings->currency,
            'showPrices' => $showPrices,
        ];

        if (! $showPrices) {
            return [...$summary, 'facilities' => array_map(static fn (array $row): array => [...$row, 'unitAmount' => null, 'amount' => null], $bookings),
                'lines' => [], 'charges' => null, 'paid' => null, 'balance' => null, 'scheduledBeforeTax' => null];
        }

        return [...$summary, 'facilities' => $bookings, ...$this->money($property, $event, $bookings)];
    }

    /**
     * @param  list<array<string, mixed>>  $bookings
     * @return array<string, mixed>
     */
    private function money(Property $property, Event $event, array $bookings): array
    {
        $folioIds = Folio::query()->where('property_id', $property->id)->where('event_id', $event->id)
            ->where('status', '!=', FolioStatus::Voided)->pluck('id');
        $lines = FolioLine::query()->where('property_id', $property->id)->whereIn('folio_id', $folioIds)
            ->orderBy('posting_date')->orderBy('id')->get(['id', 'kind', 'description', 'amount', 'posting_date']);
        $paid = BigDecimal::zero();
        $balance = BigDecimal::zero();
        foreach ($lines as $line) {
            $balance = $balance->plus($line->amount);
            if ($line->kind === TransactionKind::Payment) {
                $paid = $paid->minus($line->amount);
            }
        }
        $scheduled = BigDecimal::zero();
        foreach ($bookings as $row) {
            if ($row['status'] === FacilityBookingStatus::Confirmed->value && ! $row['posted'] && $row['amount'] !== null) {
                $scheduled = $scheduled->plus((string) $row['amount']);
            }
        }

        return [
            'lines' => $lines->map(static fn (FolioLine $line): array => [
                'id' => $line->id, 'date' => $line->posting_date->toDateString(), 'kind' => $line->kind->value,
                'description' => $line->description, 'amount' => $line->amount,
            ])->values()->all(),
            'charges' => (string) $balance->plus($paid)->toScale(2),
            'paid' => (string) $paid->toScale(2),
            'balance' => (string) $balance->toScale(2),
            'scheduledBeforeTax' => (string) $scheduled->toScale(2),
        ];
    }
}
