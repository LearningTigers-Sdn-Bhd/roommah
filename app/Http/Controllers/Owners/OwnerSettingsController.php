<?php

declare(strict_types=1);

namespace App\Http\Controllers\Owners;

use App\Actions\Owners\SetOtaCommission;
use App\Actions\Owners\SetOwnerDefaultShare;
use App\Actions\Owners\SetOwnerRevenueBase;
use App\Actions\Owners\SetUnitOwnerAmountsVisible;
use App\Enums\Owners\OwnerRevenueBase;
use App\Enums\Reservations\BookingSourceType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Owners\OtaCommissionRequest;
use App\Http\Requests\Owners\OwnerSettingsRequest;
use App\Models\Property\Property;
use App\Models\Reservations\BookingSource;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class OwnerSettingsController extends Controller
{
    public function show(Request $request, Property $property): Response
    {
        $settings = $property->settings;

        return Inertia::render('settings/unit-owners/configuration', [
            'showAmounts' => $settings->unit_owner_show_amounts,
            'revenueBase' => $settings->owner_revenue_base,
            'revenueBases' => OwnerRevenueBase::options(),
            'defaultShare' => $settings->owner_default_share_percent,
            'otaSources' => BookingSource::query()
                ->where('property_id', $property->id)
                ->where('type', BookingSourceType::Ota->value)
                ->ordered()
                ->get(['id', 'name', 'ota_commission_percent'])
                ->map(static fn (BookingSource $source): array => [
                    'id' => $source->id,
                    'name' => $source->name,
                    'commissionPercent' => $source->ota_commission_percent,
                ])
                ->all(),
        ]);
    }

    public function update(
        OwnerSettingsRequest $request,
        Property $property,
        SetUnitOwnerAmountsVisible $amounts,
        SetOwnerRevenueBase $base,
        SetOwnerDefaultShare $share,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $results = [];

        if (isset($validated['show_amounts'])) {
            $results[] = $amounts($property, $actor, (bool) $validated['show_amounts']);
        }

        if (isset($validated['revenue_base'])) {
            $results[] = $base($property, $actor, OwnerRevenueBase::from($validated['revenue_base']));
        }

        if (isset($validated['default_share_percent'])) {
            $results[] = $share($property, $actor, (string) $validated['default_share_percent']);
        }

        in_array(true, $results, true) ? Toast::success(__('Settings saved.')) : Toast::info(__('Nothing changed.'));

        return to_route('settings.unit-owners.configuration', ['property' => $property->code]);
    }

    public function commission(OtaCommissionRequest $request, Property $property, BookingSource $bookingSource, SetOtaCommission $set): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $set($property, $actor, $bookingSource, (string) $request->validated('ota_commission_percent'))
            ? Toast::success(__('Commission saved.'))
            : Toast::info(__('Nothing changed.'));

        return to_route('settings.unit-owners.configuration', ['property' => $property->code]);
    }
}
