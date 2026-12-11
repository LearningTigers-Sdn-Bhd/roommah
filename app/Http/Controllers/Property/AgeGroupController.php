<?php

declare(strict_types=1);

namespace App\Http\Controllers\Property;

use App\Actions\Property\SaveAgeGroups;
use App\Data\Property\PropertyAgeGroupData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Property\SaveAgeGroupsRequest;
use App\Models\Property\Property;
use App\Models\Property\PropertyAgeGroup;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class AgeGroupController extends Controller
{
    public function edit(Property $property): Response
    {
        $ageGroups = $property->ageGroups()
            ->get()
            ->map(static fn (PropertyAgeGroup $group): PropertyAgeGroupData => PropertyAgeGroupData::fromAgeGroup($group))
            ->values()
            ->all();

        return Inertia::render('property/settings/age-groups', [
            'ageGroups' => $ageGroups,
        ]);
    }

    public function update(
        SaveAgeGroupsRequest $request,
        Property $property,
        SaveAgeGroups $saveAgeGroups,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{groups: list<array{id?: int|null, label: string, max_age: int}>} $validated */
        $validated = $request->validated();

        $groups = array_map(static fn (array $row): array => [
            'id' => isset($row['id']) ? (int) $row['id'] : null,
            'label' => $row['label'],
            'max_age' => (int) $row['max_age'],
        ], $validated['groups']);

        $saveAgeGroups($property, $actor, $groups);

        Toast::success(__('Age groups saved.'));

        return to_route('property.settings.age-groups', ['property' => $property->code]);
    }
}
