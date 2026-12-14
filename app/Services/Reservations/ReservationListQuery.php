<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Data\Reservations\ReservationListFiltersData;
use App\Enums\Reservations\ReservationStatus;
use App\Enums\Reservations\ReservationViewRule;
use App\Enums\Reservations\UnitStatus;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Support\SearchPattern;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Shared property-scoped reservation list query used by the list page, tab counts, and exports.
 */
final class ReservationListQuery
{
    public const int PER_PAGE = 24;

    private const array SORT_COLUMNS = [
        'arrival' => 'stay.first_arrival',
        'departure' => 'stay.last_departure',
        'reference' => 'reservations.reference',
        'total' => 'stay_total',
        'balance' => 'coalesce(ledger.balance, 0)',
        'booked' => 'reservations.created_at',
    ];

    public function __construct(
        private UnitRules $unitRules,
        private ReservationMoney $money,
    ) {}

    /**
     * @return Builder<Reservation>
     */
    public function build(Property $property, ReservationListFiltersData $filters, bool $canViewGuests = true): Builder
    {
        $holding = array_map(static fn (UnitStatus $s): string => $s->value, UnitStatus::holdingInventory());
        $placeholders = implode(',', array_fill(0, count($holding), '?'));

        $staySub = DB::table('reservation_units')
            ->where('property_id', $property->id)
            ->groupBy('reservation_id')
            ->selectRaw(
                "reservation_id,
                coalesce(min(arrival_date) filter (where status in ({$placeholders})), min(arrival_date)) as first_arrival,
                coalesce(max(departure_date) filter (where status in ({$placeholders})), max(departure_date)) as last_departure,
                count(*) filter (where status in ({$placeholders})) as live_unit_count,
                coalesce(sum(adults) filter (where status in ({$placeholders})), 0) as total_adults,
                coalesce(sum(children) filter (where status in ({$placeholders})), 0) as total_children",
                [...$holding, ...$holding, ...$holding, ...$holding, ...$holding],
            );

        $query = Reservation::query()
            ->where('reservations.property_id', $property->id)
            ->leftJoinSub($staySub, 'stay', 'stay.reservation_id', '=', 'reservations.id');

        $this->money->join($query, $property->id);

        $query->select([
            'reservations.*',
            'stay.first_arrival',
            'stay.last_departure',
            'stay.live_unit_count',
            'stay.total_adults',
            'stay.total_children',
            ...$this->money->columns(),
        ]);

        $this->applyRule($query, $property, $filters);
        $this->applyFilters($query, $filters, $canViewGuests);

        return $query;
    }

