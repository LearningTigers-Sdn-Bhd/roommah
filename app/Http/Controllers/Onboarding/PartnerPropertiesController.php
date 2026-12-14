<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Data\Property\PropertySummaryData;
use App\Http\Middleware\EnsurePartnerAccess;
use App\Models\Platform\Partner;
use App\Services\Onboarding\PartnerProperties;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PartnerPropertiesController
{
    public function index(Request $request, PartnerProperties $properties): Response
    {
        /** @var Partner $partner */
        $partner = $request->attributes->get(EnsurePartnerAccess::PARTNER);

        return Inertia::render('partner/properties/index', [
            'partner' => ['name' => $partner->name],
            'properties' => $properties->list($partner)->through(PropertySummaryData::fromProperty(...)),
        ]);
    }

    public function show(Request $request, string $code, PartnerProperties $properties): Response
    {
        /** @var Partner $partner */
        $partner = $request->attributes->get(EnsurePartnerAccess::PARTNER);

        return Inertia::render('partner/properties/show', [
            'partner' => ['name' => $partner->name],
            'property' => PropertySummaryData::fromProperty($properties->detail($partner, $code)),
        ]);
    }
}
