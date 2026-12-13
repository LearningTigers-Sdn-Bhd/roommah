<?php

declare(strict_types=1);

namespace App\Http\Controllers\GuestRequests;

use App\Actions\GuestRequests\ReopenGuestRequest;
use App\Http\Controllers\Controller;
use App\Models\GuestRequests\GuestRequest;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\GuestRequests\GuestRequestDay;
use App\Services\GuestRequests\GuestRequestListBuilder;
use App\Services\GuestRequests\GuestRequestMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GuestRequestMetricsController extends Controller
{
    public function reopen(
        Request $request,
        Property $property,
        GuestRequest $guestRequest,
        ReopenGuestRequest $reopenRequest,
        GuestRequestListBuilder $listBuilder,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $result = $reopenRequest($actor, $guestRequest);

        if ($result->isRefused() || $result->request === null) {
            return response()->json(['error' => $result->refusal?->message(), 'code' => $result->refusal?->value], 422);
        }

        return response()->json(['request' => $listBuilder->detail($property, $result->request, $actor)]);
    }

    public function metrics(
        Request $request,
        Property $property,
        GuestRequestDay $day,
        GuestRequestMetrics $metrics,
    ): JsonResponse {
        $today = $day->for($property);
        $fromParam = $request->query('from');
        $toParam = $request->query('to');

        $from = is_string($fromParam) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromParam) === 1
            ? CarbonImmutable::parse($fromParam)
            : $today->subDays(29);
        $to = is_string($toParam) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $toParam) === 1
            ? CarbonImmutable::parse($toParam)
            : $today;

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return response()->json([
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'metrics' => $metrics->forPeriod($property, $from, $to),
        ]);
    }

    public function forReservation(
        Request $request,
        Property $property,
        Reservation $reservation,
        GuestRequestListBuilder $listBuilder,
    ): JsonResponse {
        /** @var User $viewer */
        $viewer = $request->user();
        $list = $listBuilder->list($property, $viewer, ['reservation_id' => $reservation->id]);

        return response()->json(['requests' => $list['requests']]);
    }
}
