<?php

declare(strict_types=1);

namespace App\Http\Controllers\Group;

use App\Data\Group\GroupScope;
use App\Data\Property\PropertySummaryData;
use App\Http\Middleware\EnsureGroupAccess;
use App\Http\Requests\Group\GroupPerformanceRequest;
use App\Models\Property\PropertyGroup;
use App\Models\User;
use App\Services\Group\GroupAccess;
use App\Services\Group\GroupDashboard;
use App\Services\Group\GroupPerformance;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class GroupInsightsController
{
    public function index(Request $request, GroupAccess $access): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('group/index', ['groups' => $access->directory($user)]);
    }

    public function dashboard(Request $request, PropertyGroup $propertyGroup, GroupDashboard $dashboard): Response
    {
        $scope = $this->scope($request);

        return Inertia::render('group/dashboard', [
            ...$this->base($scope),
            'dashboard' => Inertia::defer(fn (): array => $dashboard($scope)),
        ]);
    }

    public function forecast(GroupPerformanceRequest $request, PropertyGroup $propertyGroup, GroupPerformance $performance): Response
    {
        $scope = $this->scope($request);
        $range = $request->period(monthly: true);

        return Inertia::render('group/forecast', [
            ...$this->base($scope),
            'filters' => $range,
            'forecast' => Inertia::defer(fn () => $performance($scope, $range, monthly: true)),
        ]);
    }

    public function reports(GroupPerformanceRequest $request, PropertyGroup $propertyGroup, GroupPerformance $performance): Response
    {
        $scope = $this->scope($request);
        $range = $request->period(monthly: false);

        return Inertia::render('group/reports', [
            ...$this->base($scope),
            'filters' => $range,
            'report' => Inertia::defer(fn () => $performance($scope, $range, monthly: false)),
        ]);
    }

    private function scope(Request $request): GroupScope
    {
        /** @var GroupScope $scope */
        $scope = $request->attributes->get(EnsureGroupAccess::SCOPE);

        return $scope;
    }

    /** @return array<string, mixed> */
    private function base(GroupScope $scope): array
    {
        return [
            'group' => ['id' => $scope->group->id, 'name' => $scope->group->name],
            'properties' => array_map(PropertySummaryData::fromProperty(...), $scope->properties),
        ];
    }
}
