<?php

declare(strict_types=1);

namespace App\Http\Controllers\Property;

use App\Actions\Property\ReactivateProperty;
use App\Actions\Property\SuspendProperty;
use App\Data\Property\AdminPropertyRowData;
use App\Enums\Property\PropertyStatus;
use App\Enums\Property\PropertyType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Property\AdminPropertyIndexRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Platform\PartnerDirectory;
use App\Services\Property\PropertyDirectory;
use App\Support\IsoCodes;
use App\Support\PageSize;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AdminPropertyController extends Controller
{
    public function index(AdminPropertyIndexRequest $request, PropertyDirectory $directory, PartnerDirectory $partners): Response
    {
        $filters = $request->validated() + ['search' => null, 'status' => null, 'type' => null, 'sort' => null, 'partner' => null];
        $filters['partner'] = $request->filled('partner') ? $request->string('partner')->toString() : null;
        $page = $directory->paginate(...$filters, perPage: PageSize::from($request->integer('per_page'), PropertyDirectory::PER_PAGE));

        return Inertia::render('admin/properties/index', [
            'properties' => $page['properties']->through(AdminPropertyRowData::fromProperty(...)),
            'filters' => $filters,
            'partners' => fn () => $partners->propertyFilters(),
            'matchingTotal' => array_sum($page['counts']),
            'statuses' => array_map(
                static fn (PropertyStatus $item): array => [
                    'value' => $item->value, 'label' => $item->label(), 'count' => $page['counts'][$item->value] ?? 0,
                ],
                [PropertyStatus::Live, PropertyStatus::PendingApproval, PropertyStatus::Onboarding, PropertyStatus::Suspended],
            ),
            'countryCodes' => fn () => IsoCodes::propertyCountries(),
            'types' => array_map(
                static fn (PropertyType $item): array => ['value' => $item->value, 'label' => $item->label()],
                PropertyType::cases(),
            ),
        ]);
    }

    public function suspend(Request $request, Property $property, SuspendProperty $suspendProperty): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $suspendProperty($actor, $property);

        Toast::success(__('Property :code suspended.', ['code' => $property->code]));

        return $request->header('X-Inertia')
            ? back(fallback: route('admin.properties.show', $property))
            : to_route('admin.properties.show', $property);
    }

    public function reactivate(Request $request, Property $property, ReactivateProperty $reactivateProperty): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $reactivateProperty($actor, $property);

        Toast::success(__('Property :code reactivated.', ['code' => $property->code]));

        return $request->header('X-Inertia')
            ? back(fallback: route('admin.properties.show', $property))
            : to_route('admin.properties.show', $property);
    }
}
