<?php

declare(strict_types=1);

namespace App\Http\Controllers\BookingEngine;

use App\Actions\BookingEngine\AddNearbyPlace;
use App\Actions\BookingEngine\ApproveNearbyPlace;
use App\Actions\BookingEngine\RejectNearbyPlace;
use App\Actions\BookingEngine\UpdateNearbyPlace;
use App\Enums\BookingEngine\NearbyPlaceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\BookingEngine\AdminNearbyPlaceRequest;
use App\Http\Requests\BookingEngine\NearbyPlaceIndexRequest;
use App\Models\BookingEngine\NearbyPlace;
use App\Services\BookingEngine\NearbyPlaceDirectory;
use App\Support\PageSize;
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
    public function index(NearbyPlaceIndexRequest $request, NearbyPlaceDirectory $directory): Response
    {
        $filters = $request->validated() + ['search' => null, 'status' => null];

        return Inertia::render('admin/nearby-places/index', [
            'places' => $directory->page($filters['search'], $filters['status'], PageSize::from($request->integer('per_page'))),
            'filters' => $filters,
            'counts' => (object) $directory->statusCounts($filters['search']),
        ]);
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

    public function update(AdminNearbyPlaceRequest $request, NearbyPlace $nearbyPlace, UpdateNearbyPlace $change): RedirectResponse
    {
        $change($nearbyPlace, $request->changes());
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
