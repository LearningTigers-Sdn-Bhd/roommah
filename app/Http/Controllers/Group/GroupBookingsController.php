<?php

declare(strict_types=1);

namespace App\Http\Controllers\Group;

use App\Data\Group\GroupScope;
use App\Data\Property\PropertySummaryData;
use App\Enums\Staff\PermissionEnum;
use App\Http\Middleware\EnsureGroupAccess;
use App\Http\Requests\Group\GroupBookingsRequest;
use App\Models\Property\Property;
use App\Models\Property\PropertyGroup;
use App\Services\Group\GroupBookings;
use Inertia\Inertia;
use Inertia\Response;

final class GroupBookingsController
{
    public function __invoke(GroupBookingsRequest $request, PropertyGroup $propertyGroup, GroupBookings $bookings): Response
    {
        /** @var GroupScope $scope */
        $scope = $request->attributes->get(EnsureGroupAccess::SCOPE);
        /** @var array{property?: ?string, search?: ?string, rule?: ?string, status?: ?string, from?: ?string, to?: ?string} $filters */
        $filters = $request->validated();

        return Inertia::render('group/reservations', [
            'group' => ['id' => $propertyGroup->id, 'name' => $propertyGroup->name],
            'properties' => array_map(PropertySummaryData::fromProperty(...), $scope->visibleFor(PermissionEnum::ReservationsView)),
            'excludedProperties' => array_values(array_map(static fn (Property $property): string => $property->code,
                array_filter($scope->properties, static fn (Property $property): bool => ! $scope->can($property, PermissionEnum::ReservationsView)))),
            'filters' => $filters,
            'bookings' => $bookings($scope, $filters),
        ]);
    }
}
