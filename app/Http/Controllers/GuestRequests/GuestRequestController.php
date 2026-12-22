<?php

declare(strict_types=1);

namespace App\Http\Controllers\GuestRequests;

use App\Actions\GuestRequests\AssignGuestRequest;
use App\Actions\GuestRequests\CancelGuestRequest;
use App\Actions\GuestRequests\OpenGuestRequest;
use App\Actions\GuestRequests\ResolveGuestRequest;
use App\Actions\GuestRequests\StartGuestRequest;
use App\Enums\GuestRequests\GuestRequestSource;
use App\Enums\GuestRequests\GuestRequestType;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\GuestRequests\AssignGuestRequestRequest;
use App\Http\Requests\GuestRequests\CancelGuestRequestRequest;
use App\Http\Requests\GuestRequests\GuestRequestIndexRequest;
use App\Http\Requests\GuestRequests\ResolveGuestRequestRequest;
use App\Http\Requests\GuestRequests\StoreGuestRequestRequest;
use App\Models\GuestRequests\GuestRequest;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\GuestRequests\GuestRequestDay;
use App\Services\GuestRequests\GuestRequestListBuilder;
use App\Services\GuestRequests\GuestRequestMetrics;
use App\Services\GuestRequests\GuestRequestOptions;
use App\Services\Staff\ActivePropertyStaff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class GuestRequestController extends Controller
{
    public function index(
        GuestRequestIndexRequest $request,
        Property $property,
        GuestRequestListBuilder $listBuilder,
        GuestRequestOptions $options,
        ActivePropertyStaff $staff,
        GuestRequestDay $day,
        GuestRequestMetrics $metrics,
    ): Response {
        /** @var User $viewer */
        $viewer = $request->user();
        $filters = $request->validated();
        $reference = $filters['stay_reference'] ?? null;
        unset($filters['stay_reference']);
        $canManage = $viewer->can(PermissionEnum::GuestRequestsManage->value);
        $canLinkStay = $canManage && $viewer->can(PermissionEnum::ReservationsView->value);
        $list = fn (): array => once(fn (): array => $listBuilder->list($property, $viewer, $filters));

        return Inertia::render('guest-requests/index', [
            'counts' => fn (): array => $list()['counts'],
            'requests' => fn (): array => $list()['requests'],
            'filters' => $filters,
            'metrics' => Inertia::defer(fn (): array => $metrics->forPeriod($property, $day->for($property)->subDays(29), $day->for($property))),
            'roomFilters' => fn (): array => $options->rooms($property, forFilter: true),
            'assigneeFilters' => fn (): array => $options->assignees($property),
            'rooms' => fn (): array => $canManage ? $options->rooms($property) : [],
            'staff' => fn (): array => $canManage ? $staff->optionsFor($property) : [],
            'stays' => fn (): array => $canLinkStay ? $options->stays($property) : [],
            'matchedStays' => Inertia::optional(fn (): array => $canLinkStay && is_string($reference)
                ? $options->stays($property, $reference) : []),
            'types' => GuestRequestType::options(),
            'sources' => GuestRequestSource::staffOptions(),
            'canManage' => $canManage,
            'canResolve' => $viewer->can(PermissionEnum::GuestRequestsResolve->value),
        ]);
    }

    public function show(
        Request $request,
        Property $property,
        GuestRequest $guestRequest,
        GuestRequestListBuilder $listBuilder,
    ): JsonResponse {
        /** @var User $viewer */
        $viewer = $request->user();

        return response()->json(['request' => $listBuilder->detail($property, $guestRequest, $viewer)]);
    }

    public function store(
        StoreGuestRequestRequest $request,
        Property $property,
        OpenGuestRequest $openRequest,
        GuestRequestListBuilder $listBuilder,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $unitId = $request->validated('reservation_unit_id');
        $roomId = $request->validated('room_id');

        $stay = $unitId !== null
            ? ReservationUnit::query()->where('property_id', $property->id)->find((int) $unitId)
            : null;

        if ($unitId !== null && $stay === null) {
            return response()->json(['error' => __('Selected stay was not found for this property.'), 'code' => 'no_target'], 422);
        }

        $result = $openRequest(
            $actor,
            $property,
            $request->requestType(),
            $request->requestSource(),
            (string) $request->validated('details'),
            $stay,
            $roomId !== null ? (int) $roomId : null,
        );

        if ($result->isRefused() || $result->request === null) {
            return response()->json([
                'error' => $result->refusal?->message() ?? __('Could not open request.'),
                'code' => $result->refusal?->value,
            ], 422);
        }

        return response()->json(['request' => $listBuilder->detail($property, $result->request, $actor)], 201);
    }

    public function assign(
        AssignGuestRequestRequest $request,
        Property $property,
        GuestRequest $guestRequest,
        AssignGuestRequest $assignRequest,
        GuestRequestListBuilder $listBuilder,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $assigneeId = $request->validated('assigned_to');
        $result = $assignRequest($actor, $guestRequest, $assigneeId === null ? null : (int) $assigneeId);

        if ($result->isRefused() || $result->request === null) {
            return response()->json(['error' => $result->refusal?->message(), 'code' => $result->refusal?->value], 422);
        }

        return response()->json(['request' => $listBuilder->detail($property, $result->request, $actor)]);
    }

    public function start(
        Request $request,
        Property $property,
        GuestRequest $guestRequest,
        StartGuestRequest $startRequest,
        GuestRequestListBuilder $listBuilder,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $result = $startRequest($actor, $guestRequest);

        if ($result->isRefused() || $result->request === null) {
            return response()->json(['error' => $result->refusal?->message(), 'code' => $result->refusal?->value], 422);
        }

        return response()->json(['request' => $listBuilder->detail($property, $result->request, $actor)]);
    }

    public function resolve(
        ResolveGuestRequestRequest $request,
        Property $property,
        GuestRequest $guestRequest,
        ResolveGuestRequest $resolveRequest,
        GuestRequestListBuilder $listBuilder,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $note = $request->validated('resolution_note');
        $result = $resolveRequest($actor, $guestRequest, is_string($note) ? $note : null);

        if ($result->isRefused() || $result->request === null) {
            return response()->json(['error' => $result->refusal?->message(), 'code' => $result->refusal?->value], 422);
        }

        return response()->json(['request' => $listBuilder->detail($property, $result->request, $actor)]);
    }

    public function cancel(
        CancelGuestRequestRequest $request,
        Property $property,
        GuestRequest $guestRequest,
        CancelGuestRequest $cancelRequest,
        GuestRequestListBuilder $listBuilder,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $result = $cancelRequest($actor, $guestRequest, (string) $request->validated('resolution_note'));

        if ($result->isRefused() || $result->request === null) {
            return response()->json(['error' => $result->refusal?->message(), 'code' => $result->refusal?->value], 422);
        }

        return response()->json(['request' => $listBuilder->detail($property, $result->request, $actor)]);
    }
}