    /**
     * @return LengthAwarePaginator<int, Reservation>
     */
    public function paginate(Property $property, ReservationListFiltersData $filters, bool $canViewGuests = true): LengthAwarePaginator
    {
        $query = $this->build($property, $filters, $canViewGuests);
        $this->applySort($query, $filters->sort);

        return $query
            ->with($this->eagerLoads($canViewGuests))
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * @return Collection<int, Reservation>
     */
    public function all(Property $property, ReservationListFiltersData $filters, bool $canViewGuests = true, int $limit = 5000): Collection
    {
        $query = $this->build($property, $filters, $canViewGuests);
        $this->applySort($query, $filters->sort);

        return $query
            ->with($this->eagerLoads($canViewGuests))
            ->limit($limit)
            ->get();
    }

    /**
     * @param  Builder<Reservation>  $query
     */
    private function applyRule(Builder $query, Property $property, ReservationListFiltersData $filters): void
    {
        $unitQuery = match ($filters->rule) {
            ReservationViewRule::Arrivals => $this->unitRules->arriving($property, $filters->from, $filters->to)
                ->when(! $filters->showsEveryone, static fn (Builder $q) => $q->where('reservation_units.status', UnitStatus::Confirmed->value)),
            ReservationViewRule::Departures => $this->unitRules->departing($property, $filters->from, $filters->to)
                ->when(! $filters->showsEveryone, static fn (Builder $q) => $q->where('reservation_units.status', UnitStatus::CheckedIn->value)),
            ReservationViewRule::InHouse => $this->unitRules->staying($property, $filters->from, $filters->to),
            ReservationViewRule::All => $filters->from !== null || $filters->to !== null
                ? $this->unitRules->all($property, $filters->from, $filters->to)
                : null,
        };

        if ($unitQuery !== null) {
            $query->whereIn('reservations.id', $unitQuery->select('reservation_units.reservation_id'));
        }
    }

    /**
     * @param  Builder<Reservation>  $query
     */
    private function applyFilters(Builder $query, ReservationListFiltersData $filters, bool $canViewGuests): void
    {
        if ($filters->status !== null) {
            $query->where('reservations.status', $filters->status->value);
        } elseif ($filters->excludeCancelled) {
            $query->where('reservations.status', '<>', ReservationStatus::Cancelled->value);
        }

        if ($filters->bookingSourceId !== null) {
            $query->where('reservations.booking_source_id', $filters->bookingSourceId);
        }

        if ($filters->companyId !== null) {
            $query->where('reservations.company_id', $filters->companyId);
        }

        if ($filters->salesPersonId !== null) {
            $query->where('reservations.sales_person_id', $filters->salesPersonId);
        }

        if ($filters->marketSegmentId !== null) {
            $query->where('reservations.market_segment_id', $filters->marketSegmentId);
        }

        if ($filters->remarkKind !== null) {
            $query->whereExists(static function ($sub) use ($filters): void {
                $sub->selectRaw('1')
                    ->from('reservation_remarks')
                    ->whereColumn('reservation_remarks.reservation_id', 'reservations.id')
                    ->where('reservation_remarks.kind', $filters->remarkKind->value)
                    ->whereRaw("trim(reservation_remarks.body) <> ''");
            });
        }

        if ($filters->search !== null) {
            $like = SearchPattern::contains($filters->search);
            $query->where(static function (Builder $sub) use ($like, $canViewGuests): void {
                $sub->where('reservations.reference', 'ilike', $like)
                    ->orWhere('reservations.short_code', 'ilike', $like)
                    ->orWhere('reservations.external_reference', 'ilike', $like)
                    ->orWhere('reservations.group_name', 'ilike', $like);

                if ($canViewGuests) {
                    $sub->orWhereExists(static function ($guests) use ($like): void {
                        $guests->selectRaw('1')
                            ->from('guests')
                            ->whereColumn('guests.id', 'reservations.booker_guest_id')
                            ->whereColumn('guests.property_id', 'reservations.property_id')
                            ->where(static function ($g) use ($like): void {
                                $g->where('guests.full_name', 'ilike', $like)
                                    ->orWhere('guests.email', 'ilike', $like)
                                    ->orWhere('guests.phone', 'ilike', $like);
                            });
                    });
                }
            });
        }
    }

    /**
     * @param  Builder<Reservation>  $query
     */
    private function applySort(Builder $query, string $sort): void
    {
        $desc = str_starts_with($sort, '-');
        $key = ltrim($sort, '-');
        $column = self::SORT_COLUMNS[$key] ?? self::SORT_COLUMNS['arrival'];

        $query->orderByRaw($column.' '.($desc ? 'desc' : 'asc').' nulls last')
            ->orderBy('reservations.id');
    }

    /**
     * @return list<string>
     */
    private function eagerLoads(bool $canViewGuests): array
    {
        $relations = [
            'bookingSource:id,name,type',
            'company:id,name',
            'salesPerson:id,name',
            'marketSegment:id,name',
            'remarks:id,reservation_id,kind,body',
            'units:id,reservation_id,room_type_id,arrival_date,departure_date,adults,children,status,stay_type',
            'units.roomType:id,name',
        ];

        if ($canViewGuests) {
            $relations[] = 'booker:id,full_name,email,phone';
        }

        return $relations;
    }
}
