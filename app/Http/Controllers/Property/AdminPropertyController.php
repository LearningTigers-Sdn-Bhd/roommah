<?php

declare(strict_types=1);

namespace App\Http\Controllers\Property;

use App\Actions\Property\CreateProperty;
use App\Actions\Property\ReactivateProperty;
use App\Actions\Property\SuspendProperty;
use App\Data\Property\AdminPropertyDetailData;
use App\Data\Property\AdminPropertyRowData;
use App\Data\Property\PropertyAgeGroupData;
use App\Data\Property\PropertyLicenceData;
use App\Data\Property\PropertyMediaData;
use App\Data\Property\PropertySettingData;
use App\Enums\Property\PropertyStatus;
use App\Enums\Property\PropertyType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Property\StoreAdminPropertyRequest;
use App\Models\Property\Property;
use App\Models\Property\PropertyAgeGroup;
use App\Models\Property\PropertyLicence;
use App\Models\User;
use App\Services\Property\PropertyDirectory;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

final class AdminPropertyController extends Controller
{
    public function index(Request $request, PropertyDirectory $directory): Response
    {
        $search = $request->string('search')->toString();
        $status = $request->string('status')->toString();
        $type = $request->string('type')->toString();
        $sort = $request->string('sort')->toString();

        $properties = $directory->paginate(
            search: $search !== '' ? $search : null,
            status: $status !== '' ? $status : null,
            type: $type !== '' ? $type : null,
            sort: $sort !== '' ? $sort : null,
        )->through(static fn (Property $property): AdminPropertyRowData => AdminPropertyRowData::fromProperty($property));

        return Inertia::render('admin/properties/index', [
            'properties' => $properties,
            'filters' => [
                'search' => $search !== '' ? $search : null,
                'status' => $status !== '' ? $status : null,
                'type' => $type !== '' ? $type : null,
                'sort' => $sort !== '' ? $sort : null,
            ],
            'statuses' => array_map(
                static fn (PropertyStatus $item): array => ['value' => $item->value, 'label' => $item->label()],
                PropertyStatus::cases(),
            ),
            'types' => array_map(
                static fn (PropertyType $item): array => ['value' => $item->value, 'label' => $item->label()],
                PropertyType::cases(),
            ),
        ]);
    }

    public function store(StoreAdminPropertyRequest $request, CreateProperty $createProperty): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $property = $createProperty(
            admin: $actor,
            name: (string) $validated['name'],
            type: PropertyType::from((string) $validated['type']),
            countryCode: isset($validated['country_code']) ? (string) $validated['country_code'] : 'MY',
        );

        Toast::success(__('Property :code created.', ['code' => $property->code]));

        return to_route('admin.properties.show', ['property' => $property->code]);
    }

    public function show(Property $property): Response
    {
        $property->load(['settings', 'ageGroups', 'licences', 'media']);
        $logo = $property->getFirstMedia(Property::LOGO);

        return Inertia::render('admin/properties/show', [
            'property' => AdminPropertyDetailData::fromProperty($property),
            'settings' => $property->settings !== null ? PropertySettingData::fromSetting($property->settings) : null,
            'ageGroups' => $property->ageGroups
                ->map(static fn (PropertyAgeGroup $group): PropertyAgeGroupData => PropertyAgeGroupData::fromAgeGroup($group))
                ->values()
                ->all(),
            'licences' => $property->licences
                ->map(static fn (PropertyLicence $licence): PropertyLicenceData => PropertyLicenceData::fromLicence($licence))
                ->values()
                ->all(),
            'logo' => $logo instanceof Media
                ? PropertyMediaData::fromMedia($logo, route('admin.properties.logo', ['property' => $property->code]))
                : null,
            'photos' => $property->getMedia(Property::PHOTOS)
                ->map(static fn (Media $media): PropertyMediaData => PropertyMediaData::fromMedia(
                    $media,
                    route('admin.properties.photos.show', ['property' => $property->code, 'media' => $media->id]),
                ))
                ->values()
                ->all(),
        ]);
    }

    public function suspend(Request $request, Property $property, SuspendProperty $suspendProperty): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $suspendProperty($actor, $property);

        Toast::success(__('Property :code suspended.', ['code' => $property->code]));

        return to_route('admin.properties.show', ['property' => $property->code]);
    }

    public function reactivate(Request $request, Property $property, ReactivateProperty $reactivateProperty): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $reactivateProperty($actor, $property);

        Toast::success(__('Property :code reactivated.', ['code' => $property->code]));

        return to_route('admin.properties.show', ['property' => $property->code]);
    }
}
