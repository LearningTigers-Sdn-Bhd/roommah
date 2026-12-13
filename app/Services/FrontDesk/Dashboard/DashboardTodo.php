<?php

declare(strict_types=1);

namespace App\Services\FrontDesk\Dashboard;

use App\Enums\GuestRequests\GuestRequestStatus;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\PermissionEnum;
use App\Models\GuestRequests\GuestRequest;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Builds the prioritized operational To-Do list for the business date (overdue departures, arrivals, departures),
 * grouping multi-unit reservations in the same state into one row and respecting permissions.
 */
final class DashboardTodo
{
    private const int MAX_ROWS = 10;

    /**
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    public function forDate(Property $property, CarbonImmutable $businessDate, User $user): array
    {
        $requests = $this->requestRows($property, $user);
        if (! $user->can(PermissionEnum::ReservationsView->value)) {
            return ['total' => count($requests), 'items' => $requests];
        }

        $dateStr = $businessDate->toDateString();
        $canViewGuests = $user->can(PermissionEnum::GuestsView->value);
        $canCheckIn = $user->can(PermissionEnum::FrontDeskCheckIn->value);
        $canCheckOut = $user->can(PermissionEnum::FrontDeskCheckOut->value);

        $units = ReservationUnit::query()
            ->where('property_id', $property->id)
            ->where(static function ($q) use ($dateStr): void {
                $q->where(static fn ($a) => $a->where('status', UnitStatus::Confirmed->value)->whereDate('arrival_date', '<=', $dateStr))
                    ->orWhere(static fn ($d) => $d->where('status', UnitStatus::CheckedIn->value)->whereDate('departure_date', '<=', $dateStr));
            })
            ->with([
                'reservation:id,reference,group_name',
                'roomType:id,name',
                'guests' => static fn ($q) => $q->where('is_primary', true),
                'guests.guest:id,full_name',
            ])
            ->orderBy('arrival_date')
            ->orderBy('departure_date')
            ->orderBy('id')
            ->get();

        $overdue = $units->filter(static fn (ReservationUnit $u): bool => $u->status === UnitStatus::CheckedIn && $u->departure_date->toDateString() < $dateStr);
        $arrivals = $units->filter(static fn (ReservationUnit $u): bool => $u->status === UnitStatus::Confirmed);
        $departures = $units->filter(static fn (ReservationUnit $u): bool => $u->status === UnitStatus::CheckedIn && $u->departure_date->toDateString() === $dateStr);

        $rows = [
            ...$this->groupRows($property, $overdue, 'overdue', $canViewGuests, $canCheckOut ? 'check_out' : 'view'),
            ...$this->groupRows($property, $arrivals, 'arrival', $canViewGuests, $canCheckIn ? 'check_in' : 'view'),
            ...$this->groupRows($property, $departures, 'departure', $canViewGuests, $canCheckOut ? 'check_out' : 'view'),
            ...$requests,
        ];

        return [
            'total' => count($rows),
            'items' => array_slice($rows, 0, self::MAX_ROWS),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function requestRows(Property $property, User $user): array
    {
        if (! $user->can(PermissionEnum::GuestRequestsView->value)) {
            return [];
        }

        $summary = GuestRequest::query()->where('property_id', $property->id)
            ->whereIn('status', [GuestRequestStatus::Open->value, GuestRequestStatus::InProgress->value])
            ->selectRaw('COUNT(*) AS active_count, MIN(opened_at) AS opened_at')->firstOrFail();

        return $summary->getAttribute('active_count') > 0 ? [[
            'kind' => 'guest_requests',
            'active_count' => (int) $summary->getAttribute('active_count'),
            'oldest_opened_at' => $summary->opened_at->toIso8601String(),
            'action' => 'view',
            'url' => route('guest-requests.index', ['property' => $property, 'status' => 'active']),
        ]] : [];
    }

    /**
     * @param  Collection<int, ReservationUnit>  $units
     * @return list<array<string, mixed>>
     */
    private function groupRows(Property $property, Collection $units, string $kind, bool $canViewGuests, string $action): array
    {
        $rows = [];

        foreach ($units->groupBy('reservation_id') as $group) {
            /** @var ReservationUnit $first */
            $first = $group->first();
            $count = $group->count();

            $rows[] = [
                'kind' => $kind,
                'reservation_id' => $first->reservation_id,
                'reference' => $first->reservation->reference,
                'group_name' => $first->reservation->group_name,
                'unit_ids' => array_values(array_map(intval(...), $group->pluck('id')->all())),
                'unit_count' => $count,
                'guest_name' => $canViewGuests ? $first->guests->firstWhere('is_primary', true)?->guest?->full_name : null,
                'room_type_name' => $count === 1 ? $first->roomType->name : (string) __(':count rooms', ['count' => $count]),
                'action' => $action,
                'url' => $count > 1 && $action === 'check_out'
                    ? route('reservations.check-out', ['property' => $property, 'reservation' => $first->reservation_id])
                    : route('reservations.show', ['property' => $property, 'reservation' => $first->reservation_id]),
            ];
        }

        return $rows;
    }
}
