<?php

declare(strict_types=1);

namespace App\Services\Onboarding;

use App\Enums\Reservations\UnitStatus;
use App\Models\Platform\Activity;
use App\Models\Platform\SupportAccessSession;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Staff\Role;
use App\Models\User;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\Staff\PropertyOwners;

final class AdminPropertyOverview
{
    public function __construct(private readonly PropertyBusinessDate $dates, private readonly PropertyOwners $owners) {}

    /** @return list<array{name:string,role:string,joined:?string,verified:bool,active:bool}> */
    public function staff(Property $property): array
    {
        $role = Role::query()->join('model_has_roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.property_id', $property->id)->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->whereColumn('model_has_roles.model_id', 'property_memberships.user_id')->orderBy('roles.id')->select('roles.name')->limit(1);

        return array_values($property->memberships()->with('user:id,name,email_verified_at,deactivated_at')
            ->select('property_memberships.*')->addSelect(['role_name' => $role])->orderBy('id')
            ->get()->map(static fn ($member): array => [
                'name' => $member->user->name,
                'role' => (string) ($member->getAttribute('role_name') ?? 'Unassigned'),
                'joined' => $member->created_at?->toIso8601String(),
                'verified' => $member->user->email_verified_at !== null,
                'active' => $member->isActive() && ! $member->user->isDeactivated(),
            ])->all());
    }

    /** @return list<array<string,mixed>> */
    private function recentActivity(Property $property): array
    {
        $events = Activity::query()->where('property_id', $property->id)->whereNotNull('event')
            ->latest('id')->limit(8)->get(['event', 'created_at', 'causer_type', 'causer_id', 'properties']);
        $userType = (new User)->getMorphClass();
        $actors = User::query()->whereIn('id', $events->where('causer_type', $userType)->pluck('causer_id'))->pluck('name', 'id');
        $sessionIds = $events->pluck('properties.support_session_id')->filter(static fn ($value): bool => is_int($value))->unique()->values();
        $sessions = SupportAccessSession::query()->where('property_id', $property->id)->whereIn('id', $sessionIds)->with('staff:id,name')->get()->keyBy('id');

        $rows = [];
        foreach ($events as $event) {
            $row = ['event' => $event->event, 'at' => $event->created_at?->toIso8601String(),
                'actor' => $event->causer_type === $userType ? $actors->get($event->causer_id) : null];
            $id = $event->properties->get('support_session_id');
            $session = is_int($id) ? $sessions->get($id) : null;
            if ($session && str_starts_with((string) $event->event, 'support.') && $event->causer_type === $userType && $session->actor_id === (int) $event->causer_id) {
                // Group within this response without exposing session IDs or audit payloads.
                $row['group'] = $sessionIds->search($id, true);
                $row['staff'] = $session->staff->name;
                $row['reason'] = $session->reason->value;
                if ($event->event === 'support.view-requested') {
                    $row['page'] = match ($event->properties->get('route')) {
                        'property.dashboard' => 'Dashboard',
                        'property.not-live' => 'Property status',
                        'property.logo' => 'Property logo',
                        'property.onboarding.show' => 'Property setup',
                        'property.settings.profile' => 'Property profile',
                        'property.settings.general' => 'General settings',
                        'property.settings.amenities.index' => 'Amenities',
                        'rooms.rooms.index' => 'Rooms',
                        'rooms.room-types.index' => 'Room types',
                        'rooms.room-types.edit' => 'Room type details',
                        'rooms.room-types.photos.show' => 'Room type photo',
                        'settings.rate-plans.index' => 'Rate plans',
                        'catalogues.taxes.index' => 'Taxes',
                        'catalogues.charge-items.index' => 'Charge items',
                        'catalogues.discounts.index' => 'Discounts',
                        'reservations.index' => 'Reservations',
                        default => null,
                    };
                } elseif ($event->event !== 'support.started' && $session->ended_at) {
                    $row['seconds'] = (int) $session->started_at->diffInSeconds($session->ended_at);
                }
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** @return array<string,mixed> */
    public function for(Property $property): array
    {
        $day = $this->dates->date($property)->toDateString();
        $units = ReservationUnit::query()->where('property_id', $property->id);
        $ownerIds = $this->owners->activeIds($property);
        $staff = User::query()->whereNull('deactivated_at')
            ->whereIn('id', $property->memberships()->whereNull('deactivated_at')->select('user_id'))
            ->orderBy('name')->orderBy('id')->get(['id', 'name'])
            ->map(static fn (User $user): array => ['name' => $user->name, 'owner' => in_array($user->id, $ownerIds, true)]);

        return [
            'businessDate' => $day,
            'team' => $staff->all(),
            'ownerInvited' => $ownerIds === [] && $this->owners->openInvitation($property) !== null,
            'roomCount' => $property->rooms()->active()->count(),
            'inHouse' => (clone $units)->where('status', UnitStatus::CheckedIn->value)->count(),
            'upcoming' => $units->where('status', UnitStatus::Confirmed->value)->where('arrival_date', '>=', $day)->count(),
            'activity' => $this->recentActivity($property),
        ];
    }
}
