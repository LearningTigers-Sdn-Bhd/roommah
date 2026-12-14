<?php

declare(strict_types=1);

namespace App\Http\Controllers\Owners;

use App\Actions\Owners\ArchivePropertyCost;
use App\Actions\Owners\CreatePropertyCost;
use App\Actions\Owners\StopPropertyCost;
use App\Actions\Owners\UpdatePropertyCost;
use App\Data\Owners\PropertyCostRowData;
use App\Data\Owners\UnitOwnerRoomOptionData;
use App\Enums\Owners\CostAllocation;
use App\Enums\Owners\CostRecurrence;
use App\Enums\Owners\CostScope;
use App\Enums\Owners\PropertyCostCategory;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Owners\PropertyCostRequest;
use App\Http\Requests\Owners\StopPropertyCostRequest;
use App\Models\Owners\PropertyCost;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Owners\PropertyCostDirectory;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PropertyCostController extends Controller
{
    public function index(Request $request, Property $property, PropertyCostDirectory $directory): Response
    {
        $month = $directory->month($request->query('month'));
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('finance/property-costs/index', [
            'costs' => array_map(PropertyCostRowData::fromCost(...), $directory->costs($property, $month)),
            'rooms' => array_map(UnitOwnerRoomOptionData::fromRoom(...), $directory->rooms($property)),
            'categories' => PropertyCostCategory::options(),
            'recurrences' => CostRecurrence::options(),
            'scopes' => CostScope::options(),
            'allocations' => CostAllocation::options(),
            'currency' => $property->settings->currency,
            'month' => $month?->format('Y-m'),
            'canManage' => $user->can(PermissionEnum::OwnerStatementsManage->value),
        ]);
    }

    public function store(PropertyCostRequest $request, Property $property, CreatePropertyCost $create): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $create($property, $actor, $request->details(), $request->roomIds());

        Toast::success(__('Property cost added.'));

        return to_route('finance.property-costs.index', ['property' => $property->code]);
    }

    public function update(PropertyCostRequest $request, Property $property, PropertyCost $propertyCost, UpdatePropertyCost $update): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $update($property, $actor, $propertyCost, $request->details(), $request->roomIds())
            ? Toast::success(__('Property cost updated.'))
            : Toast::info(__('Nothing changed.'));

        return to_route('finance.property-costs.index', ['property' => $property->code]);
    }

    public function stop(StopPropertyCostRequest $request, Property $property, PropertyCost $propertyCost, StopPropertyCost $stop): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $stop($property, $actor, $propertyCost, $request->month());

        Toast::success(__('Property cost stopped.'));

        return to_route('finance.property-costs.index', ['property' => $property->code]);
    }

    public function destroy(Request $request, Property $property, PropertyCost $propertyCost, ArchivePropertyCost $archive): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $archive($property, $actor, $propertyCost);

        Toast::success(__('Property cost archived.'));

        return to_route('finance.property-costs.index', ['property' => $property->code]);
    }
}
