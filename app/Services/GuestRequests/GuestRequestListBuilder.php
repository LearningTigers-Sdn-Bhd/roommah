<?php

declare(strict_types=1);

namespace App\Services\GuestRequests;

use App\Enums\GuestRequests\GuestRequestStatus;
use App\Enums\GuestRequests\GuestRequestType;
use App\Enums\Staff\PermissionEnum;
use App\Models\GuestRequests\GuestRequest;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Property-scoped Guest Requests directory with fixed O(1) queries, server-computed
 * available actions, and strict privacy boundary (no financial or guest contact fields).
 */
final class GuestRequestListBuilder
{
    public function __construct(
        private GuestRequestDay $day,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{counts: array<string, int>, requests: list<array<string, mixed>>}
     */
    public function list(Property $property, User $viewer, array $filters = []): array
    {
        $openDay = $this->day->editableDate($property);

        $countsRaw = GuestRequest::query()
            ->where('property_id', $property->id)
            ->selectRaw('status, COUNT(*)::int AS total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $counts = [
            'open' => (int) ($countsRaw[GuestRequestStatus::Open->value] ?? 0),
            'in_progress' => (int) ($countsRaw[GuestRequestStatus::InProgress->value] ?? 0),
            'resolved' => (int) ($countsRaw[GuestRequestStatus::Resolved->value] ?? 0),
            'cancelled' => (int) ($countsRaw[GuestRequestStatus::Cancelled->value] ?? 0),
        ];
        $counts['active'] = $counts['open'] + $counts['in_progress'];

        $query = GuestRequest::query()
            ->where('property_id', $property->id)
            ->with([
                'room:id,number',
                'assignee:id,name',
                'opener:id,name',
                'resolver:id,name',
                'reservationUnit:id,reservation_id,status',
                'reservationUnit.guests' => static fn ($q) => $q->orderByDesc('is_primary')->orderBy('id')->with('guest:id,full_name'),
            ])
            ->orderByDesc('opened_at')
            ->orderByDesc('id');

        $this->applyFilters($query, $filters);

        $canViewGuests = $viewer->can(PermissionEnum::GuestsView->value);
        $canManage = $viewer->can(PermissionEnum::GuestRequestsManage->value);
        $canResolve = $viewer->can(PermissionEnum::GuestRequestsResolve->value);

        $rows = array_values($query->get()->map(
            fn (GuestRequest $req): array => $this->formatRow($req, $openDay, $canManage, $canResolve, $canViewGuests),
        )->all());

        return [
            'counts' => $counts,
            'requests' => $rows,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Property $property, GuestRequest $request, User $viewer): array
    {
        $request->loadMissing([
            'room:id,number',
            'assignee:id,name',
            'opener:id,name',
            'resolver:id,name',
            'reservationUnit:id,reservation_id,status',
            'reservationUnit.guests' => static fn ($q) => $q->orderByDesc('is_primary')->orderBy('id')->with('guest:id,full_name'),
        ]);

        return $this->formatRow(
            $request,
            $this->day->editableDate($property),
            $viewer->can(PermissionEnum::GuestRequestsManage->value),
            $viewer->can(PermissionEnum::GuestRequestsResolve->value),
            $viewer->can(PermissionEnum::GuestsView->value),
        );
    }

    /**
     * @param  Builder<GuestRequest>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        $status = $filters['status'] ?? null;

        if ($status === 'active') {
            $query->whereIn('status', [GuestRequestStatus::Open->value, GuestRequestStatus::InProgress->value]);
        } elseif (is_string($status) && GuestRequestStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
        }

        $type = $filters['type'] ?? null;

        if (is_string($type) && GuestRequestType::tryFrom($type) !== null) {
            $query->where('type', $type);
        }

        if (isset($filters['assigned_to']) && is_numeric($filters['assigned_to'])) {
            $query->where('assigned_to', (int) $filters['assigned_to']);
        }

        if (isset($filters['room_id']) && is_numeric($filters['room_id'])) {
            $query->where('room_id', (int) $filters['room_id']);
        }

        if (isset($filters['reservation_id']) && is_numeric($filters['reservation_id'])) {
            $reservationId = (int) $filters['reservation_id'];
            $query->whereHas('reservationUnit', static fn ($q) => $q->where('reservation_id', $reservationId));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function formatRow(GuestRequest $req, ?string $openDay, bool $canManage, bool $canResolve, bool $canViewGuests): array
    {
        $actions = [];

        if ($req->status === GuestRequestStatus::Open) {
            if ($canResolve) {
                $actions[] = 'start';
                $actions[] = 'resolve';
            }

            if ($canManage) {
                $actions[] = 'assign';
                $actions[] = 'cancel';
            }
        } elseif ($req->status === GuestRequestStatus::InProgress) {
            if ($canResolve) {
                $actions[] = 'resolve';
            }

            if ($canManage) {
                $actions[] = 'assign';
                $actions[] = 'cancel';
            }
        } elseif ($req->status === GuestRequestStatus::Resolved && $canManage && $req->resolved_business_date?->toDateString() === $openDay) {
            $actions[] = 'reopen';
        } elseif ($req->status === GuestRequestStatus::Cancelled && $canManage) {
            $actions[] = 'reopen';
        }

        $guestName = $req->reservationUnit?->guests->first()?->guest->full_name;

        return [
            'id' => $req->id,
            'type' => $req->type->value,
            'source' => $req->source->value,
            'status' => $req->status->value,
            'details' => $req->details,
            'room_id' => $req->room_id,
            'room_number' => $req->room?->number,
            'reservation_unit_id' => $req->reservation_unit_id,
            'guest_name' => $canViewGuests ? $guestName : null,
            'assigned_to' => $req->assigned_to,
            'assignee_name' => $req->assignee?->name,
            'assigned_at' => $req->assigned_at?->toIso8601String(),
            'started_at' => $req->started_at?->toIso8601String(),
            'opened_at' => $req->opened_at->toIso8601String(),
            'opened_business_date' => $req->opened_business_date->toDateString(),
            'opened_by_name' => $req->opener?->name,
            'resolved_at' => $req->resolved_at?->toIso8601String(),
            'resolved_business_date' => $req->resolved_business_date?->toDateString(),
            'resolved_by_name' => $req->resolver?->name,
            'cancelled_at' => $req->cancelled_at?->toIso8601String(),
            'resolution_note' => $req->resolution_note,
            'elapsed_seconds' => $req->elapsedSeconds(),
            'available_actions' => $actions,
        ];
    }
}
