<?php

declare(strict_types=1);

namespace App\Http\Controllers\Owners;

use App\Data\Owners\OwnerUnitData;
use App\Models\Owners\RoomOwnerContract;
use App\Models\User;
use App\Services\Owners\OwnerDashboardStats;
use App\Services\Owners\OwnerProperties;
use App\Services\Owners\OwnerStatementDirectory;
use App\Services\Owners\OwnerStays;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class OwnerController extends OwnerPortalController
{
    /**
     * The properties of an owner login and its waiting invitations. With exactly one property and nothing waiting the
     * owner goes straight in.
     */
    public function index(Request $request, OwnerProperties $properties): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->is_unit_owner && ! $user->isDeactivated(), 404);

        $active = $properties->active($user);
        $invitations = $properties->invitations($user);

        if (count($active) === 1 && $invitations === []) {
            return to_route('owner.show', ['property' => $active[0]->code]);
        }

        return Inertia::render('owner/index', ['properties' => $active, 'invitations' => $invitations]);
    }

    public function show(Request $request, OwnerStatementDirectory $directory, OwnerDashboardStats $stats, OwnerStays $stays): Response
    {
        $link = $this->link($request);
        $scope = $this->scope($request);
        $today = $this->today($request, $directory);
        $showAmounts = $this->showAmounts($request);

        return Inertia::render('owner/show', [
            'propertyName' => $link->property->name,
            'propertyCode' => $link->property->code,
            'ownerName' => $link->unitOwner->name,
            'units' => array_values($scope->contracts()
                ->sortByDesc(static fn (RoomOwnerContract $contract): string => $contract->starts_on->toDateString())
                ->map(static fn (RoomOwnerContract $contract): OwnerUnitData => OwnerUnitData::fromContract($contract, $today->toDateString()))
                ->all()),
            'stats' => $stats->for($scope, $today, $showAmounts),
            'nightlyBookings' => $stats->nightlyBookings($scope, $today),
            'upcoming' => $stays->upcoming($scope, $today, 5, $showAmounts),
            'showAmounts' => $showAmounts,
            'currency' => $link->property->settings->currency,
        ]);
    }
}
