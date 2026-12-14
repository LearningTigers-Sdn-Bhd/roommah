<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Commissions\RecordDueCommissions;
use App\Enums\Reservations\UnitStatus;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

final class RecordDueCommissionsCommand extends Command
{
    protected $signature = 'commissions:record-due';

    protected $description = 'Reconcile earned booking and channel commissions';

    public function handle(RecordDueCommissions $record): int
    {
        $ended = array_values(array_filter(UnitStatus::cases(), fn (UnitStatus $status): bool => $status->hasEnded()));

        foreach (Property::query()->with('settings')->lazyById() as $property) {
            foreach ($this->candidates($property, $ended)->lazyById() as $reservation) {
                $record($property, $reservation->id);
            }
        }

        return self::SUCCESS;
    }

    /** @param list<UnitStatus> $ended
     * @return Builder<Reservation>
     */
    private function candidates(Property $property, array $ended): Builder
    {
        $recent = now()->subHours(3);

        return Reservation::query()->where('property_id', $property->id)
            ->whereHas('units')->whereDoesntHave('units', fn (Builder $units) => $units->whereNotIn('status', $ended))
            ->where(fn (Builder $query) => $query
                ->whereHas('units', fn (Builder $units) => $units->where('departure_date', '>=', today()->subDays(90)->toDateString()))
                ->orWhereHas('units', fn (Builder $units) => $units->where('updated_at', '>=', $recent))
                ->orWhereExists(fn (QueryBuilder $lines) => $lines->from('folio_lines')->join('folios', 'folios.id', '=', 'folio_lines.folio_id')
                    ->where('folio_lines.property_id', $property->id)->whereColumn('folios.reservation_id', 'reservations.id')->where('folio_lines.created_at', '>=', $recent))
                ->orWhereExists(fn (QueryBuilder $refunds) => $refunds->from('gateway_refunds')->join('gateway_payments', 'gateway_payments.id', '=', 'gateway_refunds.gateway_payment_id')
                    ->join('booking_holds', 'booking_holds.id', '=', 'gateway_payments.booking_hold_id')->where('gateway_refunds.property_id', $property->id)
                    ->whereColumn('booking_holds.reservation_id', 'reservations.id')->where('gateway_refunds.updated_at', '>=', $recent)))
            ->where(fn (Builder $sources) => $sources
                ->whereExists(fn (QueryBuilder $holds) => $holds->from('booking_holds')->where('property_id', $property->id)->whereColumn('reservation_id', 'reservations.id'))
                ->orWhereExists(fn (QueryBuilder $revisions) => $revisions->from('channel_booking_revisions')->join('channel_properties', 'channel_properties.id', '=', 'channel_booking_revisions.channel_property_id')
                    ->where('channel_properties.property_id', $property->id)->whereColumn('channel_booking_revisions.reservation_id', 'reservations.id')));
    }
}
