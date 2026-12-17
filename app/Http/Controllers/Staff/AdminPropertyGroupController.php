<?php

declare(strict_types=1);

namespace App\Http\Controllers\Staff;

use App\Actions\Property\AddPropertyToGroup;
use App\Actions\Property\CreatePropertyGroup;
use App\Actions\Property\DeletePropertyGroup;
use App\Actions\Property\RenamePropertyGroup;
use App\Actions\Staff\RemovePropertyFromGroup;
use App\Data\Property\PropertyGroupData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StorePropertyGroupRequest;
use App\Http\Requests\Staff\UpdatePropertyGroupRequest;
use App\Models\Property\Property;
use App\Models\Property\PropertyGroup;
use App\Models\User;
use App\Services\Property\PropertyDirectory;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AdminPropertyGroupController extends Controller
{
    public function index(PropertyDirectory $directory): Response
    {
        $groups = PropertyGroup::query()
            ->with('properties:id,code,name,status,property_group_id')
            ->orderBy('name')
            ->get();

        return Inertia::render('admin/property-groups/index', [
            'groups' => array_values(array_map(
                static fn (PropertyGroup $group): PropertyGroupData => PropertyGroupData::fromGroup($group),
                $groups->all(),
            )),
            'availableProperties' => $directory->ungrouped(),
        ]);
    }

    public function store(
        StorePropertyGroupRequest $request,
        CreatePropertyGroup $createGroup,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $group = $createGroup($actor, (string) $validated['name']);

        Toast::success(__('Property group ":name" created.', ['name' => $group->name]));

        return to_route('admin.property-groups.index');
    }

    public function update(
        UpdatePropertyGroupRequest $request,
        PropertyGroup $propertyGroup,
        RenamePropertyGroup $renameGroup,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $renameGroup($actor, $propertyGroup, (string) $validated['name']);

        Toast::success(__('Property group renamed.'));

        return to_route('admin.property-groups.index');
    }

    public function destroy(Request $request, PropertyGroup $propertyGroup, DeletePropertyGroup $deleteGroup): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $deleteGroup($actor, $propertyGroup);

        Toast::success(__('Property group ":name" deleted.', ['name' => $propertyGroup->name]));

        return to_route('admin.property-groups.index');
    }

    public function addProperty(
        Request $request,
        PropertyGroup $propertyGroup,
        Property $property,
        AddPropertyToGroup $addPropertyToGroup,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $addPropertyToGroup($actor, $propertyGroup, $property);

        Toast::success(__('Property :code added to :group.', [
            'code' => $property->code,
            'group' => $propertyGroup->name,
        ]));

        return to_route('admin.property-groups.index');
    }

    public function removeProperty(
        Request $request,
        PropertyGroup $propertyGroup,
        Property $property,
        RemovePropertyFromGroup $removePropertyFromGroup,
    ): RedirectResponse {
        abort_unless($property->property_group_id === $propertyGroup->id, 404);

        /** @var User $actor */
        $actor = $request->user();

        $removePropertyFromGroup($actor, $property);

        Toast::success(__('Property :code removed from :group.', [
            'code' => $property->code,
            'group' => $propertyGroup->name,
        ]));

        return to_route('admin.property-groups.index');
    }
}
