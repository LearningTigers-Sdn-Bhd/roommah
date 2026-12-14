<?php

declare(strict_types=1);

namespace App\Http\Controllers\Owners;

use App\Actions\Owners\ArchiveUnitOwner;
use App\Actions\Owners\CreateUnitOwner;
use App\Actions\Owners\UpdateUnitOwner;
use App\Enums\Guests\Gender;
use App\Enums\Owners\UnitOwnerKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Owners\UnitOwnerRequest;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\Owners\UnitOwnerDirectory;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class UnitOwnerController extends Controller
{
    public function index(Request $request, Property $property, UnitOwnerDirectory $directory, PropertyBusinessDate $businessDate): Response
    {
        $today = $businessDate->date($property);

        return Inertia::render('settings/unit-owners/index', [
            'owners' => $directory->owners($property),
            'rooms' => $directory->availableRooms($property, $today),
            'kinds' => UnitOwnerKind::options(),
            'genders' => Gender::options(),
            'defaultShare' => $property->settings->owner_default_share_percent,
            'today' => $today->toDateString(),
        ]);
    }

    public function store(UnitOwnerRequest $request, Property $property, CreateUnitOwner $create): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $create($property, $actor, $request->ownerAttributes(), $request->loginEmail());

        Toast::success(__('Unit owner added.'));

        return to_route('settings.unit-owners.index', ['property' => $property->code]);
    }

    public function update(UnitOwnerRequest $request, Property $property, UnitOwner $unitOwner, UpdateUnitOwner $update): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $update($actor, $unitOwner, $request->ownerAttributes(), $request->loginEmail())
            ? Toast::success(__('Unit owner saved.'))
            : Toast::info(__('Nothing changed.'));

        return to_route('settings.unit-owners.index', ['property' => $property->code]);
    }

    public function destroy(Request $request, Property $property, UnitOwner $unitOwner, ArchiveUnitOwner $archive): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $archive($actor, $unitOwner);

        Toast::success(__(':name was archived.', ['name' => $unitOwner->name]));

        return to_route('settings.unit-owners.index', ['property' => $property->code]);
    }
}
