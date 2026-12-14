<?php

declare(strict_types=1);

namespace App\Services\Group;

use App\Data\Group\GroupDashboardRow;
use App\Data\Group\GroupScope;
use App\Data\Property\PropertySummaryData;
use App\Enums\Staff\PermissionEnum;
use App\Services\FrontDesk\Dashboard\DashboardAlert;
use App\Services\FrontDesk\Dashboard\DashboardTiles;
use Carbon\CarbonImmutable;

final class GroupDashboard
{
    public function __construct(private readonly DashboardAlert $alert, private readonly DashboardTiles $tiles) {}

    /** @return list<GroupDashboardRow> */
    public function __invoke(GroupScope $scope): array
    {
        $rows = [];
        foreach ($scope->properties as $property) {
            $units = $scope->can($property, PermissionEnum::ReservationsView) || $scope->can($property, PermissionEnum::FrontDeskView);
            $reports = $scope->can($property, PermissionEnum::ReportsView) && $property->settings !== null;
            $alerts = $units || $reports ? $this->alert->forProperty($property) : null;
            $date = $alerts['business_date'] ?? null;
            $rows[] = new GroupDashboardRow(
                PropertySummaryData::fromProperty($property), $property->settings?->currency, $alerts,
                $date === null ? null : $this->tiles->forDate($property, CarbonImmutable::parse($date), $units, $reports),
            );
        }

        return $rows;
    }
}
