<?php

declare(strict_types=1);

namespace App\Services\Commissions;

use App\Data\Commissions\CommissionBookingAmountsData;
use App\Data\Commissions\CommissionBookingFilters;
use App\Data\Commissions\CommissionBookingRowData;
use App\Enums\Commissions\CommissionEntryType;
use App\Enums\Commissions\CommissionService;
use App\Support\SearchPattern;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use stdClass;

final class CommissionBookings
{
    /** @return LengthAwarePaginator<int, CommissionBookingRowData> */
    public function paginate(CommissionBookingFilters $filters, int $perPage = 25): LengthAwarePaginator
    {
        $stays = DB::table('reservation_units')
            ->whereColumn('reservation_id', 'booking.reservation_id')
            ->whereColumn('property_id', 'booking.property_id');

        return DB::query()->fromSub($this->grouped($filters), 'booking')
            ->join('properties as property', 'property.id', '=', 'booking.property_id')
            ->join('reservations as reservation', 'reservation.id', '=', 'booking.reservation_id')
            ->join('guests as guest', 'guest.id', '=', 'reservation.booker_guest_id')
            ->join('booking_sources as source', 'source.id', '=', 'reservation.booking_source_id')
            ->select('booking.reservation_id', 'booking.property_id', 'booking.currency', 'reservation.reference', 'reservation.created_at',
                'property.name as property_name', 'guest.full_name as guest_name', 'source.name as source_name')
            ->selectRaw('booking.value::text as value, booking.outstanding::text as outstanding, booking.booking_engine::text as booking_engine, booking.channel_manager::text as channel_manager')
            ->selectSub((clone $stays)->selectRaw('min(arrival_date)'), 'check_in')
            ->selectSub($stays->selectRaw('max(departure_date)'), 'check_out')
            ->orderBy('booking.currency')->orderByDesc('booking.last_due')->orderByDesc('booking.reservation_id')
            ->paginate($perPage)->withQueryString()->through(CommissionBookingRowData::fromRow(...));
    }

    /** @return list<CommissionBookingAmountsData> */
    public function totals(CommissionBookingFilters $filters): array
    {
        $rows = DB::query()->fromSub($this->grouped($filters), 'booking')->select('currency')
            ->selectRaw('sum(value)::text as value, sum(outstanding)::text as outstanding, sum(booking_engine)::text as booking_engine, sum(channel_manager)::text as channel_manager')
            ->groupBy('currency')->orderBy('currency')->get()->map(CommissionBookingAmountsData::fromRow(...));

        return array_values($rows->all());
    }

    /** @return list<array{value: string, label: string}> */
    public function propertyOptions(): array
    {
        $properties = DB::table('properties')->whereExists(fn (Builder $entries) => $entries->from('commission_entries')
            ->whereColumn('commission_entries.property_id', 'properties.id'))
            ->orderBy('name')->orderBy('id')->get(['id', 'name'])
            ->map(static fn (stdClass $property): array => ['value' => (string) $property->id, 'label' => $property->name]);

        return array_values($properties->all());
    }

    private function grouped(CommissionBookingFilters $filters): Builder
    {
        $commission = CommissionEntryType::Commission->value;
        $query = DB::table('commission_entries as entry')
            ->join('reservations as matched', fn (JoinClause $join) => $join->on('matched.id', '=', 'entry.reservation_id')
                ->on('matched.property_id', '=', 'entry.property_id'))
            ->join('property_settings as settings', 'settings.property_id', '=', 'entry.property_id')
            ->whereBetween('entry.due_date', [$filters->from, $filters->to])
            ->when($filters->propertyId !== null, fn (Builder $query) => $query->where('entry.property_id', $filters->propertyId))
            ->select('entry.property_id', 'entry.reservation_id', 'settings.currency')
            ->selectRaw('max(entry.due_date) as last_due, sum(entry.amount) as outstanding')
            ->selectRaw('coalesce(sum(entry.amount) filter (where entry.type = ?), sum(entry.base_amount) filter (where entry.type = ?), 0.00) as value', [
                CommissionEntryType::Collected->value, $commission,
            ])
            ->groupBy('entry.property_id', 'entry.reservation_id', 'settings.currency');

        foreach (CommissionService::cases() as $service) {
            $query->selectRaw("coalesce(-sum(entry.amount) filter (where entry.type = ? and entry.service = ?), 0.00) as {$service->value}", [$commission, $service->value]);
        }

        if ($filters->service !== null) {
            // Filter bookings, not lines: outstanding includes the booking's other services and payments.
            $query->havingRaw('count(*) filter (where entry.type = ? and entry.service = ?) > 0', [$commission, $filters->service->value]);
        }

        if ($filters->search !== null) {
            $this->search($query, SearchPattern::contains($filters->search));
        }

        return $query;
    }

    private function search(Builder $query, string $pattern): void
    {
        $query->where(fn (Builder $matching) => $matching->where('matched.reference', 'ilike', $pattern)
            ->orWhereExists(fn (Builder $guests) => $guests->from('guests')
                ->whereColumn('guests.id', 'matched.booker_guest_id')
                ->whereColumn('guests.property_id', 'matched.property_id')
                ->where('guests.full_name', 'ilike', $pattern)));
    }
}
