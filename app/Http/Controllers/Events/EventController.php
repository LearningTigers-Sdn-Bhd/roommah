<?php

declare(strict_types=1);

namespace App\Http\Controllers\Events;

use App\Actions\Events\CreateEvent;
use App\Actions\Events\UpdateEvent;
use App\Data\Events\EventData;
use App\Data\Events\EventRowData;
use App\Enums\Events\EventStatus;
use App\Enums\Facilities\FacilityKind;
use App\Enums\Staff\PermissionEnum;
use App\Http\Requests\Events\EventRequest;
use App\Models\Events\Event;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\Events\EventDirectory;
use App\Services\Events\EventStatement;
use App\Services\Facilities\FacilityDirectory;
use App\Services\Folio\FolioBalance;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;

final class EventController
{
    public function index(Request $request, Property $property, EventDirectory $directory): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('events/index', [
            'events' => EventRowData::collect($directory->paginate($property, $request), PaginatedDataCollection::class),
            'filters' => $directory->filters($request),
            'statuses' => $directory->statusOptions(),
            'periods' => $directory->periodOptions(),
            'canManage' => $user->can(PermissionEnum::EventsManage->value),
            'currency' => $property->settings->currency,
        ]);
    }

    public function create(Request $request, Property $property, EventDirectory $directory, PropertyBusinessDate $businessDate): Response
    {
        /** @var User $user */
        $user = $request->user();
        $canViewCompany = $user->can(PermissionEnum::CompanyView->value);

        return Inertia::render('events/create', [
            'statuses' => EventStatus::newEventOptions(),
            'defaultDate' => $businessDate->date($property)->toDateString(),
            'canViewCompany' => $canViewCompany,
            'companies' => $canViewCompany ? $directory->companyOptions($property) : [],
            'currency' => $property->settings->currency,
        ]);
    }

    public function store(EventRequest $request, Property $property, CreateEvent $create): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $event = $create($actor, $property, $request->eventAttributes());
        Toast::success(__('Event :number created.', ['number' => $event->number]));

        return to_route('events.show', ['property' => $property, 'event' => $event]);
    }

    public function show(Request $request, Property $property, Event $event, EventDirectory $directory, FolioBalance $balance, EventStatement $statement, FacilityDirectory $facilities): Response
    {
        /** @var User $user */
        $user = $request->user();
        $canViewCompany = $user->can(PermissionEnum::CompanyView->value);
        $event->load(['payerGuest:id,full_name,phone', 'payerCompany:id,name,contact_phone']);
        $folio = Folio::query()->where('property_id', $property->id)->where('event_id', $event->id)->where('status', '!=', 'voided')->first();

        return Inertia::render('events/show', [
            'event' => EventData::fromModel($event, $user->can(PermissionEnum::EventsManage->value)),
            'facilities' => $user->can(PermissionEnum::FacilitiesBook->value) ? [...$facilities->list($property, FacilityKind::Facility), ...$facilities->list($property, FacilityKind::Activity)] : [],
            'folio' => $folio === null ? null : [
                ...$statement->forFolio($property, $folio, $user),
                'id' => $folio->id, 'number' => $folio->number, 'status' => $folio->status->value, 'balance' => $balance->forFolio($folio),
            ],
            'canViewCompany' => $canViewCompany,
            'companies' => Inertia::optional(fn (): array => $canViewCompany ? $directory->companyOptions($property) : []),
            'currency' => $property->settings->currency,
        ]);
    }

    public function update(EventRequest $request, Property $property, Event $event, UpdateEvent $update): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $update($actor, $event, $request->eventAttributes());
        Toast::success(__('Event saved.'));

        return back();
    }
}
