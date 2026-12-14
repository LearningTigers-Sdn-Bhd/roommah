<?php

declare(strict_types=1);

namespace App\Http\Controllers\CityLedger;

use App\Actions\CityLedger\ResolveCancellationRequest;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cancellation requests companies sent from the portal and staff have not answered.
 */
final class CancellationRequestController extends Controller
{
    public function index(Property $property): Response
    {
        $rows = Reservation::query()
            ->where('property_id', $property->id)
            ->whereNotNull('cancellation_requested_at')
            ->whereNull('cancellation_resolved_at')
            ->with('company:id,name')
            ->orderBy('cancellation_requested_at')
            ->get()
            ->map(static fn (Reservation $reservation): array => [
                'reservation_id' => $reservation->id,
                'reference' => $reservation->reference,
                'company' => $reservation->company->name ?? '',
                'status' => $reservation->status->value,
                'requested_at' => $reservation->cancellation_requested_at?->toIso8601String(),
            ]);

        return Inertia::render('city-ledger/cancellation-requests', ['rows' => $rows]);
    }

    public function resolve(Request $request, Property $property, Reservation $reservation, ResolveCancellationRequest $resolve): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $resolve($actor, $reservation)) {
            Toast::error(__('This request was already answered. Reload the list.'));

            return back();
        }

        Toast::success(__('Request marked as answered.'));

        return back();
    }
}
