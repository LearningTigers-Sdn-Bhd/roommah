<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Data\Property\AdminPropertyDetailData;
use App\Data\Property\PropertyAgeGroupData;
use App\Data\Property\PropertyLicenceData;
use App\Data\Property\PropertyMediaData;
use App\Data\Property\PropertySettingData;
use App\Models\AiAssistant\AiConnection;
use App\Models\DoorLocks\DoorLockConnection;
use App\Models\Property\Property;
use App\Models\Property\PropertyAgeGroup;
use App\Models\Property\PropertyLicence;
use App\Services\AiAssistant\AssistantSettings;
use App\Services\AiAssistant\ChatConnections;
use App\Services\Channels\OtaAccounts;
use App\Services\Onboarding\AdminPropertyOverview;
use App\Services\Platform\AdminTwoFactor;
use App\Services\Platform\PartnerDirectory;
use App\Services\Property\AdminPropertyFeatures;
use App\Services\Property\PropertyNavigation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

final class AdminPropertySectionController
{
    public function __construct(private readonly PropertyNavigation $navigation) {}

    public function show(Property $property, AdminPropertyFeatures $propertyFeatures, PartnerDirectory $partners, AdminPropertyOverview $overview): Response|RedirectResponse
    {
        $legacy = request()->query('tab');
        $destination = match ($legacy) {
            'features', 'staff' => $legacy,
            'assistant' => 'chat-api',
            'ota' => 'ota-checklist',
            default => null,
        };
        if ($destination !== null) {
            return to_route('admin.properties.'.$destination, $property);
        }

        $property->load(['settings', 'ageGroups', 'licences', 'media']);
        $logo = $property->getFirstMedia(Property::LOGO);

        return Inertia::render('admin/properties/show', [
            'property' => AdminPropertyDetailData::fromProperty($property),
            'propertyNav' => $this->navigation->for($property),
            'overview' => $overview->for($property),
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

    public function staff(Property $property, AdminPropertyOverview $overview): Response
    {
        return Inertia::render('admin/properties/staff', [
            'propertyNav' => $this->navigation->for($property),
            'staff' => $overview->staff($property),
        ]);
    }

    public function features(Property $property, AdminPropertyFeatures $features, AssistantSettings $settings, AdminTwoFactor $twoFactor): Response
    {
        $flags = $features->for($property);
        $assistant = $twoFactor->isMissingFor(request()->user()) ? null : $settings->for($property);
        if ($assistant !== null) {
            $assistant['connections'] = AiConnection::query()->where('property_id', $property->id)->whereNull('revoked_at')->whereHas('tokens', static fn ($q) => $q->where(static fn ($token) => $token->whereNull('expires_at')->orWhere('expires_at', '>', now())))->count();
        }
        $automation = $flags['doorLocks'] ? DoorLockConnection::query()->where('property_id', $property->id)->value('enabled') : null;

        return Inertia::render('admin/properties/features', [
            'propertyNav' => $this->navigation->for($property),
            'features' => $flags,
            'doorAutomation' => $automation,
            'assistant' => $assistant,
        ]);
    }

    public function partnerOptions(Property $property, PartnerDirectory $partners): JsonResponse
    {
        return response()->json(['partners' => $partners->activeOptions(), 'partnerId' => $property->partner_id]);
    }

    public function chatApi(Property $property, AssistantSettings $settings, ChatConnections $connections): Response
    {
        $nav = $this->navigation->for($property);
        abort_unless($nav['chatApi'], 404);

        return Inertia::render('admin/properties/chat-api', [
            'propertyNav' => $nav,
            'connections' => $connections->for($property),
            'assistant' => $settings->for($property),
            'messageUrl' => route('api.ai.v1.messages.store', ['property' => $property->code]),
        ]);
    }

    public function otaChecklist(Property $property, OtaAccounts $accounts): Response
    {
        return Inertia::render('admin/properties/ota-checklist', [
            'propertyNav' => $this->navigation->for($property),
            'ota' => $accounts->for($property),
            'canReveal' => request()->user()?->two_factor_confirmed_at !== null,
        ]);
    }
}
