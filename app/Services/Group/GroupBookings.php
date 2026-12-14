<?php

declare(strict_types=1);

namespace App\Services\Group;

use App\Data\Group\GroupBookingData;
use App\Data\Group\GroupScope;
use App\Data\Reservations\ReservationListFiltersData;
use App\Enums\Reservations\ReservationStatus;
use App\Enums\Reservations\ReservationViewRule;
use App\Enums\Staff\PermissionEnum;
use App\Models\Property\Property;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Reservations\ReservationListQuery;
use App\Services\Reservations\ReservationMoney;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class GroupBookings
{
    public function __construct(
        private readonly ReservationListQuery $bookings,
        private readonly ReservationMoney $money,
        private readonly CurrentBusinessDate $businessDate,
        private readonly PropertyToday $today,
    ) {}

    /** @param array{property?: ?string, search?: ?string, rule?: ?string, status?: ?string, from?: ?string, to?: ?string} $input
     * @return LengthAwarePaginator<int, GroupBookingData>
     */
    public function __invoke(GroupScope $scope, array $input): LengthAwarePaginator
    {
        $properties = $scope->visibleFor(PermissionEnum::ReservationsView);
        $code = isset($input['property']) ? Str::upper(trim($input['property'])) : null;

        if ($code !== null) {
            $properties = array_values(array_filter($properties, static fn (Property $property): bool => $property->code === $code));
            abort_if($properties === [], 404);
        }

        if ($properties === []) {
            return new LengthAwarePaginator([], 0, ReservationListQuery::PER_PAGE);
        }

        $queries = [];
        foreach ($properties as $property) {
            $queries[$property->id] = $this->forProperty($property, $this->filters($property, $input), $scope->can($property, PermissionEnum::GuestsView));
        }

        $union = array_shift($queries);
        foreach ($queries as $query) {
            $union->unionAll($query);
        }

        $byId = collect($properties)->keyBy('id');

        return DB::query()->fromSub($union, 'group_bookings')->orderByRaw('first_arrival ASC NULLS LAST')
            ->orderBy('id')->paginate(ReservationListQuery::PER_PAGE)->withQueryString()
            ->through(fn (stdClass $row): GroupBookingData => $this->row($row, $byId->get((int) $row->property_id)));
    }

    private function forProperty(Property $property, ReservationListFiltersData $filters, bool $showGuests): Builder
    {
        $query = $this->bookings->build($property, $filters, $showGuests)->toBase()->select(
            'reservations.id', 'reservations.property_id', 'reservations.reference', 'reservations.status', 'stay.first_arrival', 'stay.last_departure',
            ...$this->money->columns(),
        );

        if ($showGuests) {
            return $query->leftJoin('guests as booker', static fn (JoinClause $join) => $join
                ->on('booker.id', '=', 'reservations.booker_guest_id')->on('booker.property_id', '=', 'reservations.property_id'))
                ->addSelect('booker.full_name as booker');
        }

        return $query->selectRaw('NULL::text as booker');
    }

    /** @param array{property?: ?string, search?: ?string, rule?: ?string, status?: ?string, from?: ?string, to?: ?string} $input */
    private function filters(Property $property, array $input): ReservationListFiltersData
    {
        $rule = ReservationViewRule::from($input['rule'] ?? ReservationViewRule::All->value);
        $from = $input['from'] ?? null;
        $to = $input['to'] ?? null;
        if ($from === null && $rule !== ReservationViewRule::All) {
            $from = $to = ($this->businessDate->date($property) ?? $this->today->date($property))->toDateString();
        }

        return new ReservationListFiltersData(
            $rule->value, $rule, 'arrival', $from, $to, false, 'arrival',
            status: isset($input['status']) ? ReservationStatus::from($input['status']) : null,
            search: $input['search'] ?? null,
        );
    }

    private function row(stdClass $row, ?Property $property): GroupBookingData
    {
        abort_unless($property !== null, 404);
        $currency = $property->settings?->currency;

        return new GroupBookingData(
            (int) $row->id, (string) $row->reference, ReservationStatus::from((string) $row->status),
            $property->code, $property->name, $row->booker === null ? null : (string) $row->booker,
            $row->first_arrival === null ? null : (string) $row->first_arrival, $row->last_departure === null ? null : (string) $row->last_departure,
            $currency, $currency === null ? null : (string) $row->stay_total, $currency === null ? null : (string) $row->balance,
            route('reservations.show', ['property' => $property->code, 'reservation' => $row->id], absolute: false),
        );
    }
}
