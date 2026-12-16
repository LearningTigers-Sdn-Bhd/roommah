<?php

declare(strict_types=1);

namespace App\Http\Controllers\BookingEngine;

use App\Actions\BookingEngine\AddNearbyPlace;
use App\Actions\BookingEngine\ApproveNearbyPlace;
use App\Actions\BookingEngine\RejectNearbyPlace;
use App\Actions\BookingEngine\RenameNearbyPlace;
use App\Enums\BookingEngine\NearbyPlaceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\BookingEngine\AdminNearbyPlaceRequest;
use App\Models\BookingEngine\NearbyPlace;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform admins review the shared nearby place list. Properties only choose from the approved places.
 */
final class AdminNearbyPlaceController extends Controller
{
    public function index(): Response
    {
        $places = NearbyPlace::query()
            ->with('createdByProperty:id,code,name')
            ->withCount('properties')
            ->orderByRaw("case status when 'pending' then 0 when 'approved' then 1 else 2 end")
            ->orderByDesc('id')
            ->limit(500)
            ->get()
            ->map(static fn (NearbyPlace $place): array => [
                'id' => $place->id,
                'name' => $place->name,
                'googleMapsUrl' => $place->google_maps_url,
                'latitude' => $place->latitude,
                'longitude' => $place->longitude,
                'status' => $place->status->value,
                'statusLabel' => $place->status->label(),
                'propertyCount' => $place->properties_count,
                'suggestedBy' => $place->createdByProperty?->name,
            ]);

        return Inertia::render('admin/nearby-places/index', ['places' => $places]);
    }

    public function store(AdminNearbyPlaceRequest $request, AddNearbyPlace $add): RedirectResponse
    {
        $input = $request->validated();
        $name = (string) $input['name'];

        $before = $add($name, (string) $input['latitude'], (string) $input['longitude'], (string) $input['google_maps_url']);

        if ($before === null) {
            Toast::success(__(':name added.', ['name' => $name]));
        } elseif ($before === NearbyPlaceStatus::Pending) {
            Toast::success(__(':name was pending. It is now approved.', ['name' => $name]));
        } elseif ($before === NearbyPlaceStatus::Approved) {
            Toast::error(__(':name is already in the list.', ['name' => $name]));
        } else {
            Toast::error(__(':name was rejected. Use Approve on its row.', ['name' => $name]));
        }

        return back();
    }

    public function update(AdminNearbyPlaceRequest $request, NearbyPlace $nearbyPlace, RenameNearbyPlace $rename): RedirectResponse
    {
        $rename($nearbyPlace, (string) $request->validated('name'));
        Toast::success(__('Place saved.'));

        return back();
    }

    public function approve(Request $request, NearbyPlace $nearbyPlace, ApproveNearbyPlace $approve): RedirectResponse
    {
        if ($approve($nearbyPlace)) {
            Toast::success(__(':name approved.', ['name' => $nearbyPlace->name]));
        } else {
            Toast::error(__('That change did not apply. Reload the page and try again.'));
        }

        return back();
    }

    public function reject(Request $request, NearbyPlace $nearbyPlace, RejectNearbyPlace $reject): RedirectResponse
    {
        if ($reject($nearbyPlace)) {
            Toast::success(__(':name rejected and removed from the properties that had it.', ['name' => $nearbyPlace->name]));
        } else {
            Toast::error(__('That change did not apply. Reload the page and try again.'));
        }

        return back();
    }
}
