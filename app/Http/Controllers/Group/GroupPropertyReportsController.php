<?php

declare(strict_types=1);

namespace App\Http\Controllers\Group;

use App\Data\Group\GroupScope;
use App\Enums\Reports\ReportKey;
use App\Http\Middleware\EnsureGroupAccess;
use App\Http\Requests\Group\GroupPerformanceRequest;
use App\Models\Property\PropertyGroup;
use App\Services\Group\GroupPropertyReports;
use Inertia\Inertia;
use Inertia\Response;

final class GroupPropertyReportsController
{
    public function __invoke(GroupPerformanceRequest $request, PropertyGroup $propertyGroup, ReportKey $report, GroupPropertyReports $reports): Response
    {
        /** @var GroupScope $scope */
        $scope = $request->attributes->get(EnsureGroupAccess::SCOPE);
        $range = $request->period(monthly: false);
        $page = max(1, min(10000, $request->integer('page', 1)));

        return Inertia::render('group/property-reports', [
            'group' => ['id' => $propertyGroup->id, 'name' => $propertyGroup->name],
            'report' => $report->value,
            'reports' => GroupPropertyReports::REPORTS,
            'filters' => $range,
            'page' => $page,
            'result' => Inertia::defer(fn (): array => $reports($scope, $report, $range, $page)),
        ]);
    }
}
