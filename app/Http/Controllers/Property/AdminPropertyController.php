<?php

declare(strict_types=1);

namespace App\Http\Controllers\Property;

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
use App\Http\Requests\Property\AdminPropertyIndexRequest;
use App\Models\Property\Property;
use App\Models\Property\PropertyAgeGroup;
use App\Models\Property\PropertyLicence;
use App\Models\User;
use App\Services\Platform\PartnerDirectory;
use App\Services\Property\AdminPropertyFeatures;
use App\Services\Property\PropertyDirectory;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

final class AdminPropertyController extends Controller
{
    public function index(AdminPropertyIndexRequest $request, PropertyDirectory $directory, PartnerDirectory $partners): Response
    {
        $filters = $request->validated() + ['search' => null, 'status' => null, 'type' => null, 'sort' => null, 'partner' => null];
        $filters['partner'] = $request->filled('partner') ? $request->string('partner')->toString() : null;
        $page = $directory->paginate(...$filters);

        return Inertia::render('admin/properties/index', [
            'properties' => $page['properties']->through(AdminPropertyRowData::fromProperty(...)),
            'filters' => $filters,
            'partners' => $partners->propertyFilters(),
            'matchingTotal' => array_sum($page['counts']),
            'statuses' => array_map(
                static fn (PropertyStatus $item): array => [
                    'value' => $item->value, 'label' => $item->label(), 'count' => $page['counts'][$item->value] ?? 0,
                ],
                [PropertyStatus::Live, PropertyStatus::PendingApproval, PropertyStatus::Onboarding, PropertyStatus::Suspended],
            ),
            'types' => array_map(
                static fn (PropertyType $item): array => ['value' => $item->value, 'label' => $item->label()],
                PropertyType::cases(),
            ),
        ]);
    }

    public function show(Property $property, AdminPropertyFeatures $propertyFeatures, PartnerDirectory $partners): Response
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
            'features' => $propertyFeatures->for($property),
            'partnerId' => $property->partner_id,
            'partners' => $partners->activeOptions(),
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
